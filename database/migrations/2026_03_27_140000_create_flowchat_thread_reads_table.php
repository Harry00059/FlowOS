<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('flowchat_thread_reads')) {
            return;
        }

        Schema::create('flowchat_thread_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('thread_id');
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'thread_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flowchat_thread_reads');
    }
};
