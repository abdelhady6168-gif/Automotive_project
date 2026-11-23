<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The texts of a dedicated vehicle experience page (the Jesko).
 * Read it through the vehicle: $vehicle->experience
 *
 * The JSON columns are cast to PHP arrays, so $experience->scenes is a
 * normal array of ['title' => …, 'copy' => …, 'stat' => …] entries.
 */
class VehicleExperience extends Model
{
    protected $fillable = [
        'tagline',
        'hero_facts',
        'authenticity_disclosure',
        'scenes',
        'brief_title',
        'brief_title_emphasis',
        'brief_lead',
        'brief_body',
        'specifications',
        'related',
        'return_link_text',
    ];

    protected function casts(): array
    {
        return [
            'hero_facts' => 'array',
            'scenes' => 'array',
            'specifications' => 'array',
            'related' => 'array',
        ];
    }

    /**
     * Validation rules for the content, including the shape of every JSON
     * list. Used by the seeder now, and meant for the Admin Panel's form later,
     * so content is checked the same way wherever it comes from.
     *
     * The list sizes follow the page design:
     *   hero_facts      exactly 3 (three columns beside the tagline)
     *   scenes          exactly 8 (the camera sequence has eight positions)
     *   specifications  1 to 9 (numbered 01–09)
     *   related         1 to 3 existing vehicles
     */
    public static function rules(): array
    {
        return [
            'tagline' => ['required', 'string'],
            'hero_facts' => ['required', 'array', 'size:3'],
            'hero_facts.*.label' => ['required', 'string', 'max:40'],
            'hero_facts.*.value' => ['required', 'string', 'max:40'],
            'authenticity_disclosure' => ['required', 'string'],

            'scenes' => ['required', 'array', 'size:8'],
            'scenes.*.title' => ['required', 'string', 'max:40'],
            'scenes.*.copy' => ['required', 'string'],
            'scenes.*.stat' => ['required', 'string', 'max:60'],

            'brief_title' => ['required', 'string', 'max:255'],
            'brief_title_emphasis' => ['required', 'string', 'max:255'],
            'brief_lead' => ['required', 'string'],
            'brief_body' => ['required', 'string'],

            'specifications' => ['required', 'array', 'min:1', 'max:9'],
            'specifications.*.label' => ['required', 'string', 'max:40'],
            'specifications.*.value' => ['required', 'string', 'max:60'],

            'related' => ['required', 'array', 'min:1', 'max:3'],
            'related.*.slug' => ['required', 'string', 'distinct', 'exists:vehicles,slug'],
            'related.*.text' => ['required', 'string'],

            'return_link_text' => ['required', 'string', 'max:255'],
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
