<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DesignProject extends Model
{
    private const CATEGORY_DIMENSIONS = [
        'Mug' => [210.0, 90.0],
        'Poster' => [287.0, 410.0],
        'T-shirt' => [280.0, 350.0],
    ];

    protected $fillable = ['title', 'width', 'height'];

    protected function casts(): array
    {
        return [
            'width' => 'float',
            'height' => 'float',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DesignTemplate::class, 'design_template_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function elements(): HasMany
    {
        return $this->hasMany(DesignElement::class)->orderBy('position')->orderBy('id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(DesignAsset::class)->orderByDesc('created_at');
    }

    public function artworkVersions(): HasMany
    {
        return $this->hasMany(ArtworkVersion::class)->orderByDesc('version');
    }

    public function latestArtworkVersion(): HasOne
    {
        return $this->hasOne(ArtworkVersion::class)->latestOfMany('version');
    }

    public function palettes(): HasMany
    {
        return $this->hasMany(ColorPalette::class)->orderByDesc('updated_at');
    }

    /**
     * Resolve canvas width and height (in mm) from a variant's printable area or category defaults.
     *
     * @return array{0: float, 1: float}
     */
    public static function dimensionsForVariant(ProductVariant $variant): array
    {
        $area = $variant->productTemplate?->printableArea;
        if ($area !== null) {
            return [$area->width, $area->height];
        }

        return self::catalogueDimensions($variant);
    }

    public static function catalogueDimensions(ProductVariant $variant): array
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*[xX×]\s*(\d+(?:\.\d+)?)/u', $variant->printable_area, $matches)) {
            $width = (float) $matches[1];
            $height = (float) $matches[2];
            if ($width >= 10 && $height >= 10) {
                return [$width, $height];
            }
        }

        return self::CATEGORY_DIMENSIONS[$variant->product?->category] ?? [210.0, 90.0];
    }

    /**
     * Generate the next chronological "Untitled Design N" title for an owner.
     */
    public static function nextUntitledTitle(User $owner): string
    {
        $maxIndex = 0;

        foreach (self::where('user_id', $owner->id)->pluck('title') as $existingTitle) {
            if (preg_match('/\AUntitled Design (\d+)\z/i', trim((string) $existingTitle), $matches)) {
                $maxIndex = max($maxIndex, (int) $matches[1]);
            }
        }

        return 'Untitled Design '.($maxIndex + 1);
    }
}
