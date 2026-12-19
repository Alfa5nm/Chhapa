<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class MachineDowntime extends Model
{
    protected $fillable = ['starts_at', 'ends_at', 'reason'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function overlaps(DateTimeInterface $start, DateTimeInterface $end): bool
    {
        return $start < $end && $this->starts_at < $end && $this->ends_at > $start;
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }
}
