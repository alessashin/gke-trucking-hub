<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'last_seen_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('last_seen_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('chat_channels')) {
            Schema::create('chat_channels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->default(1)->constrained('projects')->cascadeOnDelete();
                $table->string('type', 32)->comment('all_coordinators, region_gc, direct');
                $table->string('region', 80)->default('');
                $table->string('name', 160);
                $table->string('dm_key', 64)->default('')->index();
                $table->timestamps();

                $table->index(['project_id', 'type']);
            });
        }

        if (!Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('message');
                $table->text('attachment_url')->nullable();
                $table->boolean('is_read')->default(false);
                $table->timestamps();

                $table->index(['channel_id', 'id']);
                $table->index(['recipient_id', 'is_read']);
            });
        }

        if (!Schema::hasTable('chat_channel_reads')) {
            Schema::create('chat_channel_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('last_read_message_id')->default(0);
                $table->timestamps();

                $table->unique(['channel_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_channel_reads');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_channels');
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'last_seen_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('last_seen_at');
            });
        }
    }
};
