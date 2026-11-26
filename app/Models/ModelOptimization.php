<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One optimisation run (the optimisation history). Created as "queued" by
 * App\Services\Models\ModelLibrary::queueOptimization(), then updated by the
 * App\Jobs\OptimizeVehicleModel queue job: running -> succeeded | failed.
 */
class ModelOptimization extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled'; // stopped by an administrator before it started

    protected $fillable = [
        'source_model_id', 'result_model_id', 'user_id', 'trigger', 'profile', 'texture_size',
        'geometry_percent', 'compression', 'status', 'started_at', 'finished_at', 'duration_ms',
        'size_before', 'size_after', 'triangles_before', 'triangles_after', 'textures_resized', 'steps', 'error',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function sourceModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'source_model_id');
    }

    public function resultModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'result_model_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true);
    }

    /** queued / running / succeeded / failed, in words. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Queued',
            self::STATUS_RUNNING => 'Running',
            self::STATUS_SUCCEEDED => 'Completed',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }

    /** "Balanced", "High Quality" or "Custom". */
    public function profileLabel(): string
    {
        return config("vehicle_3d.profiles.{$this->profile}.label") ?? ucfirst(str_replace('_', ' ', (string) $this->profile));
    }

    /** "2K textures · 75 % geometry · Meshopt" */
    public function settingsSummary(): string
    {
        $compression = ['none' => 'No compression', 'meshopt' => 'Meshopt', 'draco' => 'Draco'][$this->compression] ?? $this->compression;

        return ($this->texture_size / 1024).'K textures · '.$this->geometry_percent.' % geometry · '.$compression;
    }

    /** Percentage saved, e.g. 44.5 (null until finished). */
    public function reductionPercent(): ?float
    {
        return $this->size_before && $this->size_after !== null
            ? round((1 - $this->size_after / $this->size_before) * 100, 1)
            : null;
    }
}
