<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 191)->unique();
            $table->string('password');
            $table->enum('role', ['Admin', 'Dispatcher', 'Warehouse Supervisor', 'Driver'])->default('Driver');
            $table->string('phone', 30)->nullable();
            $table->string('license_no', 50)->nullable();
            $table->enum('status', ['Active', 'Inactive', 'On-Trip'])->default('Active');
            $table->rememberToken();
            $table->timestamps();

            $table->index('role');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
