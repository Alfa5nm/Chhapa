<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('due_date');
            $table->dateTime('submitted_at')->nullable()->after('notes');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('design_project_id')->nullable()->after('product_variant_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('artwork_version_id')->nullable()->after('design_project_id')
                ->constrained()->nullOnDelete();
            $table->decimal('unit_price_snapshot', 10, 2)->nullable()->after('quantity');
        });

        Schema::create('order_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_id')->constrained('users')->restrictOnDelete();
            $table->json('proposed_change');
            $table->json('impact_summary')->nullable();
            $table->string('decision', 20)->default('pending');
            $table->string('decision_notes', 500)->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'decision']);
            $table->index(['order_item_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_changes');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('artwork_version_id');
            $table->dropConstrainedForeignId('design_project_id');
            $table->dropColumn('unit_price_snapshot');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['notes', 'submitted_at']);
        });
    }
};
