<?php

namespace App\Models\Wallpaper;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class WallpaperLibrary extends Model
{
    use HasUuids;

    protected $table = 'wallpaper_libraries';
    protected $primaryKey = 'library_uuid';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'domain_uuid',
        'name',
        'description',
        'master_path',
        'master_hash',
        'master_width',
        'master_height',
        'resize_mode',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'master_width' => 'integer',
        'master_height' => 'integer',
    ];

    public function variants()
    {
        return $this->hasMany(
            WallpaperVariant::class,
            'library_uuid',
            'library_uuid'
        );
    }
}
