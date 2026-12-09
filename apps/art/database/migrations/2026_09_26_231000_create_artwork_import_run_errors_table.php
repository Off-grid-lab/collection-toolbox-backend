<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('artwork_import_run_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_import_run_id')->constrained('artwork_import_runs')->cascadeOnDelete();
            $table->unsignedInteger('row')->nullable();
            $table->string('identifier')->nullable();
            $table->foreignId('artwork_id')->nullable()->index()->constrained('artworks')->nullOnDelete();
            $table->text('message');
            $table->timestamps();

            $table->index(['artwork_import_run_id', 'row']);
            $table->index('identifier');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artwork_import_run_errors');
    }
};
