<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table) {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('name', 200);
                $table->string('client_name', 200)->default('Department of Education (DepEd)');
                $table->string('contract_no', 200)->nullable();
                $table->string('cargo_type', 150)->default('Educational Equipment');
                $table->text('description')->nullable();
                $table->string('status', 30)->default('Active');
                $table->timestamps();
            });
        }

        // Seed initial 3 contract workspaces
        $now = now();
        $seeds = [
            [
                'code' => 'SME2',
                'name' => 'SME 2 - Science & Math Equipment',
                'client_name' => 'Department of Education (DepEd - BLR)',
                'contract_no' => '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                'cargo_type' => 'Science & Math Equipment (Lots 2, 9 & 11)',
                'description' => 'Nationwide DepEd SME 2 Science, Mathematics Equipment & Anatomy Models distribution.',
                'status' => 'Active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'MEXICO',
                'name' => 'MEXICO',
                'client_name' => 'DepEd / GKE Delivery Contract (MEXICO)',
                'contract_no' => 'GKE-MEXICO-2026-001',
                'cargo_type' => 'Contract Delivery Cargo',
                'description' => 'Dedicated MEXICO workspace ready for its own Excel masterlist upload and regional allocations.',
                'status' => 'Active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'TEXTBOOKS',
                'name' => 'Textbooks',
                'client_name' => 'Department of Education (DepEd - Textbooks)',
                'contract_no' => 'DEPED-TXB-2026-001',
                'cargo_type' => 'Textbooks & Learning Modules',
                'description' => 'Dedicated Textbooks workspace ready for textbook lot/school masterlist upload.',
                'status' => 'Active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];
        foreach ($seeds as $seed) {
            if (!DB::table('projects')->where('code', $seed['code'])->exists()) {
                DB::table('projects')->insert($seed);
            }
        }

        $tables = ['schools', 'shipments', 'deliveries', 'routes', 'pod_photos', 'users'];
        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'project_id')) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    $col = $table->foreignId('project_id')->nullable()->default(1)->constrained('projects')->nullOnDelete();
                    if ($tbl === 'users') {
                        $table->string('allowed_projects', 255)->default('ALL');
                    }
                    $table->index('project_id');
                });
            }
        }
    }

    public function down(): void
    {
        $tables = ['schools', 'shipments', 'deliveries', 'routes', 'pod_photos', 'users'];
        foreach ($tables as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'project_id')) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    $table->dropConstrainedForeignId('project_id');
                    if ($tbl === 'users' && Schema::hasColumn('users', 'allowed_projects')) {
                        $table->dropColumn('allowed_projects');
                    }
                });
            }
        }
        Schema::dropIfExists('projects');
    }
};
