<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jobs')) {
            return;
        }
        if (Schema::hasColumn('jobs', 'ai_final_regen_used')) {
            return;
        }

        Schema::table('jobs', function (Blueprint $table): void {
            $table->unsignedTinyInteger('ai_final_regen_used')->default(0);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('jobs') || ! Schema::hasColumn('jobs', 'ai_final_regen_used')) {
            return;
        }

        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropColumn('ai_final_regen_used');
        });
    }
};
