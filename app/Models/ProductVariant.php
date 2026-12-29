<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductVariant extends Model
{
    protected $fillable = [
        'size', 'material', 'finish', 'method', 'min_quantity', 'max_quantity',
        'printable_area', 'unit_price',
    ];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productTemplate(): HasOne
    {
        return $this->hasOne(ProductTemplate::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function hasDesignsOrOrders(): bool
    {
        return $this->orderItems()->exists() || DesignProject::where('product_variant_id', $this->id)->exists();
    }

    public function materialRequirements(): HasMany
    {
        return $this->hasMany(MaterialRequirement::class)->orderBy('id');
    }
}
