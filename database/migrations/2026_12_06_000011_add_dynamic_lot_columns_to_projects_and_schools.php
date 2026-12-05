<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('projects') && !Schema::hasColumn('projects', 'lot_schema')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->json('lot_schema')->nullable();
            });
        }

        if (Schema::hasTable('schools')) {
            Schema::table('schools', function (Blueprint $table) {
                if (!Schema::hasColumn('schools', 'lot_allocations')) {
                    $table->json('lot_allocations')->nullable();
                }
                if (!Schema::hasColumn('schools', 'assigned_lots_label')) {
                    $table->string('assigned_lots_label', 255)->default('');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'lot_schema')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('lot_schema');
            });
        }
        if (Schema::hasTable('schools')) {
            Schema::table('schools', function (Blueprint $table) {
                if (Schema::hasColumn('schools', 'lot_allocations')) {
                    $table->dropColumn('lot_allocations');
                }
                if (Schema::hasColumn('schools', 'assigned_lots_label')) {
                    $table->dropColumn('assigned_lots_label');
                }
            });
        }
    }
};
