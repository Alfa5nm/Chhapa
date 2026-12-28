<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $createSteps = function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->boolean('required');
            $table->timestamps();
            $table->unique(['workflow_template_id', 'position']);
        };

        // Scheduling may already have installed the original equipment tables.
        if (Schema::hasTable('workflow_templates')) {
            Schema::create('workflow_steps', $createSteps);
            return;
        }

        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('printing_method');
            $table->timestamps();
            $table->unique(['product_id', 'printing_method']);
        });

        Schema::create('workflow_steps', $createSteps);

        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status');
            $table->timestamps();
            $table->unique(['printing_business_id', 'name']);
        });

        Schema::create('printing_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->string('method');
            $table->decimal('max_width', 8, 2);
            $table->decimal('max_height', 8, 2);
            $table->timestamps();
            $table->unique(['machine_id', 'method']);
        });

        Schema::create('machine_downtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason');
            $table->timestamps();
            $table->index(['machine_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('workflow_templates', 'stages')) {
            Schema::dropIfExists('workflow_steps');
            return;
        }
        Schema::dropIfExists('machine_downtimes');
        Schema::dropIfExists('printing_capabilities');
        Schema::dropIfExists('machines');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflow_templates');
    }
};
