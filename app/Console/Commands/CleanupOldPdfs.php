<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CleanupOldPdfs extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'pdfs:cleanup {--days=7 : Number of days after which to delete PDFs}';

    /**
     * The console command description.
     */
    protected $description = 'Archiveer afgehandelde bestellingen ouder dan X dagen en verwijder hun PDF (standaard 7 dagen)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoffDate = now()->subDays($days);
        
        $this->info("Zoeken naar PDF's ouder dan {$days} dagen (voor {$cutoffDate->format('d-m-Y H:i')})...");

        // Afgehandelde orders: PDF, inslag, thumbnail en labels weg en meteen naar het
        // archief. Ook als de PDF eerder al was opgeruimd, zodat de werklijst leeg blijft.
        $orders = Order::whereNull('archived_at')
            ->where('created_at', '<', $cutoffDate)
            ->whereIn('status', ['shipped', 'delivered', 'cancelled', 'refunded'])
            ->get();

        $deleted = 0;
        $errors = 0;

        foreach ($orders as $order) {
            try {
                $order->archive();
                $deleted++;
                $this->line("  ✓ Gearchiveerd: {$order->order_number} ({$order->pdf_original_name})");
                Log::info("PDF cleanup: order {$order->order_number} gearchiveerd, bestanden verwijderd");
            } catch (\Exception $e) {
                $errors++;
                $this->error("  ✗ Fout bij {$order->order_number}: {$e->getMessage()}");
                Log::error("PDF cleanup error for order {$order->order_number}: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info("Klaar! {$deleted} bestelling(en) gearchiveerd en opgeruimd, {$errors} fouten.");

        return self::SUCCESS;
    }
}
