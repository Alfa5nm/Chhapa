<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('printing_business_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('method', 16);
            $table->string('state', 16)->default('confirmed');
            $table->dateTime('handover_at');
            $table->timestamps();
        });

        Schema::create('fulfillment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fulfillment_id')->constrained();
            $table->foreignId('order_item_id')->constrained();
            $table->unsignedInteger('quantity');
            $table->string('proof_path')->nullable();
            $table->timestamps();
            $table->unique(['fulfillment_id', 'order_item_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->foreignId('printing_business_id')->constrained();
            $table->foreignId('issued_by')->constrained('users');
            $table->string('invoice_number')->unique();
            $table->dateTime('issued_at');
            $table->string('status', 16)->default('issued');
            $table->timestamps();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('order_item_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('adjustment', 16, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('fulfillment_lines');
        Schema::dropIfExists('fulfillments');
    }
};
