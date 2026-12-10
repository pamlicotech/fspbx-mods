<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallpaper_libraries', function (Blueprint $table) {
            $table->uuid('library_uuid')->primary();

            $table->uuid('domain_uuid')
                ->nullable()
                ->index();

            $table->string('name', 150);
            $table->text('description')->nullable();

            $table->string('master_path', 512)
                ->nullable();

            $table->string('master_hash', 64)
                ->nullable();

            $table->unsignedInteger('master_width')
                ->nullable();

            $table->unsignedInteger('master_height')
                ->nullable();

            $table->string('resize_mode', 20)
                ->default('fit');

            $table->boolean('enabled')
                ->default(false);

            $table->timestamps();
        });

        Schema::create('wallpaper_variants', function (Blueprint $table) {
            $table->uuid('variant_uuid')->primary();

            $table->uuid('library_uuid');

            $table->unsignedInteger('width');
            $table->unsignedInteger('height');

            $table->string('generated_path', 512)
                ->nullable();

            $table->string('generated_source_hash', 64)
                ->nullable();

            $table->string('custom_path', 512)
                ->nullable();

            $table->boolean('custom_enabled')
                ->default(false);

            $table->timestamps();

            $table->unique([
                'library_uuid',
                'width',
                'height'
            ]);

            $table->foreign('library_uuid')
                ->references('library_uuid')
                ->on('wallpaper_libraries')
                ->cascadeOnDelete();
        });

        Schema::create('wallpaper_display_profiles', function (Blueprint $table) {
            $table->uuid('profile_uuid')->primary();

            $table->string('vendor', 80);
            $table->string('model', 100);

            $table->unsignedInteger('width')
                ->nullable();

            $table->unsignedInteger('height')
                ->nullable();

            $table->boolean('wallpaper_supported')
                ->default(true);

            $table->string('image_format', 20)
                ->default('png');

            $table->unsignedInteger('max_file_size')
                ->nullable();

            $table->boolean('enabled')
                ->default(true);

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(['vendor', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallpaper_variants');
        Schema::dropIfExists('wallpaper_display_profiles');
        Schema::dropIfExists('wallpaper_libraries');
    }
};
