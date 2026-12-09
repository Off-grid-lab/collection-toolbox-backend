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
        Schema::create('artwork_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file_name')->unique();
            $table->boolean('delete_missing')->default(false);
            $table->timestamps();
        });

        Schema::create('artwork_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_import_id')->constrained('artwork_imports')->cascadeOnDelete();
            $table->string('file_name');
            $table->string('path');
            $table->string('disk')->default('local');
            $table->boolean('delete_missing')->default(false);
            $table->string('status')->default('queued');
            $table->jsonb('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['artwork_import_id', 'id']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('artwork_import_runs');
        Schema::dropIfExists('artwork_imports');
    }
};
