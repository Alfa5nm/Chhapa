<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintableArea extends Model
{
    private const EDGE_TOLERANCE_MM = 0.000001;

    protected $fillable = ['surface_name', 'width', 'height'];

    protected function casts(): array
    {
        return ['width' => 'float', 'height' => 'float'];
    }

    public function productTemplate(): BelongsTo
    {
        return $this->belongsTo(ProductTemplate::class);
    }

    public function contains(float $x, float $y): bool
    {
        $tolerance = self::EDGE_TOLERANCE_MM;

        return $x >= -$tolerance && $x <= $this->width + $tolerance
            && $y >= -$tolerance && $y <= $this->height + $tolerance;
    }

    public function containsPlacement(float $x, float $y, float $width, float $height, float $rotation): bool
    {
        $angle = deg2rad($rotation);
        // For a centered rectangle, the extreme corners define these bounds.
        $halfWidth = (abs(cos($angle)) * $width + abs(sin($angle)) * $height) / 2;
        $halfHeight = (abs(sin($angle)) * $width + abs(cos($angle)) * $height) / 2;

        return $width > 0 && $height > 0
            && $this->contains($x - $halfWidth, $y - $halfHeight)
            && $this->contains($x + $halfWidth, $y + $halfHeight);
    }

    /** @return array{float, float} */
    public function fittedArtworkSize(int $pixelWidth, int $pixelHeight): array
    {
        $fit = min($this->width / $pixelWidth, $this->height / $pixelHeight);

        return [$pixelWidth * $fit, $pixelHeight * $fit];
    }
}
