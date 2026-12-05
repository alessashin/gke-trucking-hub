<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('schools')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE schools DROP CONSTRAINT IF EXISTS schools_school_id_unique');
            DB::statement('ALTER TABLE schools DROP CONSTRAINT IF EXISTS schools_school_id_key');
            DB::statement('DROP INDEX IF EXISTS schools_school_id_unique');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_schools_project_school ON schools (project_id, school_id)');
            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            try {
                Schema::table('schools', function (Blueprint $table) {
                    $table->dropUnique(['school_id']);
                });
            } catch (\Throwable $e) {
                // Ignore if already dropped
            }
            Schema::table('schools', function (Blueprint $table) {
                $table->unique(['project_id', 'school_id'], 'uq_schools_project_school');
            });
            return;
        }

        // SQLite / generic fallback
        try {
            Schema::table('schools', function (Blueprint $table) {
                $table->dropUnique('schools_school_id_unique');
            });
        } catch (\Throwable $e) {
            // Ignore if index name differs
        }
        Schema::table('schools', function (Blueprint $table) {
            $table->unique(['project_id', 'school_id'], 'uq_schools_project_school');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('schools')) {
            return;
        }

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_schools_project_school');
            return;
        }

        try {
            Schema::table('schools', function (Blueprint $table) {
                $table->dropUnique('uq_schools_project_school');
            });
        } catch (\Throwable $e) {
            // Ignore
        }
    }
};
