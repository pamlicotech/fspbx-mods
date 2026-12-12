<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('phone_firmware_releases', function (Blueprint $table) {
            $table->id();
            $table->string('vendor', 50);
            $table->string('version', 80);
            $table->json('models');
            $table->string('filename', 150);
            $table->char('sha256', 64);
            $table->string('source_url', 2048)->nullable();
            $table->timestamps();
            $table->index(['sha256', 'filename']);
        });

        Schema::create('phone_firmware_defaults', function (Blueprint $table) {
            $table->string('vendor', 50);
            $table->string('model', 50);
            $table->foreignId('release_id')->constrained('phone_firmware_releases');
            $table->primary(['vendor', 'model']);
        });

        Schema::create('phone_firmware_overrides', function (Blueprint $table) {
            $table->uuid('device_uuid')->primary();
            $table->uuid('domain_uuid');
            $table->string('model', 50);
            $table->foreignId('release_id')->constrained('phone_firmware_releases');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_firmware_overrides');
        Schema::dropIfExists('phone_firmware_defaults');
        Schema::dropIfExists('phone_firmware_releases');
    }
};
