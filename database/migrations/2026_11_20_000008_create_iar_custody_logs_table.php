<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('iar_custody_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('iar_document_id')->constrained('iar_documents')->onDelete('cascade');
            $table->foreignId('transferred_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->enum('stage', ['School Handover', 'Transit Custody', 'Warehouse Check-in', 'DepEd Transmittal']);
            $table->string('from_location', 150);
            $table->string('to_location', 150);
            $table->enum('condition', ['Pristine', 'Minor Crease', 'Damaged', 'Complete Wet-Ink'])->default('Complete Wet-Ink');
            $table->dateTime('handoff_time');
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('stage');
            $table->index('handoff_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('iar_custody_logs');
    }
};
