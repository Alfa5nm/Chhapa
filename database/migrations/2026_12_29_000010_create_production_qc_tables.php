<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_jobs', function (Blueprint $table) {
            $table->dateTime('material_consumed_at')->nullable()->after('notes');
            $table->foreignId('material_consumed_by_id')->nullable()
                ->after('material_consumed_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::create('job_progresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('state', 20);
            $table->unsignedInteger('completed_quantity')->default(0);
            $table->string('notes', 500)->nullable();
            $table->dateTime('recorded_at');
            $table->timestamps();

            $table->index(['production_job_id', 'workflow_step_id']);
            $table->index(['production_job_id', 'state']);
        });

        Schema::create('quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('accepted_qty');
            $table->unsignedInteger('rejected_qty')->default(0);
            $table->text('notes')->nullable();
            $table->string('resolution_state', 24)->default('passed');
            $table->foreignId('waived_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('waived_at')->nullable();
            $table->string('waiver_notes', 500)->nullable();
            $table->dateTime('inspected_at');
            $table->timestamps();

            $table->index(['production_job_id', 'resolution_state']);
        });

        Schema::create('reprint_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quality_check_id')->constrained()->cascadeOnDelete();
            $table->foreignId('original_job_id')->constrained('production_jobs')->restrictOnDelete();
            $table->foreignId('production_job_id')->constrained('production_jobs')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->timestamps();

            $table->unique('production_job_id');
            $table->index(['original_job_id', 'quality_check_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reprint_jobs');
        Schema::dropIfExists('quality_checks');
        Schema::dropIfExists('job_progresses');

        Schema::table('production_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_consumed_by_id');
            $table->dropColumn('material_consumed_at');
        });
    }
};
