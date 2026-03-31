<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('flow_intents')) {
            Schema::create('flow_intents', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('message_id')->index();
                $table->unsignedBigInteger('thread_id')->index();
                $table->unsignedBigInteger('job_id')->nullable()->index();
                $table->string('intent_type', 64)->index();
                $table->json('data')->nullable();
                $table->json('parsed_payload')->nullable();
                $table->float('confidence')->default(0);
                $table->string('source', 16)->default('parser');
                $table->string('execution_status', 24)->default('pending')->index();
                $table->timestamps();

                $table->unique(['message_id', 'intent_type']);
            });
        }

        if (! Schema::hasTable('flow_intent_actions')) {
            Schema::create('flow_intent_actions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('flow_intent_id')->constrained('flow_intents')->cascadeOnDelete();
                $table->string('status', 24)->index();
                $table->text('reason')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_intent_actions');
        Schema::dropIfExists('flow_intents');
    }
};
