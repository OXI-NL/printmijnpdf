<?php

namespace Tests\Feature;

use App\Services\Backup\BackupException;
use App\Services\Backup\DropboxClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** De eigen kleine koppeling met Dropbox voor de back-up: token ophalen, in delen versturen, fouten uitleggen */
class BackupDropboxClientTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        config(['backup.dropbox.app_key' => 'sleutel', 'backup.dropbox.app_secret' => 'geheim', 'backup.dropbox.refresh_token' => 'verversen']);
        $this->file = tempnam(sys_get_temp_dir(), 'pmp-dropbox-');
        file_put_contents($this->file, '0123456789');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_groot_bestand_gaat_in_delen(): void
    {
        $calls = [];
        Http::fake(function (Request $request) use (&$calls) {
            if (str_ends_with($request->url(), '/oauth2/token')) {
                return Http::response(['access_token' => 'toegang']);
            }
            $calls[] = [basename($request->url()), json_decode($request->header('Dropbox-API-Arg')[0], true), $request->body()];

            return match (basename($request->url())) {
                'start' => Http::response(['session_id' => 'sessie-1']),
                'append_v2' => Http::response(null),
                'finish' => Http::response(['path_display' => '/Map/bestand.zip', 'size' => 10]),
            };
        });

        $metadata = (new DropboxClient)->upload($this->file, 'Map/bestand.zip', chunkBytes: 4);

        $this->assertSame(10, $metadata['size']);
        $this->assertSame(['start', 'append_v2', 'finish'], array_column($calls, 0));
        $this->assertSame(['0123', '4567', '89'], array_column($calls, 2));
        $this->assertSame(['session_id' => 'sessie-1', 'offset' => 4], $calls[1][1]['cursor']);
        $this->assertSame(['session_id' => 'sessie-1', 'offset' => 8], $calls[2][1]['cursor']);
        $this->assertSame(['path' => '/Map/bestand.zip', 'mode' => 'overwrite', 'autorename' => false, 'mute' => true], $calls[2][1]['commit']);

        // Het token komt uit de refresh-token, met de sleutel en het geheim van de app
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/oauth2/token')
            && $request['grant_type'] === 'refresh_token'
            && $request['refresh_token'] === 'verversen'
            && $request->header('Authorization')[0] === 'Basic '.base64_encode('sleutel:geheim'));
    }

    public function test_verlopen_token_wordt_een_keer_ververst(): void
    {
        $tokens = 0;
        Http::fake(function (Request $request) use (&$tokens) {
            if (str_ends_with($request->url(), '/oauth2/token')) {
                return Http::response(['access_token' => 'toegang-'.++$tokens]);
            }

            return $request->header('Authorization')[0] === 'Bearer toegang-1'
                ? Http::response(['error_summary' => 'expired_access_token/'], 401)
                : Http::response(['entries' => [['.tag' => 'file', 'name' => 'a.zip', 'path_display' => '/Map/a.zip', 'size' => 5]], 'has_more' => false]);
        });

        $files = (new DropboxClient)->listFiles('/Map');

        $this->assertSame(2, $tokens);
        $this->assertSame('a.zip', $files[0]['name']);
    }

    public function test_map_die_nog_niet_bestaat_is_een_lege_lijst(): void
    {
        Http::fake([
            '*/oauth2/token' => Http::response(['access_token' => 'toegang']),
            '*/files/list_folder' => Http::response(['error_summary' => 'path/not_found/..'], 409),
        ]);

        $this->assertSame([], (new DropboxClient)->listFiles('/Nieuwe-map'));
    }

    public function test_geweigerde_toegang_legt_uit_wat_er_mis_is_zonder_geheimen(): void
    {
        Http::fake(['*/oauth2/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'refresh token is invalid or revoked'], 400)]);

        try {
            (new DropboxClient)->listFiles('/Map');
            $this->fail('Er had een fout moeten komen.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('de toegang wordt geweigerd', $e->getMessage());
            $this->assertStringContainsString('ingetrokken of hoort bij een andere Dropbox-app', $e->getMessage());
            $this->assertStringNotContainsString('geheim', $e->getMessage());
            $this->assertStringNotContainsString('verversen', $e->getMessage());
        }
    }

    public function test_zonder_instellingen_gaat_er_niets_naar_buiten(): void
    {
        config(['backup.dropbox.refresh_token' => '']);
        Http::fake();

        $this->assertSame(['DROPBOX_REFRESH_TOKEN'], DropboxClient::missingSettings());
        try {
            (new DropboxClient)->listFiles('/Map');
            $this->fail('Er had een fout moeten komen.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('DROPBOX_REFRESH_TOKEN', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
