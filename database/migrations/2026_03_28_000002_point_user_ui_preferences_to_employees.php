<?php

use App\Models\Employee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Web auth uses {@see Employee}; `user_id` holds the employee primary key.
     * Drop the default FK to `users` when present (type mismatch with `employees.id` is common).
     * We intentionally do not add a new FK so INT/BIGINT mismatches cannot break installs.
     */
    public function up(): void
    {
        if (! Schema::hasTable('user_ui_preferences')) {
            return;
        }

        try {
            Schema::table('user_ui_preferences', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
            });
        } catch (Throwable) {
            // Already dropped or driver without this FK
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_ui_preferences') || ! Schema::hasTable('users')) {
            return;
        }

        Schema::table('user_ui_preferences', function (Blueprint $table): void {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }
};
