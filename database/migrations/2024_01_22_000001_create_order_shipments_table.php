<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Eén rij per zending: de eerste levering en elke herdruk, vervanging of nalevering.
        // Een rij zonder shipped_at is een opnieuw-verzenden waarvan het label al gemaakt is.
        Schema::create('order_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('delivery_type', 20);
            $table->string('reason', 30)->nullable();
            $table->text('customer_message')->nullable();
            $table->string('track_trace', 50)->nullable();
            $table->string('postnl_product', 30)->nullable();
            $table->string('postnl_label_path')->nullable();
            $table->timestamp('postnl_label_created_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'sequence']);
        });

        // Al verzonden bestellingen krijgen hun eerste zending, zodat een herdruk zending 2 wordt
        $now = now();
        DB::table('orders')->whereNotNull('shipped_at')->orderBy('id')->each(function ($order) use ($now) {
            DB::table('order_shipments')->insert([
                'order_id' => $order->id,
                'sequence' => 1,
                'delivery_type' => $order->delivery_type ?: 'shipping',
                'track_trace' => $order->track_trace,
                'postnl_product' => $order->postnl_product,
                'shipped_at' => $order->shipped_at,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipments');
    }
};
