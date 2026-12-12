<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('phone_firmware_releases', function (Blueprint $table) {
            $table->uuid('domain_uuid')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('phone_firmware_releases', function (Blueprint $table) {
            $table->dropColumn('domain_uuid');
        });
    }
};
