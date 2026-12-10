<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'wallpaper_defaults',
            function (Blueprint $table) {
                $table->string('scope_key', 64)->primary();

                $table->uuid('domain_uuid')
                    ->nullable()
                    ->unique();

                $table->uuid('library_uuid')
                    ->nullable()
                    ->index();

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
        Schema::dropIfExists('wallpaper_defaults');
    }
};
