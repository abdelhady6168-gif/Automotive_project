<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleImage extends Model
{
    public const TYPE_EXTERIOR = 'exterior';

    public const TYPE_INTERIOR = 'interior';

    protected $fillable = [
        'type',
        'path',
        'alt',
        'creator',
        'source_name',
        'source_url',
        'license',
        'sort_order',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Full public URL of the locally stored file, for use in <img src>. */
    public function url(): string
    {
        return asset($this->path);
    }
}
