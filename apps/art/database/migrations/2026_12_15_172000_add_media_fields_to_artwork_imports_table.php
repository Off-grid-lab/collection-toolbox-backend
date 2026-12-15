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
        Schema::table('artwork_imports', function (Blueprint $table) {
            $table->string('storage_directory')->nullable()->after('file_name');
        });

        Schema::table('artwork_import_runs', function (Blueprint $table) {
            $table->string('storage_directory')->nullable()->after('disk');
            $table->jsonb('media_summary')->nullable()->after('error');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artwork_import_runs', function (Blueprint $table) {
            $table->dropColumn(['storage_directory', 'media_summary']);
        });

        Schema::table('artwork_imports', function (Blueprint $table) {
            $table->dropColumn('storage_directory');
        });
    }
};
