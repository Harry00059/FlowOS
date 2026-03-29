<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flowlogos_ingest_cursors', function (Blueprint $table): void {
            $table->id();
            $table->string('cursor_key', 100)->unique();
            $table->unsignedBigInteger('last_message_id')->default(0);
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flowlogos_ingest_cursors');
    }
};
