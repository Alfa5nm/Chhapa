<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TEMPORARY STUB for Member 3's F11 (WorkflowTemplate) and F12 (Machine, PrintingCapability, MachineDowntime).
 * Reconcile or remove once Member 3 merges their Wave 1 migrations into main.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('workflow_templates')) {
            Schema::create('workflow_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->string('category', 30)->nullable();
                $table->string('method', 40);
                $table->json('stages')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['printing_business_id', 'method']);
            });
        }

        if (!Schema::hasTable('machines')) {
            Schema::create('machines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->string('code', 40)->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->unique(['printing_business_id', 'name']);
                $table->index(['printing_business_id', 'status']);
            });
        }

        if (!Schema::hasTable('printing_capabilities')) {
            Schema::create('printing_capabilities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
                $table->string('method', 40);
                $table->decimal('max_width_mm', 8, 2)->nullable();
                $table->decimal('max_height_mm', 8, 2)->nullable();
                $table->decimal('min_width_mm', 8, 2)->nullable();
                $table->decimal('min_height_mm', 8, 2)->nullable();
                $table->timestamps();

                $table->index(['machine_id', 'method']);
            });
        }

        if (!Schema::hasTable('machine_downtimes')) {
            Schema::create('machine_downtimes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
                $table->string('reason', 255);
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->timestamps();

                $table->index(['machine_id', 'starts_at', 'ends_at']);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('workflow_templates', 'stages')) {
            return;
        }
        Schema::dropIfExists('machine_downtimes');
        Schema::dropIfExists('printing_capabilities');
        Schema::dropIfExists('machines');
        Schema::dropIfExists('workflow_templates');
    }
};
