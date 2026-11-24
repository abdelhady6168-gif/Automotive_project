<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the Admin Panel's activity log. Created only through
 * App\Services\ActivityLog::record().
 */
class AdminActivity extends Model
{
    /** Entries are never edited, so the table has created_at but no updated_at. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_label',
        'subject_url',
    ];

    /** The administrator who did it (null if that account was deleted later). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
