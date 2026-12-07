<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('v_sms_destinations', function (Blueprint $table) {
            $table->text('webhook_token')->nullable();
            $table->timestamp('webhook_token_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('v_sms_destinations', function (Blueprint $table) {
            $table->dropColumn([
                'webhook_token',
                'webhook_token_updated_at'
            ]);
        });
    }
};
