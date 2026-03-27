<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('login_remember_tokens');
    }

    public function down(): void
    {
        // Intentionally empty: legacy table removed in favor of employees.remember_token.
    }
};
