<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * FlowChat Phase 9 — job checklist templates (division + service_type match).
     */
    public function up(): void
    {
        if (Schema::hasTable('job_checklist_templates')) {
            return;
        }

        Schema::create('job_checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('division_id')->index();
            $table->string('service_type', 255);
            $table->string('title', 255);
            $table->json('items');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_checklist_templates');
    }
};
