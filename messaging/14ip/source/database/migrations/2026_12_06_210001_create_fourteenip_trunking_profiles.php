<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fourteenip_trunking_profiles', function (Blueprint $table) {
            $table->uuid('profile_uuid')->primary();
            $table->uuid('domain_uuid')->index();
            $table->string('name', 150);
            $table->text('api_token');
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['domain_uuid', 'name'], 'fourteenip_domain_name_unique');

            $table->unique(
                ['profile_uuid', 'domain_uuid'],
                'fourteenip_profile_domain_unique'
            );
        });

        Schema::table('v_sms_destinations', function (Blueprint $table) {
            $table->uuid('fourteenip_profile_uuid')->nullable()->index();

            $table->foreign(
                ['fourteenip_profile_uuid', 'domain_uuid'],
                'sms_fourteenip_profile_domain_fk'
            )->references(
                ['profile_uuid', 'domain_uuid']
            )->on('fourteenip_trunking_profiles')
             ->restrictOnDelete();
        });

        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE v_sms_destinations
             ADD CONSTRAINT sms_fourteenip_domain_required
             CHECK (
                fourteenip_profile_uuid IS NULL
                OR domain_uuid IS NOT NULL
             )'
        );
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE v_sms_destinations
             DROP CONSTRAINT sms_fourteenip_domain_required'
        );

        Schema::table('v_sms_destinations', function (Blueprint $table) {
            $table->dropForeign('sms_fourteenip_profile_domain_fk');
            $table->dropColumn('fourteenip_profile_uuid');
        });

        Schema::dropIfExists('fourteenip_trunking_profiles');
    }
};
