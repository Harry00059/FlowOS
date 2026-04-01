<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers') || Schema::hasColumn('customers', 'area')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table): void {
            if (Schema::hasColumn('customers', 'mobile')) {
                $table->string('area')->nullable()->after('mobile');
            } else {
                $table->string('area')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('customers') || ! Schema::hasColumn('customers', 'area')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('area');
        });
    }
};
