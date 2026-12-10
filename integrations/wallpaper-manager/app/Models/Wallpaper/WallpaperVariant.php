<?php

namespace App\Models\Wallpaper;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class WallpaperVariant extends Model
{
    use HasUuids;

    protected $table = 'wallpaper_variants';
    protected $primaryKey = 'variant_uuid';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'library_uuid',
        'width',
        'height',
        'generated_path',
        'generated_source_hash',
        'custom_path',
        'custom_enabled',
    ];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'custom_enabled' => 'boolean',
    ];

    public function library()
    {
        return $this->belongsTo(
            WallpaperLibrary::class,
            'library_uuid',
            'library_uuid'
        );
    }

    public function activePath(): ?string
    {
        if ($this->custom_enabled &&
            !empty($this->custom_path)) {
            return $this->custom_path;
        }

        return $this->generated_path;
    }

    public function imageSource(): string
    {
        if ($this->custom_enabled &&
            !empty($this->custom_path)) {
            return 'custom';
        }

        if (!empty($this->generated_path)) {
            return 'generated';
        }

        return 'missing';
    }
}
