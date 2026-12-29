<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MockupConfiguration extends Model
{
    protected $fillable = ['artwork_version_id', 'printable_area_id', 'x', 'y', 'scale', 'rotation', 'print_width', 'print_height', 'shirt_color'];

    protected function casts(): array
    {
        return ['print_width' => 'float', 'print_height' => 'float', 'x' => 'float', 'y' => 'float', 'scale' => 'float', 'rotation' => 'float'];
    }

    /** @param array{int, int} $pixels */
    public function fitsArtwork(PrintableArea $area, array $pixels): bool
    {
        [$width, $height] = $area->fittedArtworkSize(...$pixels);

        $box = new PrintableArea([
            'width' => $this->print_width ?? $area->width,
            'height' => $this->print_height ?? $area->height,
        ]);
        if ($box->width > $area->width || $box->height > $area->height) {
            return false;
        }

        // The custom print box is centred on the physical surface.
        $left = ($area->width - $box->width) / 2;
        $top = ($area->height - $box->height) / 2;

        return $box->containsPlacement(
            $this->x - $left, $this->y - $top, $width * $this->scale, $height * $this->scale, $this->rotation,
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
