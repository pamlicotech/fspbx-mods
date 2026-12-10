<?php

namespace App\Models\Wallpaper;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class WallpaperDisplayProfile extends Model
{
    use HasUuids;

    protected $table = 'wallpaper_display_profiles';
    protected $primaryKey = 'profile_uuid';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'vendor',
        'model',
        'width',
        'height',
        'wallpaper_supported',
        'image_format',
        'max_file_size',
        'enabled',
        'notes',
    ];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'max_file_size' => 'integer',
        'wallpaper_supported' => 'boolean',
        'enabled' => 'boolean',
    ];
}
