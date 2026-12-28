<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('workflow_template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('state', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['printing_business_id', 'state']);
            $table->index(['order_item_id', 'state']);
        });

        Schema::create('job_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            $table->index(['machine_id', 'starts_at', 'ends_at']);
            $table->index(['assigned_user_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_schedules');
        Schema::dropIfExists('production_jobs');
    }
};
