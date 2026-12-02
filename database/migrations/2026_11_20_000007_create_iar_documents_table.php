<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iar_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->unique()->constrained('deliveries')->onDelete('cascade');
            $table->string('iar_number', 100)->unique();
            $table->string('physical_barcode', 100)->unique();
            $table->enum('status', ['Signed at School', 'In-Transit', 'Received at Warehouse', 'Submitted to DepEd'])->default('Signed at School');
            $table->string('current_holder_name', 150);
            $table->string('current_location', 200);
            $table->dateTime('school_signed_date')->nullable();
            $table->dateTime('warehouse_received_date')->nullable();
            $table->dateTime('deped_submitted_date')->nullable();
            $table->string('scanned_copy_path', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('physical_barcode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iar_documents');
    }
};
