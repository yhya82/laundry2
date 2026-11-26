<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DamageResolution extends Model
{
    protected $fillable = ['damage_record_id', 'resolution_type', 'amount', 'notes', 'resolved_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    /** @return BelongsTo<DamageRecord, $this> */
    public function damageRecord(): BelongsTo
    {
        return $this->belongsTo(DamageRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
