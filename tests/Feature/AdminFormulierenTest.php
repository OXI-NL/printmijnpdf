<?php

namespace Tests\Feature;

use App\Models\BackupRun;
use App\Models\FinancialReport;
use App\Models\Order;
use App\Models\QuoteRequest;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\OctoberBooks;
use Tests\TestCase;

/**
 * Bewaakt dat een nieuwe vormgeving van de admin niets aan de werking verandert. Elk formulier, veld, elke knop, link,
 * bevestigingsvraag en waarschuwing is vastgelegd in tests/Fixtures/admin-formulieren.json, gemaakt met de pagina's van
 * vóór de nieuwe vormgeving. Wijkt een pagina af, dan is de pagina fout. Werk het bestand alleen bij als er bewust een
 * formulier, veld of tekst verandert.
 */
class AdminFormulierenTest extends TestCase
{
    use OctoberBooks, RefreshDatabase;

    private const RAPPORT = '/admin/financieel/maandrapportage';

    private const INSTELLINGEN = '/admin/financieel/boekhoudinstellingen';

    /** Zelfgemaakt minischema. Dit is niet het schema van Exact. */
    private const XSD = <<<'XSD'
<?xml version="1.0"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
  <xs:element name="eExact"><xs:complexType><xs:sequence>
    <xs:any processContents="skip" maxOccurs="unbounded"/>
  </xs:sequence></xs:complexType></xs:element>
</xs:schema>
XSD;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Carbon::setTestNow('2026-11-05 10:00:00');
        config(['mollie_fees.org_token' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------ de boekhouding, de hele weg

    public function test_maandrapportage_en_instellingen_voor_exact_globe(): void
    {
        $this->heleWeg('exact_globe_glentries');
    }

    public function test_maandrapportage_en_instellingen_voor_exact_online(): void
    {
        $this->heleWeg('exact_online_gltransactions');
    }

    private function heleWeg(string $formaat): void
    {
        $this->october();
        $oktober = self::RAPPORT.'?jaar=2026&maand=10';
        $pagina = fn (string $stap, string $url) => $this->vergelijk("{$formaat}: {$stap}", $this->eigenaar()->get($url)->assertOk());

        $pagina('rapport nog niet gemaakt', $oktober);
        $pagina('rapport lege maand', self::RAPPORT.'?jaar=2026&maand=9');
        $pagina('rapport lopende maand', self::RAPPORT.'?jaar=2026&maand=11');
        $pagina('instellingen standaard', self::INSTELLINGEN);

        // Foute invoer: de melding komt en de getypte waarde blijft staan
        $invoer = $this->instellingen($formaat);
        $this->eigenaar()->from(self::INSTELLINGEN)->post(self::INSTELLINGEN, ['account_revenue' => '<b>8200</b>'] + $invoer)->assertSessionHasErrors('account_revenue');
        $pagina('instellingen met foute invoer', self::INSTELLINGEN);
        $this->eigenaar()->post(self::INSTELLINGEN, $invoer)->assertSessionHas('success');
        $pagina('instellingen opgeslagen', self::INSTELLINGEN);

        // Zonder proefimport alleen een proefbestand
        $pagina('rapport klaar voor proef', $oktober);
        $this->bestand("{$formaat}: proefbestand", $this->eigenaar()->post(self::RAPPORT.'/2026-10/proefbestand')->assertOk());
        $this->eigenaar()->from(self::INSTELLINGEN)->post(self::INSTELLINGEN.'/proefimport', ['omzet' => 1, 'note' => 'nog niet'])->assertSessionHasErrors();
        $pagina('instellingen proefimport onvolledig', self::INSTELLINGEN);
        $this->eigenaar()->post(self::INSTELLINGEN.'/proefimport', ['omzet' => 1, 'btw' => 1, 'mollie' => 1, 'posten' => 1, 'vat_amount_kept' => 1])->assertSessionHas('success');
        $pagina('instellingen proefimport bevestigd', self::INSTELLINGEN);

        // Los geboekt: fout, erbij en er weer af
        $this->eigenaar()->from($oktober)->post(self::RAPPORT.'/los-geboekt', ['order_number' => 'PMP-BESTAATNIET', 'exact_reference' => 'x'])->assertSessionHas('error');
        $pagina('rapport los geboekt fout', $oktober);
        $this->eigenaar()->from($oktober)->post(self::RAPPORT.'/los-geboekt', ['order_number' => 'PMP-261002-VB01', 'exact_reference' => '26700001'])->assertSessionHas('success');
        $pagina('rapport los geboekt erbij', $oktober);
        $this->eigenaar()->from($oktober)->delete(self::RAPPORT.'/los-geboekt/1')->assertSessionHas('success');

        // Controleren, wijziging na de controle, definitief
        $this->eigenaar()->post(self::RAPPORT.'/2026-10/controleren')->assertSessionHas('success');
        $rapport = FinancialReport::sole();
        $pagina('rapport gecontroleerd', $oktober);
        $extra = $this->bookedOrder('PMP-261029-VB99', 1000, '2026-10-29 09:00:00', ['mollie_fee' => 35]);
        $pagina('rapport gewijzigd na controle', $oktober);
        $extra->delete();
        $this->eigenaar()->post(self::RAPPORT."/rapport/{$rapport->id}/definitief")->assertSessionHas('success');
        $pagina('rapport definitief', $oktober);

        // Te vroeg als verwerkt gemarkeerd en dat terugdraaien
        $this->eigenaar()->post(self::RAPPORT."/rapport/{$rapport->id}/verwerkt")->assertSessionHas('success');
        $pagina('rapport te vroeg verwerkt', $oktober);
        $this->eigenaar()->delete(self::RAPPORT."/rapport/{$rapport->id}/verwerkt")->assertSessionHas('success');
        $pagina('rapport teruggedraaid', $oktober);

        // De bestanden voor Exact
        $this->bestand("{$formaat}: xml", $this->eigenaar()->post(self::RAPPORT."/rapport/{$rapport->id}/xml")->assertOk());
        $this->bewaar("{$formaat}.pdf", $this->eigenaar()->get(self::RAPPORT."/rapport/{$rapport->id}/pdf")->assertOk()->getContent());
        $this->bewaar("{$formaat}.zip", $this->eigenaar()->post(self::RAPPORT."/rapport/{$rapport->id}/zip")->assertOk()->getContent());
        $pagina('rapport geexporteerd', $oktober);
        $this->eigenaar()->post(self::RAPPORT."/rapport/{$rapport->id}/verwerkt")->assertSessionHas('success');
        $pagina('rapport verwerkt', $oktober);

        // Correctie, met beide keuzes voor de boekingsdatum
        $this->bookedOrder('PMP-261030-VB98', 1000, '2026-10-30 09:00:00', ['mollie_fee' => 35]);
        $pagina('rapport correctie nodig', $oktober);
        foreach (['huidig', 'oorspronkelijk'] as $datum) {
            $this->eigenaar()->post(self::RAPPORT.'/2026-10/controleren', ['boekingsdatum' => $datum])->assertSessionHas('success');
            $pagina("rapport correctie {$datum}", $oktober);
        }
        $correctie = FinancialReport::where('version', 2)->sole();
        $this->eigenaar()->post(self::RAPPORT."/rapport/{$correctie->id}/definitief")->assertSessionHas('success');
        $this->bestand("{$formaat}: xml van de correctie", $this->eigenaar()->post(self::RAPPORT."/rapport/{$correctie->id}/xml")->assertOk());
        $this->bewaar("{$formaat}-correctie.pdf", $this->eigenaar()->get(self::RAPPORT."/rapport/{$correctie->id}/pdf")->assertOk()->getContent());
        $pagina('rapport correctie definitief', $oktober);
        $pagina('rapport eerste versie', $oktober.'&versie=1');
    }

    /** Alle velden van het formulier, met een eigen waarde per veld */
    private function instellingen(string $formaat): array
    {
        return array_merge(collect(config('accounting.defaults'))->except(['xsd_path', 'xsd_hash', 'xsd_name'])->all(), [
            'effective_from' => '2026-10-01', 'exact_product' => 'Test', 'exact_administration' => '999', 'debtor_code' => '99999',
            'mollie_settlement' => 'journal', 'xml_format' => $formaat,
            'xsd' => UploadedFile::fake()->createWithContent('schema.xsd', self::XSD),
        ]);
    }

    // ------------------------------------------------------------ de andere pagina's

    public function test_aanvragen(): void
    {
        $lijst = '/admin/aanvragen';
        $this->vergelijk('aanvragen leeg', $this->eigenaar()->get($lijst)->assertOk());
        $this->vergelijk('aanvragen archief leeg', $this->eigenaar()->get("{$lijst}?archief=1")->assertOk());

        $voorstel = ['status' => 'quoted', 'description' => "Boekje A4, 12 pagina's, geniet", 'quoted_pages' => 12, 'quantity' => 2, 'binding_type' => 'booklet',
            'print_side' => 'double', 'price_print' => 4550, 'price_shipping' => 750, 'quoted_at' => '2026-11-01 09:00:00', 'expires_at' => '2026-11-15 23:59:59'];
        $aanvragen = [
            'nieuw' => $this->aanvraag(['customer_note' => "Graag op dik papier.\nDank!", 'requested_quantity' => 5, 'rejection_reason' => 'Het formaat is groter dan A3.']),
            'nieuw zonder gegevens' => $this->aanvraag(['customer_phone' => null, 'page_count' => null, 'pdf_path' => 'pdfs/custom-format/weg.pdf']),
            'voorstel verstuurd' => $this->aanvraag($voorstel + ['admin_message' => 'Let op de marge.']),
            'verlopen' => $this->aanvraag(['expires_at' => '2026-11-04 23:59:59'] + $voorstel),
            'betaald' => $this->aanvraag(['status' => 'paid', 'paid_at' => '2026-11-02 12:00:00'] + $voorstel),
            'gearchiveerd' => $this->aanvraag(['archived_at' => '2026-11-03 12:00:00'] + $voorstel),
        ];
        $order = $this->bookedOrder('PMP-261102-MW01', 5300, '2026-11-02 12:00:00');
        $order->forceFill(['quote_request_id' => $aanvragen['betaald']->id])->save();
        $aanvragen['betaald']->forceFill(['order_id' => $order->id])->save();

        $this->vergelijk('aanvragen lijst', $this->eigenaar()->get($lijst)->assertOk());
        $this->vergelijk('aanvragen archief', $this->eigenaar()->get("{$lijst}?archief=1")->assertOk());
        foreach ($aanvragen as $naam => $aanvraag) {
            $this->vergelijk("aanvraag {$naam}", $this->eigenaar()->get("{$lijst}/{$aanvraag->id}")->assertOk());
        }

        // Foute invoer: meldingen bij de velden en de oude invoer blijft staan
        $url = "{$lijst}/{$aanvragen['nieuw']->id}";
        $this->eigenaar()->from($url)->post("{$url}/voorstel", ['description' => '', 'pages' => 0, 'quantity' => 0, 'binding_type' => 'booklet', 'print_side' => 'single',
            'price_print' => 'gratis', 'price_shipping' => 'x', 'admin_message' => str_repeat('a', 2001)])->assertSessionHasErrors();
        $this->vergelijk('aanvraag foute invoer', $this->eigenaar()->get($url)->assertOk());
    }

    public function test_back_up(): void
    {
        config(['backup.dropbox.app_key' => null, 'backup.dropbox.app_secret' => null, 'backup.dropbox.refresh_token' => null, 'backup.password' => null]);
        $this->vergelijk('back-up uit', $this->eigenaar()->get('/admin/back-up')->assertOk());

        config(['backup.dropbox.app_key' => 'a', 'backup.dropbox.app_secret' => 'b', 'backup.dropbox.refresh_token' => 'c', 'backup.password' => 'd']);
        BackupRun::create(['status' => BackupRun::SUCCEEDED, 'started_at' => '2026-11-01 04:30:00', 'finished_at' => '2026-11-01 04:31:00', 'size_bytes' => 2048000, 'file_count' => 4, 'remote_path' => '/map/bestand.zip', 'pruned' => 1]);
        BackupRun::create(['status' => BackupRun::FAILED, 'started_at' => '2026-11-02 04:30:00', 'finished_at' => '2026-11-02 04:30:05', 'message' => 'Dropbox: geen verbinding.']);
        $this->vergelijk('back-up mislukte nacht', $this->eigenaar()->get('/admin/back-up')->assertOk());

        BackupRun::create(['status' => BackupRun::REQUESTED, 'requested_by' => 'eigenaar']);
        $this->vergelijk('back-up aangevraagd', $this->eigenaar()->withSession(['backup_checks' => [
            ['ok' => true, 'label' => 'Instellingen', 'detail' => 'Alles is ingevuld.', 'hint' => null],
            ['ok' => false, 'label' => 'Dropbox', 'detail' => 'Geen verbinding.', 'hint' => 'Controleer de sleutel.'],
        ]])->get('/admin/back-up')->assertOk());
    }

    public function test_inloggen(): void
    {
        $this->vergelijk('inloggen', $this->get('/admin/login')->assertOk());
        $this->from('/admin/login')->post('/admin/login', ['username' => 'iemand', 'password' => 'fout'])->assertSessionHasErrors('login');
        $this->vergelijk('inloggen fout', $this->get('/admin/login')->assertOk());
    }

    /** Op Financieel zijn de maanden nu links. Het formulier voor het facturenoverzicht blijft wat het was. */
    public function test_financieel(): void
    {
        $this->october();
        foreach (['2026', '2025'] as $jaar) {
            $this->vergelijk("financieel {$jaar}", $this->eigenaar()->get("/admin/financieel?jaar={$jaar}")->assertOk(), ['links']);
        }
    }

    // ------------------------------------------------------------ hulpjes

    private function eigenaar(): static
    {
        return $this->withSession(['admin_authenticated' => true, 'admin_role' => 'owner', 'admin_username' => 'eigenaar', 'admin_last_activity' => now()->getTimestamp()]);
    }

    private function aanvraag(array $extra = []): QuoteRequest
    {
        Storage::disk('local')->put('pdfs/custom-format/proef.pdf', '%PDF-1.4');

        return QuoteRequest::create(array_merge([
            'status' => QuoteRequest::STATUS_NEW, 'customer_name' => 'Voorbeeldklant', 'customer_email' => 'klant@example.com', 'customer_phone' => '0612345678',
            'pdf_original_name' => 'boekje.pdf', 'pdf_path' => 'pdfs/custom-format/proef.pdf', 'page_count' => 11, 'detected_width_mm' => 300, 'detected_height_mm' => 300,
        ], $extra));
    }

    /** Vergelijkt een pagina met de vastgelegde versie. $behalve: onderdelen die bewust anders zijn. */
    private function vergelijk(string $naam, TestResponse $pagina, array $behalve = []): void
    {
        $this->bewaar(str_replace([':', ' '], ['', '-'], $naam).'.html', $pagina->getContent());
        $dit = $this->onderdelen($pagina->getContent());
        $verwacht = $this->vastgelegd($naam, $dit);
        foreach ($verwacht as $soort => $lijst) {
            if (! in_array($soort, $behalve, true)) {
                $this->assertEqualsCanonicalizing($lijst, $dit[$soort], "{$naam}: {$soort} wijkt af");
            }
        }
    }

    /** Een XML-bestand voor Exact: byte voor byte gelijk aan de vastgelegde versie */
    private function bestand(string $naam, TestResponse $antwoord): void
    {
        $this->bewaar(str_replace([':', ' '], ['', '-'], $naam).'.xml', $antwoord->getContent());
        $hash = hash('sha256', $antwoord->getContent());
        $this->assertSame($this->vastgelegd($naam, $hash), $hash, "{$naam}: de XML is niet meer gelijk");
    }

    protected function vastgelegd(string $naam, array|string $nu): array|string
    {
        static $vast = null;
        $vast ??= json_decode(file_get_contents(base_path('tests/Fixtures/admin-formulieren.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey($naam, $vast);

        return $vast[$naam];
    }

    /** Haakje om de volledige pagina's en bestanden naast elkaar te kunnen leggen */
    protected function bewaar(string $naam, string $inhoud): void {}

    /** Alles waarmee je iets kunt doen, zonder opmaak. De kop met het menu telt niet mee. */
    private function onderdelen(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);
        // Staat er een aanvraag in het paneel, dan telt de lijst ernaast niet mee
        // De knop Nieuwe aanvraag is er later bij gekomen (telefonische aanvragen)
        $buitenKop = 'not(contains(@class, "nieuwe-aanvraag")) and not(ancestor-or-self::header) and not(contains(@class, "paneel-sluit")) and not(@class="merk")'.($xpath->query('//aside')->length ? ' and ancestor::aside' : '');
        $tekst = fn (DOMElement $e) => trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x{1F7E0}\x{1F7E2}\x{1F534}]/u', '', $e->textContent)));
        $adres = fn (string $url) => preg_replace(['#^https?://localhost#', '#/maatwerk/[A-Za-z0-9]+#', '#MW-\d{6}-[A-Z0-9]{4}#'], ['', '/maatwerk/CODE', 'MW-NUMMER'], $url);
        $kenmerken = function (DOMElement $e, array $namen) use ($adres) {
            $uit = [];
            foreach ($namen as $naam) {
                if ($e->hasAttribute($naam)) {
                    $uit[$naam] = $e->getAttribute('name') === '_token' && $naam === 'value' ? 'CSRF' : $adres($e->getAttribute($naam));
                }
            }

            return $uit;
        };

        $uit = ['formulieren' => [], 'velden' => [], 'knoppen' => [], 'links' => [], 'meldingen' => []];
        foreach ($xpath->query("//form[{$buitenKop}]") as $form) {
            $uit['formulieren'][] = $kenmerken($form, ['action', 'method', 'enctype', 'target', 'onsubmit'])
                + ['verborgen' => array_map(fn ($v) => $kenmerken($v, ['name', 'value']), iterator_to_array($xpath->query('.//input[@type="hidden"]', $form)))];
        }
        foreach ($xpath->query("//*[self::input or self::select or self::textarea][{$buitenKop}][not(@type='hidden')]") as $veld) {
            $form = $xpath->query('ancestor::form', $veld)->item(0);
            $uit['velden'][] = $kenmerken($veld, ['type', 'name', 'value', 'required', 'disabled', 'readonly', 'checked', 'min', 'max', 'maxlength', 'accept', 'inputmode', 'placeholder', 'autocomplete'])
                + ['in' => $form ? $adres($form->getAttribute('action')) : null]
                + ($veld->nodeName === 'textarea' ? ['tekst' => $veld->textContent] : [])
                + ($veld->nodeName === 'select' ? ['keuzes' => array_map(fn ($o) => $kenmerken($o, ['value', 'selected']) + ['tekst' => $tekst($o)], iterator_to_array($xpath->query('.//option', $veld)))] : []);
        }
        foreach ($xpath->query("//button[{$buitenKop}]") as $knop) {
            $form = $xpath->query('ancestor::form', $knop)->item(0);
            $uit['knoppen'][] = ['tekst' => $tekst($knop), 'in' => $form ? $adres($form->getAttribute('action')) : null] + $kenmerken($knop, ['disabled', 'name', 'value']);
        }
        foreach ($xpath->query("//a[{$buitenKop}]") as $link) {
            $uit['links'][] = ['tekst' => $tekst($link)] + $kenmerken($link, ['href', 'target']);
        }
        foreach ($xpath->query("//*[contains(concat(' ', @class, ' '), ' alert ') or contains(concat(' ', @class, ' '), ' error ') or contains(@class, 'error-message')] | //ul[contains(@class, 'checks')]/li") as $melding) {
            $uit['meldingen'][] = $tekst($melding);
        }

        return $uit;
    }
}
