<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The texts and photographs of one manufacturer's page.
 * Read it through the manufacturer: $manufacturer->page
 */
class ManufacturerPage extends Model
{
    protected $fillable = [
        'hero_image_path',
        'hero_image_alt',
        'tagline',
        'origin_title',
        'origin_title_emphasis',
        'origin_lead',
        'origin_body',
        'timeline_eyebrow',
        'timeline_title',
        'timeline_title_emphasis',
        'design_title',
        'design_text',
        'engineering_title',
        'engineering_text',
        'gallery_image_path',
        'gallery_image_alt',
        'detail_image_path',
        'detail_image_alt',
        'collection_title',
        'collection_title_emphasis',
        'return_category_id',
        'return_link_text',
    ];

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    /**
     * The collection the "Return to …" link leads to (Porsche: Luxury Cars).
     * The column is return_category_id rather than category_id, so Laravel
     * is told the foreign key name explicitly.
     */
    public function returnCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'return_category_id');
    }
}
