<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'wallpaper_device_assignments',
            function (Blueprint $table) {
                $table->uuid('device_uuid')->primary();
                $table->uuid('domain_uuid')->index();
                $table->uuid('library_uuid')->nullable()->index();

                $table->string('mode', 20)
                    ->default('inherit');

                $table->timestamps();

                $table->foreign('library_uuid')
                    ->references('library_uuid')
                    ->on('wallpaper_libraries')
                    ->restrictOnDelete();
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'wallpaper_device_assignments'
        );
    }
};
