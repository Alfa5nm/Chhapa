<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 24);
            $table->string('reference', 120);
            $table->string('status', 16)->default('posted');
            $table->text('notes')->nullable();
            $table->dateTime('paid_at');
            $table->timestamps();

            $table->unique(['printing_business_id', 'reference']);
            $table->index(['invoice_id', 'status']);
            $table->index(['printing_business_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
