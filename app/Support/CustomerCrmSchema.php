<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent CRM tables/columns for customer profile (attachments, contact log, internal_notes).
 * Replaces legacy mysqli `sst_ensure_customer_crm_schema`; safe to call multiple times per request.
 */
final class CustomerCrmSchema
{
    public static function ensure(): void
    {
        if (Schema::hasTable('customers') && ! Schema::hasColumn('customers', 'internal_notes')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->text('internal_notes')->nullable();
            });
        }

        if (! Schema::hasTable('customer_attachments')) {
            Schema::create('customer_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id');
                $table->string('filename', 255);
                $table->string('stored_path', 512);
                $table->string('mime', 128)->nullable();
                $table->unsignedInteger('size_bytes')->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();

                $table->index('customer_id');
                $table->index('uploaded_by');
            });
        }

        if (! Schema::hasTable('customer_contact_log')) {
            Schema::create('customer_contact_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id');
                $table->unsignedBigInteger('employee_id');
                $table->string('channel', 32)->default('other');
                $table->text('note')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['customer_id', 'created_at']);
                $table->index('employee_id');
            });
        }
    }
}
