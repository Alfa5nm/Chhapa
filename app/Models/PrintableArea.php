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
        $cosine = abs(cos($angle));
        $sine = abs(sin($angle));

        // The artwork rotates around its centre. Check the outermost corners.
        $halfWidth = ($cosine * $width + $sine * $height) / 2;
        $halfHeight = ($sine * $width + $cosine * $height) / 2;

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
