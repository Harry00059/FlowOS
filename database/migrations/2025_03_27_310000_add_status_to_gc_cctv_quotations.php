<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gc_cctv_quotations')) {
            return;
        }

        if (! Schema::hasColumn('gc_cctv_quotations', 'status')) {
            Schema::table('gc_cctv_quotations', function (Blueprint $table) {
                $table->string('status', 32)->default('pending');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('gc_cctv_quotations') && Schema::hasColumn('gc_cctv_quotations', 'status')) {
            Schema::table('gc_cctv_quotations', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
