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
}
