<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_elements', function (Blueprint $table) {
            $table->decimal('stroke_width', 6, 2)->nullable()->after('font_size');
            $table->mediumText('path_data')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('design_elements', function (Blueprint $table) {
            $table->dropColumn(['stroke_width', 'path_data']);
        });
    }
};
