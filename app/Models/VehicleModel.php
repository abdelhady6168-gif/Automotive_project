<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One 3D model FILE of a vehicle: a registered or uploaded original, or an
 * optimised copy of one. Which model is live is stored in
 * Vehicle3DSetting::published_model_id.
 *
 * Status (only ever set by App\Services\Models\ModelLibrary):
 *   awaiting_approval  valid; can be previewed, then approved or rejected
 *   approved           can be published
 *   rejected           kept for reference; cannot be published
 *   invalid            failed validation; cannot be approved or published
 */
class VehicleModel extends Model
{
    public const KIND_ORIGINAL = 'original';
    public const KIND_OPTIMIZED = 'optimized';

    public const SOURCE_REGISTERED = 'registered';
    public const SOURCE_UPLOADED = 'uploaded';
    public const SOURCE_OPTIMIZATION = 'optimization';

    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_INVALID = 'invalid';

    protected $fillable = [
        'kind', 'source', 'path', 'original_filename', 'size_bytes', 'sha256', 'status',
        'validated_at', 'gltf_version', 'validator_version', 'validator_errors', 'validator_warnings',
        'scene_count', 'node_count', 'mesh_count', 'material_count', 'texture_count', 'max_texture_size',
        'triangle_count', 'vertex_count', 'extensions_used', 'extensions_required',
        'validation_messages', 'validation_error',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'validation_messages' => 'array',
            'validated_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** The original an optimised copy was made from. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** The optimised copies made from this original, newest first. */
    public function optimizedVersions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->latest('id');
    }

    /** The optimisation runs that started from this model, newest first. */
    public function optimizations(): HasMany
    {
        return $this->hasMany(ModelOptimization::class, 'source_model_id')->latest('id');
    }

    public function isOriginal(): bool
    {
        return $this->kind === self::KIND_ORIGINAL;
    }

    public function isValid(): bool
    {
        return $this->status !== self::STATUS_INVALID && $this->validated_at !== null;
    }

    /** Full public URL of the file (for the preview and the public pages). */
    public function url(): string
    {
        return asset($this->path);
    }

    /**
     * "35.1 MB" (1 MB = 1,048,576 bytes, as everywhere in the Admin Panel);
     * files under 0.1 MB in KB ("43 KB"), so small files never read "0.0 MB".
     */
    public static function formatBytes(?int $bytes): string
    {
        return match (true) {
            $bytes === null => '—',
            $bytes < 104858 => number_format(max(1, round($bytes / 1024))).' KB',
            default => number_format($bytes / 1048576, 1).' MB',
        };
    }

    /** The status in words, for the Admin Panel. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_AWAITING_APPROVAL => 'Awaiting approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_INVALID => 'Failed validation',
            default => ucfirst((string) $this->status),
        };
    }

    /** Where the file came from, in words. */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_REGISTERED => 'Registered project file',
            self::SOURCE_UPLOADED => 'Uploaded',
            self::SOURCE_OPTIMIZATION => 'Optimised copy',
            default => ucfirst((string) $this->source),
        };
    }

    /** @return list<string> */
    public function requiredExtensions(): array
    {
        return array_values(array_filter(explode(',', $this->extensions_required)));
    }
}
