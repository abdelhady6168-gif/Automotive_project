<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A vehicle's 3D settings: the framing of its shared studio (a preset plus
 * optional overrides) and which model is published. Read by the public pages
 * only through App\Services\Vehicle3DService.
 */
class Vehicle3DSetting extends Model
{
    protected $table = 'vehicle_3d_settings';

    /** The framing overrides: an empty value means "use the preset". */
    public const FRAMING_FIELDS = [
        'scale', 'position_x', 'position_y', 'position_z', 'rotation_x', 'rotation_y', 'rotation_z',
        'camera_distance', 'camera_height', 'target_height', 'field_of_view',
    ];

    /**
     * Public studio lighting: reflection_brightness multiplies the vehicle's
     * reflection strength (0.42 rising to 0.50 while scrolling). NULL = the
     * default, 1.00×. Separate from the framing fields on purpose.
     */
    public const REFLECTION_BRIGHTNESS_DEFAULT = 1.0;
    public const REFLECTION_BRIGHTNESS_MIN = 0.25;
    public const REFLECTION_BRIGHTNESS_MAX = 2.5;
    public const REFLECTION_INTENSITY_START = 0.42; // as in resources/js/three/vehicle-studio-scene.js
    public const REFLECTION_INTENSITY_END = 0.50;

    // published_model_id / previous_model_id are deliberately not fillable:
    // only ModelLibrary::publish()/rollBack()/unpublish() change them.
    protected $fillable = ['vehicle_id', 'preset', ...self::FRAMING_FIELDS, 'reflection_brightness'];

    protected function casts(): array
    {
        return [
            ...array_fill_keys(self::FRAMING_FIELDS, 'float'),
            'reflection_brightness' => 'float',
            'published_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function publishedModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'published_model_id');
    }

    public function previousModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'previous_model_id');
    }
}
