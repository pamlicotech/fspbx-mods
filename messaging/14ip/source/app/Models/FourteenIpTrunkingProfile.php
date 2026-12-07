<?php

namespace App\Models;

use App\Models\Traits\TraitUuid;
use Illuminate\Database\Eloquent\Model;

class FourteenIpTrunkingProfile extends Model
{
    use TraitUuid;

    protected $table = 'fourteenip_trunking_profiles';

    protected $primaryKey = 'profile_uuid';

    protected $fillable = [
        'domain_uuid',
        'name',
        'enabled',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected $casts = [
        'api_token' => 'encrypted',
        'enabled' => 'boolean',
    ];

    public function destinations()
    {
        return $this->hasMany(
            SmsDestinations::class,
            'fourteenip_profile_uuid',
            'profile_uuid'
        );
    }
}
