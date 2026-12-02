<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->unique()->constrained('deliveries')->onDelete('cascade');
            $table->string('signer_name', 150);
            $table->string('signer_title', 100)->default('School Property Custodian');
            $table->string('signature_path', 255);
            $table->dateTime('signed_at');
            $table->decimal('signature_lat', 10, 7);
            $table->decimal('signature_lng', 10, 7);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures');
    }
};
