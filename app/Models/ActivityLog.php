<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Read-only -- every row here comes from a DB trigger (see
 * database/migrations/2025_01_02_000001_create_laundry_triggers.php), never
 * from Eloquent writes. causer_type is always App\Models\User in practice,
 * so causer() is a plain belongsTo rather than a morphTo.
 *
 * @property int $id
 * @property string|null $description
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int|null $causer_id
 * @property array<string, mixed>|null $properties
 * @property Carbon|null $created_at
 * @property-read User|null $causer
 */
class ActivityLog extends Model
{
    public $table = 'activity_log';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }

    public function subjectLabel(): string
    {
        return class_basename($this->subject_type ?? '').($this->subject_id ? ' #'.$this->subject_id : '');
    }
}
