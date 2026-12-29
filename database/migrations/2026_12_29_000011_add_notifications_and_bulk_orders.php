<?php

use App\Models\ProductTemplate;
use App\Models\ProductVariant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('orders', 'is_bulk')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->boolean('is_bulk')->default(false)->after('notes');
            });
        }

        ProductVariant::with(['product', 'productTemplate.printableArea'])
            ->get()
            ->each(fn (ProductVariant $variant) => ProductTemplate::ensureDefaultForVariant($variant));
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'is_bulk')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('is_bulk');
            });
        }

        Schema::dropIfExists('notifications');
    }
};
