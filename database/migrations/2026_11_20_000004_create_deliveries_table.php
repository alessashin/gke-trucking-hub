<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->onDelete('cascade');
            $table->foreignId('school_id')->constrained('schools')->onDelete('restrict');
            $table->unsignedInteger('stop_order')->default(1);
            $table->string('cargo_description', 255)->default('DepEd Science & Math Equipment Kits');
            $table->unsignedInteger('total_packages')->default(1);
            $table->decimal('total_weight_kg', 8, 2)->default(0.00);
            $table->enum('delivery_status', ['Pending', 'In-Transit', 'Delivered', 'Inspection Pending', 'Completed'])->default('Pending');
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_designation', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('delivery_status');
            $table->index(['shipment_id', 'stop_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
