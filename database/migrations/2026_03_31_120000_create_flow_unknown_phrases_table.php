<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flow_unknown_phrases', function (Blueprint $table) {
            $table->id();
            $table->text('raw_input');
            $table->string('cleaned_input', 512);
            $table->json('tokens');
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('created_at')->useCurrent();

            $table->unique('cleaned_input');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_unknown_phrases');
    }
};
