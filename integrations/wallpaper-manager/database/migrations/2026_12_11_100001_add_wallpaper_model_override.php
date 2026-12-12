<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallpaper_device_assignments', function (Blueprint $table) {
            $table->string('model_override')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallpaper_device_assignments', function (Blueprint $table) {
            $table->dropColumn('model_override');
        });
    }
};
