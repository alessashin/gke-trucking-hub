<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pod_photos')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            if (Schema::hasColumn('pod_photos', 'watermarked_path')) {
                DB::statement('ALTER TABLE pod_photos ALTER COLUMN watermarked_path TYPE TEXT');
            }
            if (Schema::hasColumn('pod_photos', 'original_path')) {
                DB::statement('ALTER TABLE pod_photos ALTER COLUMN original_path TYPE TEXT');
            }
            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            if (Schema::hasColumn('pod_photos', 'watermarked_path')) {
                DB::statement('ALTER TABLE pod_photos MODIFY watermarked_path LONGTEXT NULL');
            }
            if (Schema::hasColumn('pod_photos', 'original_path')) {
                DB::statement('ALTER TABLE pod_photos MODIFY original_path LONGTEXT NULL');
            }
            return;
        }

        // SQLite / generic Schema fallback
        Schema::table('pod_photos', function (Blueprint $table) {
            if (Schema::hasColumn('pod_photos', 'watermarked_path')) {
                $table->longText('watermarked_path')->nullable()->change();
            }
            if (Schema::hasColumn('pod_photos', 'original_path')) {
                $table->longText('original_path')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('pod_photos')) {
            return;
        }

        Schema::table('pod_photos', function (Blueprint $table) {
            if (Schema::hasColumn('pod_photos', 'watermarked_path')) {
                $table->string('watermarked_path', 255)->nullable()->change();
            }
            if (Schema::hasColumn('pod_photos', 'original_path')) {
                $table->string('original_path', 255)->nullable()->change();
            }
        });
    }
};
