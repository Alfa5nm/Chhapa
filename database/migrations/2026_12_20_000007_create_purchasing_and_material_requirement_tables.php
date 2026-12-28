<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('supply_type', 60)->default('General Supplies');
            $table->string('phone', 30)->default('');
            $table->string('email', 150)->default('');
            $table->string('location', 255)->default('');
            $table->string('contact', 255);
            $table->timestamps();

            $table->unique(['printing_business_id', 'name']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('draft');
            $table->dateTime('ordered_at')->nullable();
            $table->timestamps();

            $table->index(['printing_business_id', 'status']);
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('ordered_quantity', 12, 3);
            $table->decimal('received_quantity', 12, 3)->default(0);
            $table->decimal('unit_cost', 10, 2);
            $table->timestamps();

            $table->unique(['purchase_order_id', 'material_id']);
        });

        Schema::create('material_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity_per_unit', 12, 3);
            $table->timestamps();

            $table->unique(['product_variant_id', 'material_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_requirements');
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('suppliers');
    }
};
