<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->default('customer')->after('managed_business_id');
            $table->index(['managed_business_id', 'role']);
        });

        DB::table('users')
            ->whereNotNull('managed_business_id')
            ->update(['role' => 'business_admin']);

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('printing_business_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('submitted');
            $table->dateTime('due_date')->nullable();
            $table->timestamps();
            $table->index(['printing_business_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->text('specifications')->nullable();
            $table->dateTime('due_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['managed_business_id', 'role']);
            $table->dropColumn('role');
        });
    }
};
