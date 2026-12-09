<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aanvragen voor een afwijkend formaat. De klant stuurt een PDF in die de site
        // niet zelf kan verwerken; de admin zet er een prijs op en de klant betaalt via
        // een persoonlijke link. Pas bij betalen ontstaat er een gewone order.
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique(); // MW-261207-AB12
            $table->string('token', 64)->unique(); // geheim deel van de betaallink
            $table->string('status', 20)->default('new'); // new, quoted, paid

            // Wat de klant instuurde
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone')->nullable();
            $table->unsignedInteger('requested_quantity')->nullable();
            $table->text('customer_note')->nullable();
            $table->string('pdf_original_name');
            $table->string('pdf_path');

            // Wat de site zelf in de PDF zag
            $table->unsignedInteger('page_count')->nullable();
            $table->decimal('detected_width_mm', 6, 1)->nullable();
            $table->decimal('detected_height_mm', 6, 1)->nullable();
            $table->string('rejection_reason', 500)->nullable();

            // Het prijsvoorstel van de admin
            $table->string('description')->nullable();
            $table->unsignedInteger('quoted_pages')->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->string('binding_type', 10)->nullable(); // booklet, loose
            $table->string('print_side', 10)->nullable(); // single, double
            $table->unsignedInteger('price_print')->nullable(); // centen, incl. btw
            $table->unsignedInteger('price_shipping')->nullable(); // centen, incl. btw
            $table->text('admin_message')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            // De betaalde order
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Order uit een prijsvoorstel: eigen omschrijving, geen automatische inslag
            $table->foreignId('quote_request_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('custom_description')->nullable()->after('quote_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_request_id');
            $table->dropColumn('custom_description');
        });

        Schema::dropIfExists('quote_requests');
    }
};
