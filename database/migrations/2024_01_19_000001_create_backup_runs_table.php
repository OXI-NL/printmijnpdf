<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Eigen nachtelijke back-up naar Dropbox (docs/back-up.md). Per back-up één regel: wanneer, hoe groot,
        // waar hij staat en waarom hij mislukte. Admin → Back-up leest hieruit of er vannacht een is gemaakt.
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20); // requested, running, succeeded, failed
            $table->string('requested_by')->nullable(); // wie op de knop drukte; leeg bij de nachtelijke
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('file_count')->nullable();
            $table->string('remote_path', 500)->nullable();
            $table->unsignedSmallInteger('pruned')->default(0);
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
