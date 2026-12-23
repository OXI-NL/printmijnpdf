<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Maandrapportage en Exact-export (docs/maandrapportage.md). Alleen nieuwe tabellen: bestaande blijven ongemoeid. */
return new class extends Migration
{
    public function up(): void
    {
        // Elke wijziging is een nieuwe rij met een ingangsdatum; een rij wordt nooit aangepast.
        Schema::create('accounting_settings', function (Blueprint $table) {
            $table->id();
            $table->date('effective_from');
            $table->text('data');
            $table->string('created_by')->nullable();
            $table->timestamps();

            $table->index('effective_from');
        });

        // Geslaagde proefimports in Exact. config_hash: geldt alleen zolang de technische instellingen gelijk blijven.
        Schema::create('exact_trial_imports', function (Blueprint $table) {
            $table->id();
            $table->string('config_hash', 64)->index();
            $table->boolean('vat_amount_kept')->default(false);
            $table->string('note', 500)->nullable();
            $table->string('confirmed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('financial_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('version');
            $table->string('kind', 20); // regulier, correctie
            $table->string('status', 20); // concept, gecontroleerd, definitief, geexporteerd, verwerkt
            $table->string('correction_state', 20)->nullable(); // nodig, gecorrigeerd
            $table->string('report_number', 40)->unique();
            $table->string('booking_reference', 40)->unique();
            $table->date('booking_date');
            $table->longText('settings'); // de instellingen zoals gebruikt
            $table->longText('data'); // alle regels en totalen
            $table->longText('checks');
            $table->string('data_hash', 64);
            $table->string('check_result', 10); // ok, warn, block
            $table->timestamp('generated_at')->nullable();
            $table->string('generated_by')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->string('finalized_by')->nullable();
            $table->timestamp('exported_at')->nullable();
            $table->string('exported_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('processed_by')->nullable();
            // Bestanden van een definitieve rapportage: één keer gemaakt, daarna altijd dezelfde bytes
            $table->string('pdf_path')->nullable();
            $table->string('pdf_hash', 64)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('xml_hash', 64)->nullable();
            $table->longText('xml_settings')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month', 'version']);
        });

        // Logboek: wie deed wat en wanneer
        Schema::create('financial_report_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_report_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event', 40);
            $table->string('user')->nullable();
            $table->string('details', 1000)->nullable();
            $table->timestamps();
        });

        // Facturen die al los in Exact staan: die omzet hoort niet nog eens in de verzamelboeking.
        Schema::create('separate_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->string('exact_reference');
            $table->string('registered_by')->nullable();
            $table->timestamps();
        });

        // Kopie van de mutaties op de Mollie-balance (alleen gelezen, nooit gewijzigd bij Mollie). Bedragen in centen.
        Schema::create('mollie_balance_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 60)->unique();
            $table->string('type', 60);
            $table->timestamp('occurred_at')->nullable()->index();
            $table->integer('initial_amount');
            $table->integer('deductions')->default(0);
            $table->integer('result_amount');
            $table->string('payment_id', 60)->nullable()->index();
            $table->string('refund_id', 60)->nullable()->index();
            $table->string('chargeback_id', 60)->nullable();
            $table->string('settlement_id', 60)->nullable();
            $table->timestamps();
        });

        // Wat er per maand bij Mollie is opgehaald. Null = niet beschikbaar, en dat is iets anders dan nul.
        Schema::create('mollie_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->timestamp('transactions_synced_at')->nullable();
            $table->integer('opening_balance')->nullable();
            $table->integer('closing_balance')->nullable();
            $table->text('invoices')->nullable();
            $table->text('errors')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['mollie_periods', 'mollie_balance_transactions', 'separate_bookings', 'financial_report_events', 'financial_reports', 'exact_trial_imports', 'accounting_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
