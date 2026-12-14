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

    /** @param array{int, int} $pixels */
    public function fitsArtwork(PrintableArea $area, array $pixels): bool
    {
        [$width, $height] = $area->fittedArtworkSize(...$pixels);

        return $area->containsPlacement(
            $this->x, $this->y, $width * $this->scale, $height * $this->scale, $this->rotation,
        );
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
