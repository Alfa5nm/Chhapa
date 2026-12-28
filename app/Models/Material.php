<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    public const UNITS = ['pcs', 'sheets', 'ml', 'g', 'kg', 'meters', 'rolls'];

    protected $fillable = ['name', 'unit'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(MaterialReservation::class)->orderByDesc('id');
    }

    public function purchaseLines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderByDesc('id');
    }

    public function materialRequirements(): HasMany
    {
        return $this->hasMany(MaterialRequirement::class)->orderBy('id');
    }

    public function onHandQuantity(): float
    {
        return round((float) $this->movements()->sum('quantity'), 3);
    }

    public function reservedQuantity(): float
    {
        return round(
            (float) $this->reservations()
                ->where('status', MaterialReservation::STATUS_ACTIVE)
                ->sum('quantity'),
            3
        );
    }

    /**
     * Derive available stock from posted movements minus active reservations.
     */
    public function availableQuantity(): float
    {
        return round($this->onHandQuantity() - $this->reservedQuantity(), 3);
    }
}
