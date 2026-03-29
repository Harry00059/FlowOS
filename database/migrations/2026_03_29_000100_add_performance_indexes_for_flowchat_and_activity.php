<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_log')) {
            Schema::table('activity_log', function (Blueprint $table): void {
                if (Schema::hasColumn('activity_log', 'employee_id')) {
                    $table->index('employee_id', 'activity_log_employee_id_idx');
                }
                if (Schema::hasColumn('activity_log', 'created_at')) {
                    $table->index('created_at', 'activity_log_created_at_idx');
                }
            });
        }

        if (Schema::hasTable('flowchat_messages') && Schema::hasColumn('flowchat_messages', 'thread_id')) {
            Schema::table('flowchat_messages', function (Blueprint $table): void {
                $table->index('thread_id', 'flowchat_messages_thread_id_idx');
                if (Schema::hasColumn('flowchat_messages', 'id')) {
                    $table->index(['thread_id', 'id'], 'flowchat_messages_thread_id_id_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_log')) {
            Schema::table('activity_log', function (Blueprint $table): void {
                $table->dropIndex('activity_log_employee_id_idx');
                $table->dropIndex('activity_log_created_at_idx');
            });
        }

        if (Schema::hasTable('flowchat_messages')) {
            Schema::table('flowchat_messages', function (Blueprint $table): void {
                $table->dropIndex('flowchat_messages_thread_id_idx');
                $table->dropIndex('flowchat_messages_thread_id_id_idx');
            });
        }
    }
};
