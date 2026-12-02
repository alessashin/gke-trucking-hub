<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('school_id', 20)->unique()->comment('Official DepEd 6-digit School ID');
            $table->string('school_name', 200);
            $table->string('region', 50);
            $table->string('division', 100);
            $table->string('municipality', 100);
            $table->string('barangay', 100);
            $table->text('complete_address');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('contact_person', 150);
            $table->string('contact_number', 30)->nullable();
            $table->timestamps();

            $table->index('region');
            $table->index('division');
            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
