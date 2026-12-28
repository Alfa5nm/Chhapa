<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TEMPORARY STUB for Member 3's F12 MachineDowntime model.
 */
class MachineDowntime extends Model
{
    protected $fillable = [
        'machine_id',
        'reason',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'machine_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function overlaps(DateTimeInterface $startsAt, DateTimeInterface $endsAt): bool
    {
        return $this->starts_at < $endsAt && $this->ends_at > $startsAt;
    }
}
