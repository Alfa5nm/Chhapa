<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MockupConfiguration extends Model
{
    protected $fillable = ['artwork_version_id', 'printable_area_id', 'x', 'y', 'scale', 'rotation'];

    protected function casts(): array
    {
        return ['x' => 'float', 'y' => 'float', 'scale' => 'float', 'rotation' => 'float'];
    }

    public function artworkVersion(): BelongsTo
    {
        return $this->belongsTo(ArtworkVersion::class);
    }

    public function printableArea(): BelongsTo
    {
        return $this->belongsTo(PrintableArea::class);
    }
}
