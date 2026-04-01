<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lyra_signals', function (Blueprint $table): void {
            if (! Schema::hasColumn('lyra_signals', 'weight')) {
                $table->double('weight', 8, 4)->default(1.0)->after('count');
            }
            if (! Schema::hasColumn('lyra_signals', 'severity')) {
                $table->string('severity', 16)->default('low')->after('weight');
            }
            if (! Schema::hasColumn('lyra_signals', 'decay_factor')) {
                $table->double('decay_factor', 8, 4)->default(0.95)->after('severity');
            }
            if (! Schema::hasColumn('lyra_signals', 'last_updated_at')) {
                $table->timestamp('last_updated_at')->nullable()->after('decay_factor');
            }
            if (! Schema::hasColumn('lyra_signals', 'signal_confidence')) {
                $table->double('signal_confidence', 8, 4)->default(0.5)->after('last_updated_at');
            }
        });

        if (Schema::hasTable('lyra_signals') && Schema::hasColumn('lyra_signals', 'last_updated_at')) {
            DB::table('lyra_signals')
                ->whereNull('last_updated_at')
                ->update(['last_updated_at' => DB::raw('last_seen_at')]);
        }

        if (! Schema::hasTable('lyra_score_snapshots')) {
            Schema::create('lyra_score_snapshots', function (Blueprint $table): void {
                $table->id();
                $table->double('reliability_score', 8, 4);
                $table->double('failure_density', 8, 4);
                $table->double('workflow_stability', 8, 4);
                $table->double('activity_score', 8, 4);
                $table->timestamp('recorded_at')->useCurrent();
                $table->index('recorded_at', 'lyra_score_snapshots_recorded_at_index');
            });
        }

        if (! Schema::hasTable('lyra_patterns')) {
            Schema::create('lyra_patterns', function (Blueprint $table): void {
                $table->id();
                $table->string('pattern_key', 191)->unique();
                $table->unsignedInteger('occurrence_count')->default(0);
                $table->timestamp('last_seen_at')->useCurrent();
                $table->double('stability_score', 8, 4)->default(0);
                $table->index('last_seen_at', 'lyra_patterns_last_seen_index');
            });
        }

        Schema::table('lyra_events', function (Blueprint $table): void {
            $table->index(['event_type', 'source', 'created_at'], 'lyra_events_event_source_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('lyra_events', function (Blueprint $table): void {
            $table->dropIndex('lyra_events_event_source_created_index');
        });

        Schema::dropIfExists('lyra_patterns');
        Schema::dropIfExists('lyra_score_snapshots');

        Schema::table('lyra_signals', function (Blueprint $table): void {
            $table->dropColumn([
                'weight',
                'severity',
                'decay_factor',
                'last_updated_at',
                'signal_confidence',
            ]);
        });
    }
};
