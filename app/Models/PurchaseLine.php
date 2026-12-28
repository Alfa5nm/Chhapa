<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class PurchaseLine extends Model
{
    /**
     * Preset order quantities grouped by material unit so staff get unit-appropriate options.
     *
     * @var array<string, list<float|int>>
     */
    public const UNIT_QUANTITY_PRESETS = [
        'pcs' => [12, 24, 50, 100, 250, 500],
        'sheets' => [50, 100, 250, 500, 1000],
        'ml' => [250, 500, 1000, 2000, 5000],
        'g' => [250, 500, 1000, 2500, 5000],
        'kg' => [1, 2.5, 5, 10, 25],
        'meters' => [10, 25, 50, 100, 200],
        'rolls' => [2, 5, 10, 20, 50],
    ];

    protected $fillable = [
        'purchase_order_id',
        'material_id',
        'ordered_quantity',
        'received_quantity',
        'unit_cost',
    ];

    /**
     * @return list<float|int>
     */
    public static function quantityOptionsForUnit(string $unit): array
    {
        return self::UNIT_QUANTITY_PRESETS[$unit] ?? [10, 25, 50, 100];
    }

    protected function casts(): array
    {
        return [
            'purchase_order_id' => 'integer',
            'material_id' => 'integer',
            'ordered_quantity' => 'float',
            'received_quantity' => 'float',
            'unit_cost' => 'float',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function remainingQuantity(): float
    {
        return max(0.0, round($this->ordered_quantity - $this->received_quantity, 3));
    }

    public function lineTotal(): float
    {
        return round($this->ordered_quantity * $this->unit_cost, 2);
    }

    public function receive(float $q): bool
    {
        $qty = round($q, 3);
        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'quantities' => 'Received quantity must be greater than zero.',
            ]);
        }

        $remaining = $this->remainingQuantity();
        if ($qty > $remaining + 0.0001) {
            $materialName = $this->material?->name ?? 'material';
            throw ValidationException::withMessages([
                'quantities' => sprintf(
                    'Cannot receive %s for %s; only %s remaining on order.',
                    rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'),
                    $materialName,
                    rtrim(rtrim(number_format($remaining, 3, '.', ''), '0'), '.'),
                ),
            ]);
        }

        $this->received_quantity = round(min($this->ordered_quantity, $this->received_quantity + $qty), 3);

        return $this->save();
    }
}
