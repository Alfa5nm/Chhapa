<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const STATUSES = ['draft', 'published', 'archived'];

    protected $fillable = ['name', 'category', 'description', 'sku', 'status'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('id');
    }

    public function syncVariants(array $rows): void
    {
        $remaining = $this->variants()->lockForUpdate()->get()->keyBy('id');
        $withoutId = [];

        // Match explicit IDs first so reordering never moves an order to a different variant.
        foreach ($rows as $row) {
            if (! isset($row['id'])) {
                $withoutId[] = $row;
                continue;
            }

            $variant = $remaining->pull((int) $row['id']) ?? throw new ModelNotFoundException;

            unset($row['id']);
            $variant->update($row);
        }

        // Older forms submit variants by position.
        foreach ($withoutId as $row) {
            unset($row['id']);
            $variant = $remaining->shift() ?? $this->variants()->make();
            $variant->fill($row)->save();
        }

        if ($remaining->isNotEmpty()) {
            $this->variants()->whereKey($remaining->modelKeys())->delete();
        }
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
