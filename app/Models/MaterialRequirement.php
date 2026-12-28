<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class MaterialRequirement extends Model
{
    protected $fillable = [
        'product_variant_id',
        'material_id',
        'quantity_per_unit',
    ];

    protected function casts(): array
    {
        return [
            'product_variant_id' => 'integer',
            'material_id' => 'integer',
            'quantity_per_unit' => 'float',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function neededForQuantity(int $units): float
    {
        if ($units < 0) {
            throw new InvalidArgumentException('Quantity of units cannot be negative.');
        }

        return round($units * $this->quantity_per_unit, 3);
    }
}
