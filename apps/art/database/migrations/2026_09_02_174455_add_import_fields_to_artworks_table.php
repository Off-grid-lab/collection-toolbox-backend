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
        Schema::table('artworks', function (Blueprint $table) {
            $table->foreignId('artwork_import_id')->nullable()->constrained('artwork_imports')->nullOnDelete();
            $table->index(['artwork_import_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            $table->dropIndex(['artwork_import_id', 'id']);
            $table->dropConstrainedForeignId('artwork_import_id');
        });
    }
};
