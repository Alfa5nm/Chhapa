<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductTemplate extends Model
{
    protected $fillable = ['product_type', 'model_path'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function printableArea(): HasOne
    {
        return $this->hasOne(PrintableArea::class);
    }

    public function supportsPreview(): bool
    {
        return $this->model_path !== null && is_file(public_path($this->model_path));
    }

    public static function ensureDefaultForVariant(ProductVariant $variant, bool $refresh = false): ?self
    {
        $mapping = match ($variant->product?->category) {
            'Mug' => ['type' => 'mug', 'surface' => 'Wrap'],
            'T-shirt' => ['type' => 'shirt', 'surface' => 'Front'],
            'Poster' => ['type' => 'poster', 'surface' => 'Front'],
            default => null,
        };

        if ($mapping === null) {
            return null;
        }

        [$width, $height] = DesignProject::catalogueDimensions($variant);

        $template = $variant->productTemplate()->firstOrCreate([], [
            'product_type' => $mapping['type'],
            'model_path' => "models/{$mapping['type']}.glb",
        ]);

        if ($refresh && $template->product_type !== $mapping['type']) {
            $template->update([
                'product_type' => $mapping['type'],
                'model_path' => "models/{$mapping['type']}.glb",
            ]);
        } elseif ($template->model_path === null) {
            $template->update(['model_path' => "models/{$mapping['type']}.glb"]);
        }

        $area = $template->printableArea()->firstOrNew();
        if ($refresh || ! $area->exists) {
            $area->fill([
                'surface_name' => $mapping['surface'],
                'width' => $width,
                'height' => $height,
            ])->save();
        }

        return $template->fresh('printableArea');
    }
}
