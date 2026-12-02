<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->onDelete('cascade');
            $table->unsignedTinyInteger('slot_number')->comment('1=Gate, 2=Unload, 3=Staging, 4=Turnover');
            $table->string('slot_label', 100);
            $table->string('original_path', 255)->nullable();
            $table->string('watermarked_path', 255);
            $table->decimal('capture_lat', 10, 7);
            $table->decimal('capture_lng', 10, 7);
            $table->decimal('gps_accuracy_meters', 5, 2)->nullable();
            $table->dateTime('captured_at');
            $table->enum('audit_status', ['Missing', 'Pending Review', 'Approved', 'Rejected for Re-take'])->default('Pending Review');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('audited_by')->nullable()->constrained('users')->onDelete('set null');
            $table->dateTime('audited_at')->nullable();
            $table->timestamps();

            $table->unique(['delivery_id', 'slot_number']);
            $table->index('audit_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_photos');
    }
};
