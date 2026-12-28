<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('unit', 30);
            $table->timestamps();
            $table->unique(['printing_business_id', 'name']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('production_job_id')->nullable();
            $table->string('type', 20);
            $table->decimal('quantity', 12, 3);
            $table->string('reason', 500);
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['material_id', 'occurred_at']);
            $table->index('production_job_id');
        });

        Schema::create('material_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('production_job_id')->nullable();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->index(['material_id', 'status']);
            $table->index(['production_job_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_reservations');
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('materials');
    }
};
