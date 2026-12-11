<?php

namespace Tests\Unit;

use App\Services\PdfFormatValidator;
use FPDF;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class PdfFormatValidatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // De validator logt als hij een formaat niet kan bepalen; zonder
        // Laravel-app heeft de Log-facade een (stille) logger nodig
        $app = new Container();
        $app->instance('log', new NullLogger());
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    private function pdf(int $pages, string $format): string
    {
        // FPDF zet de MediaBox op de /Pages-root; pagina's erven hem via /Parent
        $pdf = new FPDF('P', 'mm', $format);
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
        }

        $path = tempnam(sys_get_temp_dir(), 'pmp');
        $pdf->Output('F', $path);

        return $path;
    }

    public function test_geerfde_mediabox_bij_veel_objecten(): void
    {
        // Met 10 pagina's bestaat object 11; het zoeken naar object 1 (/Pages) mocht dat niet raken
        foreach ([[1, 'A4'], [10, 'A4'], [24, 'A5'], [64, 'A4']] as [$pages, $format]) {
            $path = $this->pdf($pages, $format);
            $result = (new PdfFormatValidator())->validate($path);
            unlink($path);

            $this->assertTrue($result['valid'], "{$pages} pagina's {$format}: " . $result['reason']);
            $this->assertSame($format, $result['format']);
        }
    }

    public function test_grote_afbeeldingsstream_verbergt_de_paginas_niet(): void
    {
        // Canva-PDF's bevatten megabytes aan beelddata in één object; een regex die
        // per object tot "endobj" zoekt liep daarop vast (PCRE backtrack-limiet) en
        // keurde een gewoon A4-bestand af als "afwijkend formaat"
        $image = str_repeat('x', 3 * 1024 * 1024);
        $pdf = "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "4 0 obj\n<< /Type /XObject /Subtype /Image /Length " . strlen($image) . " >>\nstream\n{$image}\nendstream\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0.0 7.8299813 595.5 850.07996] >>\nendobj\n"
            . "%%EOF\n";

        $path = tempnam(sys_get_temp_dir(), 'pmp');
        file_put_contents($path, $pdf);
        $result = (new PdfFormatValidator())->validate($path);
        unlink($path);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
    }

    /**
     * Bouw een PDF uit losse objecten, met een kloppende xref-tabel zodat ook
     * FPDI hem kan lezen. Object 1 moet de catalogus zijn.
     *
     * @param array<int, string> $objects objectnummer => inhoud
     */
    private function rawPdf(array $objects): string
    {
        $pdf = "%PDF-1.3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $size = max(array_keys($objects)) + 1;
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= isset($offsets[$id])
                ? sprintf("%010d 00000 n \n", $offsets[$id])
                : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        $path = tempnam(sys_get_temp_dir(), 'pmp');
        file_put_contents($path, $pdf);

        return $path;
    }

    private function validateRaw(array $objects): array
    {
        $path = $this->rawPdf($objects);
        $result = (new PdfFormatValidator())->validate($path);
        unlink($path);

        return $result;
    }

    public function test_mediabox_op_de_wortel_van_een_diepe_paginaboom(): void
    {
        // macOS "Bewaar als PDF" (Quartz PDFContext) groepeert pagina's per acht
        // onder tussenknopen en zet de MediaBox alleen op de wortel. Een klant
        // met een gewoon A4-document van 11 pagina's kreeg daardoor "afwijkend
        // formaat" (dec 2026): de lezer keek maar één laag omhoog.
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /MediaBox [0 0 596 842] /Count 3 /Kids [ 3 0 R 4 0 R ] >>',
            3 => '<< /Type /Pages /Parent 2 0 R /Count 2 /Kids [ 5 0 R 6 0 R ] >>',
            4 => '<< /Type /Pages /Parent 2 0 R /Count 1 /Kids [ 7 0 R ] >>',
            5 => '<< /Type /Page /Parent 3 0 R >>',
            6 => '<< /Type /Page /Parent 3 0 R >>',
            7 => '<< /Type /Page /Parent 4 0 R >>',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
        $this->assertTrue($result['standard']);
        $this->assertSame('MediaBox', $result['box_used']);
    }

    public function test_vier_lagen_diepe_paginaboom(): void
    {
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /MediaBox [0 0 419.53 595.28] /Count 1 /Kids [ 3 0 R ] >>',
            3 => '<< /Type /Pages /Parent 2 0 R /Count 1 /Kids [ 4 0 R ] >>',
            4 => '<< /Type /Pages /Parent 3 0 R /Count 1 /Kids [ 5 0 R ] >>',
            5 => '<< /Type /Pages /Parent 4 0 R /Count 1 /Kids [ 6 0 R ] >>',
            6 => '<< /Type /Page /Parent 5 0 R >>',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A5', $result['format']);
    }

    public function test_dichtstbijzijnde_ouder_wint_van_de_wortel(): void
    {
        // De tussenknoop zegt A5, de wortel A4: de pagina erft van de tussenknoop
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /MediaBox [0 0 595.28 841.89] /Count 1 /Kids [ 3 0 R ] >>',
            3 => '<< /Type /Pages /Parent 2 0 R /MediaBox [0 0 419.53 595.28] /Count 1 /Kids [ 4 0 R ] >>',
            4 => '<< /Type /Page /Parent 3 0 R >>',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A5', $result['format']);
    }

    public function test_geerfde_rotatie_draait_het_formaat(): void
    {
        // /Rotate is net als de MediaBox erfbaar: liggend A4 dat via de ouder
        // een kwartslag gedraaid wordt, is voor de klant gewoon staand A4
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /MediaBox [0 0 841.89 595.28] /Rotate 90 /Count 1 /Kids [ 3 0 R ] >>',
            3 => '<< /Type /Pages /Parent 2 0 R /Count 1 /Kids [ 4 0 R ] >>',
            4 => '<< /Type /Page /Parent 3 0 R >>',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertTrue($result['standard']);
        $this->assertSame(210.0, $result['detected_width_mm']);
        $this->assertSame(297.0, $result['detected_height_mm']);
    }

    public function test_mediabox_met_negatieve_coordinaten(): void
    {
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Count 1 /Kids [ 3 0 R ] >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [-297.64 -420.945 297.64 420.945] >>',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
        $this->assertTrue($result['standard']);
    }

    public function test_fpdi_vangt_op_wat_de_snelle_lezer_niet_kan(): void
    {
        // De getallen van de MediaBox staan in losse objecten: geldig, maar de
        // snelle lezer kan er niets mee. FPDI moet het dan overnemen, ook als
        // de andere pagina's wél gelezen konden worden.
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Count 2 /Kids [ 3 0 R 4 0 R ] >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] >>',
            4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 5 0 R 6 0 R] >>',
            5 => '595.28',
            6 => '841.89',
        ]);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
    }

    public function test_paginaboom_die_naar_zichzelf_verwijst_loopt_niet_vast(): void
    {
        $result = $this->validateRaw([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Parent 3 0 R /Count 1 /Kids [ 3 0 R ] >>',
            3 => '<< /Type /Pages /Parent 2 0 R /Count 1 /Kids [ 4 0 R ] >>',
            4 => '<< /Type /Page /Parent 3 0 R >>',
        ]);

        $this->assertFalse($result['valid']);
    }

    public function test_paginas_in_gecomprimeerde_object_stream(): void
    {
        // PDF 1.5+: de pagina-objecten staan in een ObjStm zonder "obj … endobj"
        $result = (new PdfFormatValidator())->validate(__DIR__ . '/../Fixtures/a4-6-paginas-xrefstream.pdf');

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
    }

    private function validate(string|array $format, string $orientation = 'P', int $pages = 1): array
    {
        $pdf = new FPDF($orientation, 'mm', $format);
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
        }
        $path = tempnam(sys_get_temp_dir(), 'pmp');
        $pdf->Output('F', $path);
        $result = (new PdfFormatValidator())->validate($path);
        unlink($path);

        return $result;
    }

    public function test_prijsklasse_is_kleinste_passende_formaat(): void
    {
        // [formaat, oriëntatie, prijsklasse, standaard, boekje mogelijk]
        $cases = [
            ['A4', 'P', 'A4', true, true],
            ['A5', 'P', 'A5', true, true],
            ['A5', 'L', 'A5', false, true],   // 210 × 148: twee naast elkaar = 420 mm, past
            ['A4', 'L', 'A4', false, false],  // 297 × 210: twee naast elkaar = 594 mm, past niet
            [[200, 200], 'P', 'A4', false, true],
            [[148, 148], 'P', 'A5', false, true],
            [[140, 140], 'P', 'A5', false, false], // lager dan staand A6
            [[215.9, 279.4], 'P', 'A3', false, true], // Letter: breder dan A4, dus A3-tarief
            [[216, 300], 'P', 'A3', false, true],  // grootste boekjespagina
            [[219, 300], 'P', 'A3', false, false], // breder dan Letter
            [[216, 303], 'P', 'A3', false, false],
            ['A3', 'P', 'A3', false, false],
            ['A3', 'L', 'A3', false, false],
        ];

        foreach ($cases as [$format, $orientation, $class, $standard, $booklet]) {
            $label = json_encode($format) . " {$orientation}";
            $result = $this->validate($format, $orientation);

            $this->assertTrue($result['valid'], "{$label}: " . $result['reason']);
            $this->assertSame($class, $result['format'], $label);
            $this->assertSame($standard, $result['standard'], $label);
            $this->assertSame($booklet, $result['booklet_allowed'], $label);
        }
    }

    public function test_boekje_van_staand_a6_tot_letterbreedte(): void
    {
        // [maat in mm, oriëntatie, boekje-probleem]
        $cases = [
            [[105, 148], 'P', null],          // staand A6: het kleinste boekje
            [[105, 148], 'L', 'too_small'],   // liggend A6: te laag
            [[100, 148], 'P', 'too_small'],
            [[105, 140], 'P', 'too_small'],
            [[215.9, 279.4], 'P', null],      // Letter
            [[216, 300], 'P', null],
            [[220, 280], 'P', 'too_large'],
            [[210, 305], 'P', 'too_large'],
        ];

        foreach ($cases as [$size, $orientation, $problem]) {
            $label = json_encode($size) . " {$orientation}";
            $result = $this->validate($size, $orientation);

            $this->assertTrue($result['valid'], $label);
            $this->assertSame($problem, $result['booklet_problem'], $label);
            $this->assertSame($problem === null, $result['booklet_allowed'], $label);
        }
    }

    public function test_boekje_kost_hoogstens_a4_tarief(): void
    {
        // [maat in mm, prijsklasse, tarief als boekje]
        foreach ([[[215.9, 279.4], 'A3', 'A4'], [[216, 300], 'A3', 'A4'], [[210, 297], 'A4', 'A4'], [[105, 148], 'A5', 'A5'], [[230, 300], 'A3', 'A3']] as [$size, $class, $booklet]) {
            $result = $this->validate($size);

            $this->assertSame($class, $result['format'], json_encode($size));
            $this->assertSame($booklet, $result['booklet_format'], json_encode($size));
        }
    }

    public function test_groter_dan_a3_wordt_afgekeurd(): void
    {
        $result = $this->validate([300, 430]);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('groter dan A3', $result['reason']);
    }

    public function test_verschillende_formaten_in_een_pdf_worden_afgekeurd(): void
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->AddPage();
        $pdf->AddPage('P', [200, 280]);
        $path = tempnam(sys_get_temp_dir(), 'pmp');
        $pdf->Output('F', $path);
        $result = (new PdfFormatValidator())->validate($path);
        unlink($path);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('verschillende formaten', $result['reason']);
    }

    public function test_pdf_met_afloop_en_snijtekens_telt_het_snijformaat(): void
    {
        // Zoals een drukklare export (bv. Canva "Bijsnijmarkeringen en afloop"):
        // MediaBox met ruimte voor snijtekens, BleedBox 3 mm, TrimBox exact A4
        $pdf = "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 652.0 898.6] "
            . "/BleedBox [19.84 19.84 632.13 878.74] /TrimBox [28.35 28.35 623.63 870.24] >>\nendobj\n"
            . "%%EOF\n";

        $path = tempnam(sys_get_temp_dir(), 'pmp');
        file_put_contents($path, $pdf);
        $result = (new PdfFormatValidator())->validate($path);
        unlink($path);

        $this->assertTrue($result['valid'], (string) $result['reason']);
        $this->assertSame('A4', $result['format']);
        $this->assertTrue($result['standard']);
        $this->assertSame('TrimBox', $result['box_used']);
        $this->assertTrue($result['has_bleed']);
        $this->assertSame(3.0, $result['bleed_mm']);
    }

    public function test_pdf_zonder_afloop(): void
    {
        $result = $this->validate('A4');

        $this->assertTrue($result['valid']);
        $this->assertFalse($result['has_bleed']);
        $this->assertSame(0.0, $result['bleed_mm']);
    }
}
