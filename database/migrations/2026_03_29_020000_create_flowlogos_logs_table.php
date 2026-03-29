<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flowlogos_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('thread_id')->index();
            $table->unsignedBigInteger('message_id')->index();
            $table->unsignedBigInteger('sender_id')->index();
            $table->string('sender_role', 50)->nullable();
            $table->string('mode', 32)->default('log_only')->index();
            $table->string('actionability', 32)->index();
            $table->string('intent', 120)->nullable()->index();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->string('decision', 32)->index();
            $table->json('unknown_words')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['thread_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flowlogos_logs');
    }
};
