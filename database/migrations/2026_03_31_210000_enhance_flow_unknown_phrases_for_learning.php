<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flow_unknown_phrases', function (Blueprint $table) {
            $table->json('fuzzy_tokens')->nullable()->after('tokens');
            $table->string('suggested_action', 64)->nullable()->after('fuzzy_tokens');
            $table->decimal('confidence', 4, 3)->nullable()->after('suggested_action');
            $table->string('alias_key', 128)->nullable()->after('confidence');
            $table->unsignedInteger('same_action_streak')->default(0)->after('alias_key');
            $table->timestamp('updated_at')->nullable()->after('same_action_streak');

            $table->index(['same_action_streak', 'confidence', 'suggested_action'], 'flow_unknown_streak_conf_action_idx');
        });
    }

    public function down(): void
    {
        Schema::table('flow_unknown_phrases', function (Blueprint $table) {
            $table->dropIndex('flow_unknown_streak_conf_action_idx');
            $table->dropColumn([
                'fuzzy_tokens',
                'suggested_action',
                'confidence',
                'alias_key',
                'same_action_streak',
                'updated_at',
            ]);
        });
    }
};
