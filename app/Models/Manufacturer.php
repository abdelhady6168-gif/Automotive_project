<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manufacturer extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'sort_order',
        'has_page',
        'founded_year',
        'founder',
        'home_city',
    ];

    protected function casts(): array
    {
        return [
            'has_page' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** Milestones are always returned in their chronological display order. */
    public function milestones(): HasMany
    {
        return $this->hasMany(ManufacturerMilestone::class)->orderBy('sort_order');
    }
}
