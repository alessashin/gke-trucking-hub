<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 50)->unique();
            $table->string('batch_number', 50);
            $table->foreignId('driver_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('dispatcher_id')->constrained('users')->onDelete('restrict');
            $table->string('vehicle_plate', 30);
            $table->string('vehicle_type', 50)->default('Closed Wing Van');
            $table->string('origin_hub', 150)->default('Cebu Central Logistics Terminal');
            $table->enum('status', ['Pending', 'Loading', 'In-Transit', 'Delayed', 'Completed'])->default('Pending');
            $table->date('dispatch_date');
            $table->date('estimated_completion');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('dispatch_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
