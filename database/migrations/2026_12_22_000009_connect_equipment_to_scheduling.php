<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('workflow_templates', 'stages')) {
            Schema::table('workflow_templates', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
            Schema::table('machines', fn (Blueprint $table) => $table->string('code', 40)->nullable());
            Schema::table('printing_capabilities', function (Blueprint $table) {
                $table->decimal('min_width_mm', 8, 2)->nullable();
                $table->decimal('min_height_mm', 8, 2)->nullable();
            });
            return;
        }

        Schema::table('printing_capabilities', function (Blueprint $table) {
            $table->renameColumn('max_width_mm', 'max_width');
            $table->renameColumn('max_height_mm', 'max_height');
        });
        Schema::table('workflow_templates', function (Blueprint $table) {
            $table->renameColumn('method', 'printing_method');
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['product_id', 'printing_method']);
        });

        foreach (DB::table('workflow_templates')->orderBy('id')->get() as $template) {
            $products = DB::table('products')
                ->join('product_variants', 'products.id', '=', 'product_variants.product_id')
                ->where('products.printing_business_id', $template->printing_business_id)
                ->where('product_variants.method', $template->printing_method)
                ->when($template->category, fn ($query, $category) => $query->where('products.category', $category))
                ->distinct()->pluck('products.id');

            // Leave ambiguous templates for staff to assign in the workflow editor.
            if ($products->count() === 1 && ! DB::table('workflow_templates')
                ->where('product_id', $products->first())->where('printing_method', $template->printing_method)->exists()) {
                DB::table('workflow_templates')->where('id', $template->id)->update(['product_id' => $products->first()]);
            }
            foreach (array_values(json_decode($template->stages ?? '[]', true) ?? []) as $index => $stage) {
                DB::table('workflow_steps')->insert([
                    'workflow_template_id' => $template->id, 'position' => $index + 1,
                    'name' => is_string($stage) ? $stage : ($stage['name'] ?? 'Step '.($index + 1)),
                    'required' => $stage['required'] ?? true,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('workflow_templates', 'stages')) {
            Schema::table('workflow_templates', function (Blueprint $table) {
                $table->dropUnique(['product_id', 'printing_method']);
                $table->dropConstrainedForeignId('product_id');
                $table->renameColumn('printing_method', 'method');
            });
            Schema::table('printing_capabilities', function (Blueprint $table) {
                $table->renameColumn('max_width', 'max_width_mm');
                $table->renameColumn('max_height', 'max_height_mm');
            });
            return;
        }
        Schema::table('workflow_templates', fn (Blueprint $table) => $table->dropColumn('is_active'));
        Schema::table('machines', fn (Blueprint $table) => $table->dropColumn('code'));
        Schema::table('printing_capabilities', fn (Blueprint $table) => $table->dropColumn(['min_width_mm', 'min_height_mm']));
    }
};
