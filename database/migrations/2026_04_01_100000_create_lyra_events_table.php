<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lyra_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('flow_trace_id')->nullable()->index();
            $table->string('event_type');
            $table->string('intent')->default('');
            $table->string('entity')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('inputs');
            $table->json('outputs');
            $table->string('execution_status');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['event_type', 'created_at']);
            $table->index(['actor_type', 'actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lyra_events');
    }
};
