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

    public static function ensureDefaultForVariant(ProductVariant $variant): ?self
    {
        $variant->loadMissing('product', 'productTemplate.printableArea');

        $mapping = match ($variant->product?->category) {
            'Mug' => ['type' => 'mug', 'surface' => 'Wrap'],
            'T-shirt' => ['type' => 'shirt', 'surface' => 'Front'],
            'Poster' => ['type' => 'poster', 'surface' => 'Front'],
            default => null,
        };

        if ($mapping === null) {
            return null;
        }

        [$width, $height] = DesignProject::dimensionsForVariant($variant);

        $template = $variant->productTemplate()->firstOrCreate([], [
            'product_type' => $mapping['type'],
            'model_path' => "models/{$mapping['type']}.glb",
        ]);

        if ($template->model_path === null) {
            $template->update(['model_path' => "models/{$mapping['type']}.glb"]);
        }

        $template->printableArea()->firstOrCreate([], [
            'surface_name' => $mapping['surface'],
            'width' => $width,
            'height' => $height,
        ]);

        return $template->fresh('printableArea');
    }
}
