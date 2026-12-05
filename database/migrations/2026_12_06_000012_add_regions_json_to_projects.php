<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('projects') && !Schema::hasColumn('projects', 'regions_json')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->json('regions_json')->nullable()->after('lot_schema');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'regions_json')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('regions_json');
            });
        }
    }
};
