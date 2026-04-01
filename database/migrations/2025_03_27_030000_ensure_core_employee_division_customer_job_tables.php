<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Greenfield / SQLite testing: legacy business tables are absent from historical migrations.
 * Production installs that already have these tables are untouched (hasTable guards).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('username')->unique();
                $table->string('password')->nullable();
                $table->string('role', 32)->default('employee');
                $table->string('status', 32)->default('active');
                $table->unsignedBigInteger('division_id')->nullable()->index();
                $table->rememberToken();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('divisions')) {
            Schema::create('divisions', function (Blueprint $table): void {
                $table->id();
                $table->string('short_code', 16)->default('GC');
                $table->string('name')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('mobile', 32)->index();
                $table->string('status', 32)->default('active');
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->unsignedBigInteger('division_id')->nullable()->index();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('job_number', 64)->index();
                $table->unsignedBigInteger('division_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('assigned_to')->nullable()->index();
                $table->string('service_type', 191);
                $table->text('description')->nullable();
                $table->string('status', 64)->default('Pending');
                $table->string('priority', 32)->default('normal');
                $table->string('payment_mode', 32)->default('pending');
                $table->decimal('purchase_cost', 12, 2)->default(0);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->decimal('advance_paid', 12, 2)->default(0);
                $table->decimal('margin', 12, 2)->default(0);
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive: legacy/business tables must not be dropped implicitly on rollback.
    }
};
