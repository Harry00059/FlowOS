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
        Schema::table('lyra_events', function (Blueprint $table): void {
            if (! Schema::hasColumn('lyra_events', 'sequence_no')) {
                $table->unsignedInteger('sequence_no')->nullable()->after('event_type');
            }
            if (! Schema::hasColumn('lyra_events', 'parent_event_id')) {
                $table->uuid('parent_event_id')->nullable()->after('sequence_no');
            }
            if (! Schema::hasColumn('lyra_events', 'source')) {
                $table->string('source', 32)->default('system')->after('parent_event_id');
            }
            if (! Schema::hasColumn('lyra_events', 'confidence')) {
                $table->string('confidence', 16)->default('medium')->after('source');
            }
            if (! Schema::hasColumn('lyra_events', 'outputs_small')) {
                $table->json('outputs_small')->nullable()->after('confidence');
            }
            if (! Schema::hasColumn('lyra_events', 'outputs_full')) {
                $table->json('outputs_full')->nullable()->after('outputs_small');
            }
        });

        if (Schema::hasColumn('lyra_events', 'outputs') && Schema::hasColumn('lyra_events', 'outputs_full')) {
            DB::table('lyra_events')
                ->whereNull('outputs_full')
                ->whereNotNull('outputs')
                ->orderBy('created_at')
                ->chunk(200, function ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('lyra_events')->where('id', $row->id)->update([
                            'outputs_full' => $row->outputs,
                        ]);
                    }
                });
        }

        Schema::table('lyra_events', function (Blueprint $table): void {
            if (Schema::hasColumn('lyra_events', 'parent_event_id')) {
                $table->index('parent_event_id', 'lyra_events_parent_event_id_index');
            }
            if (Schema::hasColumn('lyra_events', 'source')) {
                $table->index(['source', 'created_at'], 'lyra_events_source_created_index');
            }
        });

        if (! Schema::hasTable('lyra_signals')) {
            Schema::create('lyra_signals', function (Blueprint $table): void {
                $table->id();
                $table->string('signal_key', 191)->unique();
                $table->unsignedInteger('count')->default(0);
                $table->timestamp('last_seen_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lyra_signals');

        Schema::table('lyra_events', function (Blueprint $table): void {
            $table->dropIndex('lyra_events_parent_event_id_index');
            $table->dropIndex('lyra_events_source_created_index');
            $table->dropColumn([
                'sequence_no',
                'parent_event_id',
                'source',
                'confidence',
                'outputs_small',
                'outputs_full',
            ]);
        });
    }
};
