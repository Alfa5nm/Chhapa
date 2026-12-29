<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mockup_configurations', function (Blueprint $table) {
            $table->decimal('print_width', 9, 3)->nullable();
            $table->decimal('print_height', 9, 3)->nullable();
            $table->string('shirt_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mockup_configurations', function (Blueprint $table) {
            $table->dropColumn(['print_width', 'print_height', 'shirt_color']);
        });
    }
};
