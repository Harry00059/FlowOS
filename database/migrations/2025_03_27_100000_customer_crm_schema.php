<?php

use App\Support\CustomerCrmSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        CustomerCrmSchema::ensure();
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contact_log');
        Schema::dropIfExists('customer_attachments');

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'internal_notes')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('internal_notes');
            });
        }
    }
};
