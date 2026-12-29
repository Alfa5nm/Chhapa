<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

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
            $this->saveVariant($variant, $row);
        }

        // Older forms submit variants by position.
        foreach ($withoutId as $row) {
            unset($row['id']);
            $variant = $remaining->shift() ?? $this->variants()->make();
            $this->saveVariant($variant, $row);
        }

        if ($remaining->isNotEmpty()) {
            foreach ($remaining as $variant) {
                if ($variant->hasDesignsOrOrders() || $variant->materialRequirements()->exists()) {
                    throw ValidationException::withMessages(['variants' => 'Keep variants used by designs, orders or material requirements.']);
                }
            }
            $this->variants()->whereKey($remaining->modelKeys())->delete();
        }
    }

    private function saveVariant(ProductVariant $variant, array $row): void
    {
        $variant->fill($row);
        $refresh = $this->wasChanged('category') || $variant->isDirty('printable_area');
        if ($refresh && $variant->exists && $variant->hasDesignsOrOrders()) {
            throw ValidationException::withMessages([
                'variants' => 'Keep the original print area and product type for existing designs and orders. Create a separate offering for the new format.',
            ]);
        }

        $variant->save();
        $variant->setRelation('product', $this);
        ProductTemplate::ensureDefaultForVariant($variant, $refresh);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
