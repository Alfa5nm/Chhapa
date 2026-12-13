<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('file_path', 500);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['design_project_id', 'created_at']);
        });

        Schema::create('artwork_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('design_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('snapshot_path', 500);
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['design_project_id', 'version']);
            $table->unique(['order_item_id', 'version']);
            $table->index(['order_item_id', 'created_at']);
            $table->index(['design_project_id', 'created_at']);
        });

        Schema::create('color_palettes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_asset_id')->nullable()->constrained('design_assets')->nullOnDelete();
            $table->string('name', 100);
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
            $table->index(['design_project_id', 'updated_at']);
        });

        Schema::create('palette_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('color_palette_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('hex_value', 7);
            $table->timestamps();

            $table->unique(['color_palette_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('palette_colors');
        Schema::dropIfExists('color_palettes');
        Schema::dropIfExists('artwork_versions');
        Schema::dropIfExists('design_assets');
    }
};
