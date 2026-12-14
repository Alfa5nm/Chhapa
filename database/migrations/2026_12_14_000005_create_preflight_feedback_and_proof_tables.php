<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artwork_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('result', 20);
            $table->json('findings')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['artwork_version_id', 'created_at']);
        });

        Schema::create('design_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 20)->default('open');
            $table->json('layout_warnings')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['order_item_id', 'artwork_version_id', 'state'], 'design_feedbacks_item_version_state_idx');
        });

        Schema::create('feedback_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_feedback_id')->constrained('design_feedbacks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->dateTime('edited_at')->nullable();
            $table->timestamps();

            $table->index(['design_feedback_id', 'created_at']);
        });

        Schema::create('proof_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artwork_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 20)->default('pending');
            $table->text('proof_notes')->nullable();
            $table->text('customer_notes')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('invalidated_at')->nullable();
            $table->timestamps();

            $table->unique(['artwork_version_id', 'order_item_id']);
            $table->index(['order_item_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proof_approvals');
        Schema::dropIfExists('feedback_comments');
        Schema::dropIfExists('design_feedbacks');
        Schema::dropIfExists('artwork_checks');
    }
};
