<?php

namespace App\Services\Backup;

use App\Models\Order;
use App\Services\OrderThumbnailService;
use Illuminate\Support\Facades\Storage;

/**
 * Welke bestanden er naast de database in de back-up gaan:
 *
 * - de facturen, creditnota's en verzendlabels (de mappen uit config backup.directories);
 * - de PDF van de klant en het voorbeeldplaatje, maar alleen van orders die nog gemaakt moeten worden. Is een order
 *   verzonden, afgeleverd of vervallen, dan gaat de PDF niet meer mee (keuze eigenaar, 30-11-2026);
 * - .env.
 *
 * Niet mee: de inslag-PDF's (opnieuw te maken met de knop in de admin), de cache, de sessies en de logboeken.
 */
class BackupFiles
{
    /**
     * @return array<string, string> naam in de ZIP => pad op de server
     */
    public function all(): array
    {
        $disk = Storage::disk('local');
        $prefix = self::diskPrefix();
        $files = [];

        foreach ((array) config('backup.directories', []) as $directory) {
            foreach ($disk->allFiles(trim((string) $directory, '/')) as $relative) {
                $files[$prefix.$relative] = $disk->path($relative);
            }
        }

        foreach ($this->openOrders() as $order) {
            foreach ([$order->pdf_path, OrderThumbnailService::pathFor($order)] as $relative) {
                if ($relative && $disk->exists($relative)) {
                    $files[$prefix.ltrim($relative, '/')] = $disk->path($relative);
                }
            }
        }

        foreach ((array) config('backup.files', []) as $name => $path) {
            if (is_file((string) $path)) {
                $files[(string) $name] = (string) $path;
            }
        }

        return $files;
    }

    /**
     * Hoeveel er meegaat, voor de test op Admin → Back-up.
     *
     * @return array{files: int, bytes: int, order_pdfs: int}
     */
    public function summary(): array
    {
        $files = $this->all();
        $bytes = 0;
        foreach ($files as $path) {
            $bytes += (int) @filesize($path);
        }

        return ['files' => count($files), 'bytes' => $bytes, 'order_pdfs' => $this->openOrders()->count()];
    }

    /**
     * Zo heet de schijf 'local' in de ZIP: dezelfde plek als op de server, zodat terugzetten kopiëren is.
     */
    public static function diskPrefix(): string
    {
        $root = rtrim(str_replace('\\', '/', Storage::disk('local')->path('')), '/');
        $app = rtrim(str_replace('\\', '/', storage_path('app')), '/');
        $base = rtrim(str_replace('\\', '/', base_path()), '/');

        // Staat de schijf ergens anders (in de tests is hij nagemaakt), dan de naam die hij op de server heeft.
        return $root === $app || str_starts_with($root, $app.'/')
            ? ltrim(substr($root, strlen($base)), '/').'/'
            : 'storage/app/private/';
    }

    /** Orders met een PDF die nog gemaakt moeten worden. */
    private function openOrders()
    {
        return Order::query()
            ->whereNotNull('pdf_path')
            ->whereNotIn('status', (array) config('backup.skip_pdf_statuses', []))
            ->orderBy('id')
            ->get(['id', 'status', 'pdf_path']);
    }
}
