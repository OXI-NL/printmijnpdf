<?php

namespace App\Services\Backup;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Kleine eigen koppeling met Dropbox voor de back-up: een bestand uploaden, een map uitlezen en een bestand weghalen.
 *
 * Geen extra pakket: spatie/flysystem-dropbox vraagt Guzzle 7 en deze site draait op Guzzle 8. De site praat daarom
 * rechtstreeks met de HTTP-API van Dropbox, met de sleutel en het geheim van de Dropbox-app en een refresh-token.
 * Daarmee haalt hij per keer een toegangstoken op (vier uur geldig); dat token wordt nergens bewaard.
 * Ontwerp overgenomen van het ERP (erp.nivo.com), waar het sinds 26-11-2026 draait.
 */
class DropboxClient
{
    /** Zoveel bytes gaan er per aanroep mee. Dropbox staat 150 MB toe; kleiner houdt het geheugengebruik laag. */
    public const CHUNK_BYTES = 16 * 1024 * 1024;

    private const TOKEN_URL = 'https://api.dropboxapi.com/oauth2/token';

    private const API_URL = 'https://api.dropboxapi.com/2/';

    private const CONTENT_URL = 'https://content.dropboxapi.com/2/';

    private const SETTINGS = ['app_key' => 'DROPBOX_APP_KEY', 'app_secret' => 'DROPBOX_APP_SECRET', 'refresh_token' => 'DROPBOX_REFRESH_TOKEN'];

    private ?string $token = null;

    /**
     * De namen van de instellingen in .env die nog leeg zijn.
     *
     * @return array<int, string>
     */
    public static function missingSettings(): array
    {
        return array_values(array_filter(
            self::SETTINGS,
            fn (string $name, string $key) => trim((string) config("backup.dropbox.{$key}")) === '',
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    public static function isConfigured(): bool
    {
        return self::missingSettings() === [];
    }

    /**
     * Zet een bestand in Dropbox; bestaat het pad al, dan wordt het overschreven. Mappen die nog niet bestaan maakt
     * Dropbox zelf aan. Een groot bestand gaat in stukken (uploadsessie).
     *
     * @return array<string, mixed> wat Dropbox over het bestand teruggeeft (onder meer path_display en size)
     */
    public function upload(string $localFile, string $remotePath, ?int $chunkBytes = null): array
    {
        $size = is_file($localFile) ? (int) filesize($localFile) : 0;
        $handle = $size > 0 ? fopen($localFile, 'rb') : false;
        if ($handle === false) {
            throw BackupException::dropbox('het bestand om te versturen ontbreekt of is leeg.');
        }

        $chunk = max(1, $chunkBytes ?? self::CHUNK_BYTES);
        $commit = ['path' => self::path($remotePath), 'mode' => 'overwrite', 'autorename' => false, 'mute' => true];

        try {
            if ($size <= $chunk) {
                $response = $this->content('files/upload', $commit, self::read($handle, $size));
            } else {
                // Begin, stukken ertussen, en het laatste stuk gaat mee met het afronden: zo is geen aanroep leeg.
                $first = self::read($handle, $chunk);
                $start = $this->content('files/upload_session/start', ['close' => false], $first);
                $session = (string) $this->ensure($start, 'het versturen kon niet beginnen')->json('session_id');
                $offset = strlen($first);

                while ($size - $offset > $chunk) {
                    $data = self::read($handle, $chunk);
                    $append = $this->content('files/upload_session/append_v2', ['cursor' => ['session_id' => $session, 'offset' => $offset], 'close' => false], $data);
                    $this->ensure($append, 'het versturen is onderweg afgebroken');
                    $offset += strlen($data);
                }

                $response = $this->content(
                    'files/upload_session/finish',
                    ['cursor' => ['session_id' => $session, 'offset' => $offset], 'commit' => $commit],
                    self::read($handle, $size - $offset),
                );
            }
        } finally {
            fclose($handle);
        }

        // De grootte die Dropbox terugmeldt moet kloppen met wat er is verstuurd.
        $metadata = (array) $this->ensure($response, 'het bestand kon niet worden opgeslagen')->json();
        if ((int) ($metadata['size'] ?? -1) !== $size) {
            throw BackupException::dropbox("het bestand is niet volledig aangekomen ({$size} bytes verstuurd, Dropbox meldt ".(int) ($metadata['size'] ?? 0).').');
        }

        return $metadata;
    }

    /**
     * De bestanden in een map (geen submappen). Bestaat de map nog niet, dan is de lijst leeg.
     *
     * @return array<int, array{name: string, path: string, size: int, modified: string}>
     */
    public function listFiles(string $folder): array
    {
        $response = $this->rpc('files/list_folder', ['path' => self::path($folder), 'recursive' => false, 'limit' => 1000]);
        if ($response->status() === 409 && str_starts_with((string) $response->json('error_summary'), 'path/not_found')) {
            return [];
        }
        $entries = (array) $this->ensure($response, 'de map kon niet worden uitgelezen')->json('entries', []);

        while ($response->json('has_more') === true) {
            $response = $this->ensure($this->rpc('files/list_folder/continue', ['cursor' => (string) $response->json('cursor')]), 'de map kon niet worden uitgelezen');
            $entries = array_merge($entries, (array) $response->json('entries', []));
        }

        $files = [];
        foreach ($entries as $entry) {
            // Alleen bestanden: een map telt niet mee en wordt nooit opgeruimd.
            if (($entry['.tag'] ?? '') === 'file') {
                $files[] = [
                    'name' => (string) ($entry['name'] ?? ''),
                    'path' => (string) ($entry['path_display'] ?? $entry['path_lower'] ?? ''),
                    'size' => (int) ($entry['size'] ?? 0),
                    'modified' => (string) ($entry['server_modified'] ?? ''),
                ];
            }
        }

        return $files;
    }

    /** Haalt een bestand weg. Is het er al niet meer, dan is dat goed. */
    public function delete(string $path): void
    {
        $response = $this->rpc('files/delete_v2', ['path' => self::path($path)]);
        if ($response->status() === 409 && str_contains((string) $response->json('error_summary'), 'not_found')) {
            return;
        }
        $this->ensure($response, 'een oude back-up kon niet worden weggehaald');
    }

    /** Een pad zoals Dropbox het wil: beginnend met een schuine streep, en leeg voor de hoofdmap. */
    public static function path(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/ ');

        return $path === '' ? '' : '/'.$path;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function content(string $endpoint, array $arguments, string $body): Response
    {
        // De argumenten gaan in een header mee: alleen ASCII, dus alles daarbuiten als \uXXXX (zo vraagt Dropbox het).
        $json = str_replace("\x7f", '\u007f', (string) json_encode($arguments));

        return $this->send(fn (string $token) => Http::withToken($token)
            ->withHeaders(['Dropbox-API-Arg' => $json])
            ->withBody($body, 'application/octet-stream')
            ->connectTimeout(15)->timeout(600)
            ->post(self::CONTENT_URL.$endpoint));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function rpc(string $endpoint, array $parameters): Response
    {
        return $this->send(fn (string $token) => Http::withToken($token)
            ->acceptJson()->asJson()
            ->connectTimeout(15)->timeout(60)
            ->post(self::API_URL.$endpoint, $parameters));
    }

    /**
     * Voert een aanroep uit met een geldig toegangstoken. Weigert Dropbox het token (verlopen), dan één keer opnieuw
     * met een vers token.
     *
     * @param  callable(string): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request($this->accessToken());
            if ($response->status() === 401) {
                $response = $request($this->accessToken(fresh: true));
            }

            return $response;
        } catch (ConnectionException $e) {
            throw BackupException::dropbox('geen verbinding ('.Str::limit($e->getMessage(), 200).').');
        }
    }

    private function accessToken(bool $fresh = false): string
    {
        if (! $fresh && $this->token !== null) {
            return $this->token;
        }

        $missing = self::missingSettings();
        if ($missing !== []) {
            throw BackupException::notConfigured($missing);
        }

        try {
            $response = Http::asForm()
                ->withBasicAuth((string) config('backup.dropbox.app_key'), (string) config('backup.dropbox.app_secret'))
                ->connectTimeout(15)->timeout(30)
                ->post(self::TOKEN_URL, ['grant_type' => 'refresh_token', 'refresh_token' => (string) config('backup.dropbox.refresh_token')]);
        } catch (ConnectionException $e) {
            throw BackupException::dropbox('geen verbinding ('.Str::limit($e->getMessage(), 200).').');
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw BackupException::dropbox('de toegang wordt geweigerd ('.self::describe($response).'). Controleer DROPBOX_APP_KEY, DROPBOX_APP_SECRET en DROPBOX_REFRESH_TOKEN.'.self::hint($response));
        }

        return $this->token = $token;
    }

    private function ensure(Response $response, string $what): Response
    {
        if (! $response->successful()) {
            throw BackupException::dropbox($what.' ('.self::describe($response).').'.self::hint($response));
        }

        return $response;
    }

    /** Wat Dropbox zei, kort en zonder geheimen: de statuscode met de samenvatting van de fout. */
    private static function describe(Response $response): string
    {
        $summary = self::summary($response);

        return 'HTTP '.$response->status().($summary !== '' ? ': '.$summary : '');
    }

    /** Een zin erachteraan voor de fouten waar de beheerder zelf iets aan kan doen. */
    private static function hint(Response $response): string
    {
        // De hele reactie: de soort fout staat niet altijd in de samenvatting (invalid_grant staat in "error").
        $body = $response->body();

        return match (true) {
            str_contains($body, 'insufficient_space') => ' De Dropbox is vol.',
            str_contains($body, 'missing_scope') => ' De Dropbox-app mist een recht: zet files.content.write en files.metadata.read aan en maak een nieuw refresh-token.',
            str_contains($body, 'invalid_grant') => ' Het refresh-token is ingetrokken of hoort bij een andere Dropbox-app.',
            default => '',
        };
    }

    private static function summary(Response $response): string
    {
        $summary = $response->json('error_summary') ?? $response->json('error_description') ?? $response->json('error');
        $summary = is_string($summary) && $summary !== '' ? $summary : Str::limit(trim(strip_tags($response->body())), 200);

        return rtrim($summary, '/. ');
    }

    /**
     * Leest precies zoveel bytes (of tot het einde van het bestand).
     *
     * @param  resource  $handle
     */
    private static function read($handle, int $bytes): string
    {
        $data = '';
        while (strlen($data) < $bytes && ! feof($handle)) {
            $part = fread($handle, $bytes - strlen($data));
            if ($part === false || $part === '') {
                break;
            }
            $data .= $part;
        }

        return $data;
    }
}
