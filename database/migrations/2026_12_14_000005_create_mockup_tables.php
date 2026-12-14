<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_variant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('product_type');
            $table->string('model_path')->nullable();
            $table->timestamps();
        });

        Schema::create('printable_areas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_template_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('surface_name');
            $table->decimal('width', 9, 3);
            $table->decimal('height', 9, 3);
            $table->timestamps();
        });

        Schema::create('mockup_configurations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('artwork_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('printable_area_id')->constrained()->cascadeOnDelete();
            $table->decimal('x', 12, 6);
            $table->decimal('y', 12, 6);
            $table->decimal('scale', 9, 6);
            $table->decimal('rotation', 10, 6);
            $table->timestamps();
            $table->unique(['artwork_version_id', 'printable_area_id'], 'mockup_version_area_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mockup_configurations');
        Schema::dropIfExists('printable_areas');
        Schema::dropIfExists('product_templates');
    }
};
