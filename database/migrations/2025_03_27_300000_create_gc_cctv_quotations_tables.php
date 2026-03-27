<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gc_cctv_quotations')) {
            Schema::create('gc_cctv_quotations', function (Blueprint $table) {
                $table->id();
                $table->string('estimate_no', 32)->default('PENDING');
                $table->unsignedBigInteger('job_id')->nullable();
                $table->unsignedBigInteger('customer_id');
                $table->unsignedBigInteger('division_id');
                $table->decimal('total_cost', 14, 2);
                $table->decimal('total_selling', 14, 2);
                $table->decimal('margin_amount', 14, 2);
                $table->decimal('margin_pct', 10, 2);
                $table->decimal('target_margin_pct', 10, 2);
                $table->decimal('advance', 14, 2)->default(0);
                $table->decimal('balance', 14, 2);
                $table->date('valid_until')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gc_cctv_quotation_items')) {
            Schema::create('gc_cctv_quotation_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quotation_id');
                $table->string('item_type', 32)->default('equipment');
                $table->string('description', 512);
                $table->decimal('cost', 14, 2);
                $table->decimal('qty', 14, 2);
                $table->decimal('selling_price', 14, 2);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gc_cctv_quotation_items');
        Schema::dropIfExists('gc_cctv_quotations');
    }
};
