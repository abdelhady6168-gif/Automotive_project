<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'headline',
        'intro',
        'chapter_title',
        'title_style',
        'hero_image_path',
        'hero_image_alt',
        'sort_order',
    ];

    /**
     * Route model binding looks categories up by slug, so
     * /categories/pickup-trucks finds the right row automatically.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** The luxury collection uses serif headings; the others use condensed display type. */
    public function usesSerifTitles(): bool
    {
        return $this->title_style === 'serif';
    }
}
