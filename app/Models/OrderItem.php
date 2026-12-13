<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = ['product_variant_id', 'quantity', 'specifications', 'due_date'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'due_date' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function artworkVersions(): HasMany
    {
        return $this->hasMany(ArtworkVersion::class)->orderByDesc('version');
    }

    public function latestArtworkVersion(): HasOne
    {
        return $this->hasOne(ArtworkVersion::class)->latestOfMany('version');
    }
}
