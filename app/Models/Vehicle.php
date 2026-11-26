<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehicle extends Model
{
    protected $fillable = [
        'slug',
        'model',
        'descriptor',
        'power',
        'power_hp',
        'acceleration',
        'top_speed',
        'generation',
        'headline',
        'tone',
        'powertrain',
        'torque',
        'transmission',
        'drivetrain',
        'design_text',
        'engineering_text',
        'interior_title',
        'interior_text',
        'sort_order',
        'has_3d_experience',
    ];

    protected function casts(): array
    {
        return [
            'power_hp' => 'integer',
            'has_3d_experience' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Every photograph of this vehicle, in display order. */
    public function images(): HasMany
    {
        return $this->hasMany(VehicleImage::class)->orderBy('sort_order');
    }

    public function exteriorImages(): HasMany
    {
        return $this->images()->where('type', VehicleImage::TYPE_EXTERIOR);
    }

    public function interiorImages(): HasMany
    {
        return $this->images()->where('type', VehicleImage::TYPE_INTERIOR);
    }

    /** The dedicated experience page's texts (only the Jesko has one). */
    public function experience(): HasOne
    {
        return $this->hasOne(VehicleExperience::class);
    }

    /** 3D settings: studio framing and the published model (Stage 7D). */
    public function threeDSettings(): HasOne
    {
        return $this->hasOne(Vehicle3DSetting::class);
    }

    /** Every 3D model file of this vehicle (originals and optimised copies), newest first. */
    public function models(): HasMany
    {
        return $this->hasMany(VehicleModel::class)->latest('id');
    }

    /** "Aston Martin DB12" — the name the search matches against. */
    public function fullName(): string
    {
        return $this->manufacturer->name.' '.$this->model;
    }
}
