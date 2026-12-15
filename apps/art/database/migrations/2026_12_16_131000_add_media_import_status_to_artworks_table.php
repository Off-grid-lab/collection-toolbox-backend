<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artworks', function (Blueprint $table): void {
            $table->string('media_import_status')->nullable()->after('artwork_import_id');
            $table->text('media_import_error')->nullable()->after('media_import_status');
        });
    }

    public function down(): void
    {
        Schema::table('artworks', function (Blueprint $table): void {
            $table->dropColumn(['media_import_status', 'media_import_error']);
        });
    }
};
