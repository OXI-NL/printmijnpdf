<?php

namespace App\Services;

use App\Pdf\Fpdi;
use Illuminate\Support\Facades\Log;

class PdfFormatValidator
{
    /**
     * Prijsklassen in PDF-punten (1 punt = 1/72 inch), staand gemeten.
     * Een pagina valt in de kleinste klasse waar hij (staand of liggend) in past.
     *
     * A5: 148 × 210 mm = 419.53 × 595.28 pt
     * A4: 210 × 297 mm = 595.28 × 841.89 pt
     * A3: 297 × 420 mm = 841.89 × 1190.55 pt (alleen losse pagina's)
     */
    public const FORMATS = [
        'A5' => ['width' => 419.53, 'height' => 595.28],
        'A4' => ['width' => 595.28, 'height' => 841.89],
        'A3' => ['width' => 841.89, 'height' => 1190.55],
    ];

    /**
     * Paginamaat voor een geniet boekje: twee pagina's naast elkaar op liggend
     * SRA3 (450 × 320 mm). Breedte hoogstens Letter (215,9 mm, ruim 9 mm marge
     * links en rechts; de pers drukt tot 4 mm van de rand), hoogte met 1 cm
     * marge. Kleinste boekje is staand A6.
     */
    public const BOOKLET_MAX_WIDTH_MM = 216;
    public const BOOKLET_MAX_HEIGHT_MM = 300;
    public const BOOKLET_MIN_WIDTH_MM = 105;
    public const BOOKLET_MIN_HEIGHT_MM = 148;

    /**
     * Tolerantie in punten voor afrondingsverschillen.
     * 5 pt ≈ 1.76 mm — ruim genoeg voor afrondingen in PDF-generators.
     */
    private const TOLERANCE_PT = 5.0;

    /**
     * Hoeveel lagen de paginaboom hoogstens diep mag zijn bij het zoeken naar
     * een geërfde box. Ruim: in de praktijk zijn het er één tot vier.
     */
    private const MAX_TREE_DEPTH = 32;

    private const TYPICAL_BLEED_PT = 8.504;

    /**
     * Minimale afloop rondom om als "PDF met afloop" te tellen.
     */
    public const MIN_BLEED_MM = 2.0;

    /**
     * Prioriteitsvolgorde voor PDF-boxes:
     *
     * 1. TrimBox  — het uiteindelijke snijformaat na afwerking (meest betrouwbaar)
     * 2. CropBox  — het zichtbare gebied na cropping (goede fallback)
     * 3. BleedBox — snijformaat + afloop; wordt gecorrigeerd met typische bleed
     * 4. MediaBox — het volledige "canvas" van de pagina (minst specifiek)
     *
     * Bij drukwerk-PDF's met snijtekens bevat de MediaBox vaak extra ruimte
     * voor snijmarkeringen, waardoor die groter is dan het eindformaat.
     * Daarom is TrimBox de beste indicator van het werkelijke formaat.
     */
    private const BOX_PRIORITY = ['TrimBox', 'CropBox', 'BleedBox', 'MediaBox'];

    /**
     * Valideer of een PDF-bestand geprint kan worden: alle pagina's even groot
     * en hoogstens A3. Geeft de prijsklasse terug en of een boekje kan (en zo niet, waarom).
     *
     * @param string $filePath Pad naar het PDF-bestand
     * @return array{valid: bool, format: ?string, standard: bool, booklet_allowed: bool, booklet_problem: ?string, booklet_format: ?string, has_bleed: bool, bleed_mm: float, reason: ?string, detected_width_mm: ?float, detected_height_mm: ?float, box_used: ?string}
     */
    public function validate(string $filePath): array
    {
        try {
            $content = file_get_contents($filePath);

            if ($content === false) {
                return $this->reject('Kon het PDF-bestand niet lezen.');
            }

            // Decomprimeer FlateDecode-streams zodat objecten in gecomprimeerde
            // object streams (ObjStm) ook zichtbaar worden voor de regex-parser.
            $content = $this->decompressStreams($content);

            // Haal daarna de ruwe streamdata weg: de regexes hieronder lezen per
            // object tot "endobj" en lopen anders vast op megabytes beelddata
            // (PCRE backtrack-limiet), waardoor er "geen pagina's" gevonden worden
            $content = $this->stripStreamData($content);

            $pages = $this->extractPages($content);
            $results = [];
            foreach ($pages as $index => $pageContent) {
                $results[] = $this->analyzePage($pageContent, $content, $index);
            }

            // De snelle lezer hierboven kent niet elke PDF-opbouw (bv. PDF 1.5+
            // met pagina-objecten in een object stream). Komt hij er bij ook maar
            // één pagina niet uit, dan leest FPDI de boxen met een echte parser.
            // Een leesbare PDF mag nooit als "afwijkend formaat" bij de klant komen.
            if (empty($results) || in_array(null, $results, true)) {
                $fpdiResults = $this->analyzePagesWithFpdi($filePath);
                if (!empty($fpdiResults) && !in_array(null, $fpdiResults, true)) {
                    $results = $fpdiResults;
                } else {
                    Log::warning('PdfFormatValidator: formaat niet te bepalen, ook niet met FPDI', [
                        'file' => basename($filePath),
                        'pages_found' => count($results),
                    ]);
                }
            }

            if (empty($results)) {
                return $this->reject('Kon geen pagina\'s vinden in het PDF-bestand.');
            }

            foreach ($results as $index => $result) {
                if ($result === null) {
                    return $this->reject(
                        'Kon het formaat van pagina ' . ($index + 1) . ' niet bepalen.'
                    );
                }
            }

            [$boxUsed, $width, $height, $bleedPt] = $results[0];
            $bleedMm = self::toMm($bleedPt);
            $widthMm = self::toMm($width);
            $heightMm = self::toMm($height);

            // Eén formaat per bestelling
            foreach ($results as $index => [, $w, $h, ]) {
                if (abs($w - $width) > self::TOLERANCE_PT || abs($h - $height) > self::TOLERANCE_PT) {
                    return $this->reject(
                        "Je PDF bevat pagina's van verschillende formaten: pagina 1 is {$widthMm} × {$heightMm} mm, "
                            . 'pagina ' . ($index + 1) . ' is ' . self::toMm($w) . ' × ' . self::toMm($h) . ' mm. '
                            . 'Per bestelling printen we één formaat.',
                        $widthMm,
                        $heightMm,
                        $boxUsed
                    );
                }
            }

            $format = $this->priceClass($width, $height);
            if ($format === null) {
                return $this->reject(
                    "Je pagina's zijn {$widthMm} × {$heightMm} mm, groter dan A3 (297 × 420 mm).",
                    $widthMm,
                    $heightMm,
                    $boxUsed
                );
            }

            $bookletProblem = self::bookletProblem($widthMm, $heightMm);

            return [
                'valid' => true,
                'format' => $format,
                'standard' => $this->isStandard($width, $height),
                'booklet_allowed' => $bookletProblem === null,
                'booklet_problem' => $bookletProblem,
                // Elk boekje gaat op hetzelfde SRA3-vel als A4: hoogstens A4-tarief (o.a. Letter)
                'booklet_format' => $bookletProblem === null && $format === 'A3' ? 'A4' : $format,
                // Vanaf 2 mm rondom telt het als afloop (gebruikelijk is 3 mm)
                'has_bleed' => $bleedMm >= self::MIN_BLEED_MM,
                'bleed_mm' => $bleedMm >= self::MIN_BLEED_MM ? $bleedMm : 0.0,
                'reason' => null,
                'detected_width_mm' => $widthMm,
                'detected_height_mm' => $heightMm,
                'box_used' => $boxUsed,
            ];
        } catch (\Exception $e) {
            Log::error('PdfFormatValidator error: ' . $e->getMessage());
            return $this->reject('Er ging iets mis bij het analyseren van het PDF-formaat.');
        }
    }

    /**
     * Splits de PDF-inhoud in individuele page-objecten.
     */
    private function extractPages(string $content): array
    {
        $pages = [];

        // Zoek alle Page-objecten (niet Pages)
        // Patroon: "X 0 obj" gevolgd door content met /Type /Page (maar niet /Pages)
        if (preg_match_all('/(\d+)\s+0\s+obj\s*(.*?)endobj/s', $content, $objMatches, PREG_SET_ORDER)) {
            foreach ($objMatches as $obj) {
                $objContent = $obj[2];
                // Check of het een Page-object is (niet Pages)
                if (preg_match('/\/Type\s*\/Page(?!s)\b/', $objContent)) {
                    $pages[] = $objContent;
                }
            }
        }

        return $pages;
    }

    /**
     * Analyseer een enkele pagina en bepaal het formaat.
     *
     * @return array|null [format, boxUsed, width, height] of null als niets gevonden
     */
    private function analyzePage(string $pageContent, string $fullContent, int $pageIndex): ?array
    {
        // De pagina zelf, daarna zijn /Pages-ouders tot aan de wortel: boxen en
        // rotatie die niet op de pagina staan, erft hij van de dichtstbijzijnde ouder
        $nodes = array_merge([$pageContent], $this->ancestors($pageContent, $fullContent));

        $rotation = 0;
        foreach ($nodes as $node) {
            $found = $this->detectRotation($node);
            if ($found !== null) {
                $rotation = $found;
                break;
            }
        }

        $boxes = [];
        foreach (self::BOX_PRIORITY as $boxName) {
            $boxes[$boxName] = null;
            foreach ($nodes as $node) {
                $box = $this->extractBox($node, $boxName, $fullContent);
                if ($box !== null) {
                    $boxes[$boxName] = $box;
                    break;
                }
            }
        }

        return $this->resolve($boxes, $rotation);
    }

    /**
     * Zelfde analyse als analyzePage(), maar met de boxen zoals FPDI ze leest
     * (inclusief gecomprimeerde object streams en overgeërfde boxen).
     *
     * @return array<int, array|null>
     */
    private function analyzePagesWithFpdi(string $filePath): array
    {
        try {
            $pdf = new Fpdi();
            $pageCount = $pdf->setSourceFile($filePath);
        } catch (\Throwable $e) {
            Log::warning('PdfFormatValidator: FPDI kon het bestand niet lezen: ' . $e->getMessage());
            return [];
        }

        $results = [];
        for ($i = 1; $i <= $pageCount; $i++) {
            $page = $pdf->getSourcePage($i);
            $rotation = ((int) $page->getRotation() % 360 + 360) % 360;

            $boxes = [];
            foreach (self::BOX_PRIORITY as $boxName) {
                $box = $page->getBoundary($boxName, false);
                $boxes[$boxName] = $box === false ? null : [$box->getWidth(), $box->getHeight()];
            }

            $results[] = $this->resolve($boxes, $rotation);
        }

        return $results;
    }

    /**
     * Kies de box die het snijformaat bepaalt en meet de afloop eromheen.
     *
     * @param array<string, array{float, float}|null> $boxes
     * @return array|null [boxUsed, width, height, bleedPt]
     */
    private function resolve(array $boxes, int $rotation): ?array
    {
        foreach (self::BOX_PRIORITY as $boxName) {
            if ($boxes[$boxName] === null) {
                continue;
            }

            [$boxUsed, $width, $height] = $this->classify($boxes[$boxName][0], $boxes[$boxName][1], $boxName, $rotation);

            return [$boxUsed, $width, $height, $this->bleedAround($boxes, $boxName)];
        }

        return null;
    }

    /**
     * Afloop in punten: hoeveel de BleedBox (of anders de MediaBox) aan elke
     * kant buiten de TrimBox valt. Zonder TrimBox weten we niet waar gesneden
     * wordt; alleen een losse BleedBox telt dan als de gebruikelijke 3 mm.
     */
    private function bleedAround(array $boxes, string $boxUsed): float
    {
        if ($boxUsed === 'BleedBox') {
            return self::TYPICAL_BLEED_PT;
        }

        if ($boxUsed !== 'TrimBox') {
            return 0.0;
        }

        $outer = $boxes['BleedBox'] ?? $boxes['MediaBox'];
        if ($outer === null) {
            return 0.0;
        }

        [$trimW, $trimH] = $boxes['TrimBox'];

        return max(0.0, min($outer[0] - $trimW, $outer[1] - $trimH) / 2);
    }

    /**
     * Afmetingen van één pagina zoals hij gedrukt wordt (na afloopcorrectie en rotatie).
     *
     * @return array [boxUsed, width, height]
     */
    private function classify(float $width, float $height, string $boxName, int $rotation): array
    {
        // Corrigeer BleedBox: trek typische afloop af als er geen TrimBox/CropBox was
        if ($boxName === 'BleedBox') {
            $width -= 2 * self::TYPICAL_BLEED_PT;
            $height -= 2 * self::TYPICAL_BLEED_PT;
        }

        // Pas rotatie toe (90° of 270° draait breedte/hoogte om)
        if ($rotation === 90 || $rotation === 270) {
            [$width, $height] = [$height, $width];
        }

        return [$boxName, $width, $height];
    }

    /**
     * Haal box-dimensies op uit page content.
     * Ondersteunt zowel inline arrays als indirecte referenties.
     *
     * @return array|null [width, height]
     */
    private function extractBox(string $content, string $boxName, string $fullContent = ''): ?array
    {
        // Inline array: /TrimBox [0 0 419.53 595.28]
        // Coördinaten mogen negatief zijn, bv. /MediaBox [-9 -9 604.28 850.89]
        $number = '([-+]?[\d.]+)';
        $pattern = '/\/' . $boxName . '\s*\[\s*' . $number . '\s+' . $number . '\s+' . $number . '\s+' . $number . '\s*\]/';

        if (preg_match($pattern, $content, $matches)) {
            $x1 = floatval($matches[1]);
            $y1 = floatval($matches[2]);
            $x2 = floatval($matches[3]);
            $y2 = floatval($matches[4]);

            return [abs($x2 - $x1), abs($y2 - $y1)];
        }

        // Indirecte referentie: /TrimBox 15 0 R
        if ($fullContent !== '') {
            $refPattern = '/\/' . $boxName . '\s+(\d+)\s+0\s+R/';
            if (preg_match($refPattern, $content, $refMatch)) {
                $objId = $refMatch[1];
                $objPattern = '/(?<!\d)' . $objId . '\s+0\s+obj\s*(.*?)endobj/s';
                if (preg_match($objPattern, $fullContent, $objMatch)) {
                    $arrayPattern = '/\[\s*' . $number . '\s+' . $number . '\s+' . $number . '\s+' . $number . '\s*\]/';
                    if (preg_match($arrayPattern, $objMatch[1], $arrMatch)) {
                        return [abs(floatval($arrMatch[3]) - floatval($arrMatch[1])),
                                abs(floatval($arrMatch[4]) - floatval($arrMatch[2]))];
                    }
                }
            }
        }

        return null;
    }

    /**
     * De /Pages-objecten boven een pagina, van de directe ouder tot de wortel.
     *
     * De paginaboom kan meerdere lagen diep zijn: macOS ("Bewaar als PDF")
     * groepeert pagina's per acht onder tussenknopen en zet de MediaBox alleen
     * op de wortel. Wie maar één laag omhoog kijkt, vindt dan geen formaat.
     *
     * @return string[]
     */
    private function ancestors(string $pageContent, string $fullContent): array
    {
        $chain = [];
        $seen = [];
        $current = $pageContent;

        while (count($chain) < self::MAX_TREE_DEPTH
            && preg_match('/\/Parent\s+(\d+)\s+0\s+R/', $current, $parentMatch)) {
            $parentId = $parentMatch[1];
            // Een kapotte PDF kan naar zichzelf terugverwijzen
            if (isset($seen[$parentId])) {
                break;
            }
            $seen[$parentId] = true;

            $pattern = '/(?<!\d)' . $parentId . '\s+0\s+obj\s*(.*?)endobj/s';
            if (!preg_match($pattern, $fullContent, $parentObj)) {
                break;
            }

            $current = $parentObj[1];
            $chain[] = $current;
        }

        return $chain;
    }

    /**
     * De /Rotate-waarde van een pagina of /Pages-knoop (0, 90, 180 of 270),
     * of null als die er niet op staat.
     */
    private function detectRotation(string $content): ?int
    {
        if (preg_match('/\/Rotate\s+(-?\d+)/', $content, $matches)) {
            return (intval($matches[1]) % 360 + 360) % 360;
        }

        return null;
    }

    /**
     * Kleinste prijsklasse waar de pagina (staand of liggend) in past, of null als hij groter is dan A3.
     */
    private function priceClass(float $width, float $height): ?string
    {
        $short = min($width, $height);
        $long = max($width, $height);

        foreach (self::FORMATS as $name => $dims) {
            if ($short <= $dims['width'] + self::TOLERANCE_PT && $long <= $dims['height'] + self::TOLERANCE_PT) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Waarom deze paginamaat geen geniet boekje kan worden: 'too_large',
     * 'too_small', of null als het kan.
     */
    public static function bookletProblem(float $widthMm, float $heightMm): ?string
    {
        $tolMm = self::toMm(self::TOLERANCE_PT);

        if ($widthMm > self::BOOKLET_MAX_WIDTH_MM + $tolMm || $heightMm > self::BOOKLET_MAX_HEIGHT_MM + $tolMm) {
            return 'too_large';
        }

        if ($widthMm < self::BOOKLET_MIN_WIDTH_MM - $tolMm || $heightMm < self::BOOKLET_MIN_HEIGHT_MM - $tolMm) {
            return 'too_small';
        }

        return null;
    }

    /** Melding bij bookletProblem(), voor de bestelflow. */
    public static function bookletProblemMessage(string $problem): string
    {
        return $problem === 'too_small'
            ? 'Je pagina\'s zijn te klein voor een geniet boekje (minimaal staand A6, '
                . self::BOOKLET_MIN_WIDTH_MM . ' × ' . self::BOOKLET_MIN_HEIGHT_MM . ' mm per pagina).'
            : 'Je pagina\'s zijn te groot voor een geniet boekje (maximaal '
                . self::BOOKLET_MAX_WIDTH_MM . ' × ' . self::BOOKLET_MAX_HEIGHT_MM . ' mm per pagina).';
    }

    /**
     * Precies staand A4 of A5: daarvoor is geen snijmaat nodig op pakbon en factuur.
     */
    private function isStandard(float $width, float $height): bool
    {
        foreach (['A4', 'A5'] as $name) {
            $dims = self::FORMATS[$name];
            if (abs($width - $dims['width']) <= self::TOLERANCE_PT && abs($height - $dims['height']) <= self::TOLERANCE_PT) {
                return true;
            }
        }

        return false;
    }

    private static function toMm(float $pt): float
    {
        return round($pt / 72 * 25.4, 1);
    }

    /**
     * Decomprimeer alle FlateDecode-streams in de PDF.
     * Hierdoor worden objecten in gecomprimeerde object streams (ObjStm)
     * zichtbaar voor de regex-parser.
     */
    private function decompressStreams(string $content): string
    {
        // Zoek FlateDecode-streams en vervang ze door gedecomprimeerde versies
        $result = $content;

        if (preg_match_all('/(\d+\s+0\s+obj\s*<<.*?>>)\s*stream\r?\n/s', $content, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $streamStart = $match[1] + strlen($match[0]);
                $header = $matches[1][$i][0];

                // Alleen gecomprimeerde object streams: beelddata uitpakken kost
                // bij grote PDF's meer geheugen dan PHP heeft en levert niets op
                if (strpos($header, '/FlateDecode') === false || strpos($header, '/ObjStm') === false) {
                    continue;
                }

                // Zoek het einde van de stream
                $endPos = strpos($content, "\nendstream", $streamStart);
                if ($endPos === false) {
                    $endPos = strpos($content, "\r\nendstream", $streamStart);
                }
                if ($endPos === false) {
                    continue;
                }

                $streamData = substr($content, $streamStart, $endPos - $streamStart);

                // Probeer te decomprimeren
                $decompressed = @gzuncompress($streamData);
                if ($decompressed === false) {
                    // Probeer met raw deflate (sommige PDF's gebruiken dit)
                    $decompressed = @gzinflate($streamData);
                }

                if ($decompressed !== false) {
                    // Voeg gedecomprimeerde inhoud toe aan het resultaat
                    // zodat de regex-parser de objecten erin kan vinden
                    $result .= "\n" . $decompressed;
                }
            }
        }

        return $result;
    }

    /**
     * Verwijder de inhoud tussen "stream" en "endstream". De dictionaries
     * (met /Type, /MediaBox enz.) blijven staan; alleen de binaire data gaat eruit.
     */
    private function stripStreamData(string $content): string
    {
        $result = '';
        $offset = 0;

        while (($start = strpos($content, 'stream', $offset)) !== false) {
            // Alleen echte streams: die beginnen direct na de dictionary (">>"),
            // dus "endstream" en losse tekst met het woord "stream" overslaan
            if (!str_ends_with(rtrim(substr($content, max(0, $start - 32), min($start, 32))), '>>')) {
                $offset = $start + 6;
                continue;
            }

            $end = strpos($content, 'endstream', $start + 6);
            if ($end === false) {
                break;
            }

            $result .= substr($content, $offset, $start + 6 - $offset) . "\n";
            $offset = $end;
        }

        return $result . substr($content, $offset);
    }

    /**
     * Bouw een afkeurresultaat.
     */
    private function reject(string $reason, ?float $widthMm = null, ?float $heightMm = null, ?string $boxUsed = null): array
    {
        return [
            'valid' => false,
            'format' => null,
            'standard' => false,
            'booklet_allowed' => false,
            'booklet_problem' => null,
            'booklet_format' => null,
            'has_bleed' => false,
            'bleed_mm' => 0.0,
            'reason' => $reason,
            'detected_width_mm' => $widthMm,
            'detected_height_mm' => $heightMm,
            'box_used' => $boxUsed,
        ];
    }
}
