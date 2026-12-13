<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('category', 30);
            $table->decimal('default_width', 8, 2);
            $table->decimal('default_height', 8, 2);
            $table->json('layout');
            $table->timestamps();
        });

        Schema::create('design_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->decimal('width', 8, 2);
            $table->decimal('height', 8, 2);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('design_elements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('design_asset_id')->nullable();
            $table->unsignedBigInteger('color_palette_id')->nullable();
            $table->string('kind', 20);
            $table->decimal('x', 8, 2);
            $table->decimal('y', 8, 2);
            $table->decimal('width', 8, 2)->default(40.00);
            $table->decimal('height', 8, 2)->default(20.00);
            $table->decimal('rotation', 6, 2)->default(0.00);
            $table->string('color', 7)->default('#27241F');
            $table->unsignedSmallInteger('font_size')->nullable();
            $table->text('content')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_elements');
        Schema::dropIfExists('design_projects');
        Schema::dropIfExists('design_templates');
    }
};
