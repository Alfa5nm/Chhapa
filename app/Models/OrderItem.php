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

    public function feedbackThreads(): HasMany
    {
        return $this->hasMany(DesignFeedback::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function proofApprovals(): HasMany
    {
        return $this->hasMany(ProofApproval::class)->orderByDesc('id');
    }

    public function productionJobs(): HasMany
    {
        return $this->hasMany(ProductionJob::class)->orderByDesc('id');
    }

    public function acceptedProducedQuantity(): int
    {
        return (int) QualityCheck::whereHas('productionJob', fn ($q) => $q->where('order_item_id', $this->id))
            ->sum('accepted_qty');
    }

    public function hasUnresolvedQualityRejections(): bool
    {
        return QualityCheck::whereHas('productionJob', fn ($q) => $q->where('order_item_id', $this->id))
            ->where('rejected_qty', '>', 0)
            ->where('resolution_state', QualityCheck::RESOLUTION_REPRINT_REQUIRED)
            ->exists();
    }

    /**
     * Verify that the latest ArtworkVersion has an active, non-invalidated approved ProofApproval
     * and did not fail preflight. Approving an older version (e.g. v2) never authorizes v3.
     */
    public function hasApprovedLatestArtwork(): bool
    {
        $latest = $this->latestArtworkVersion()->first();
        if ($latest === null || !$latest->hasPassedPreflight()) {
            return false;
        }

        return $latest->proofApprovals()
            ->where('order_item_id', $this->id)
            ->where('decision', ProofApproval::DECISION_APPROVED)
            ->whereNull('invalidated_at')
            ->exists();
    }

    public function isReadyForProduction(): bool
    {
        return $this->hasApprovedLatestArtwork();
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    public function printableDimensionsMm(): ?array
    {
        $this->loadMissing('variant.product');

        return $this->variant !== null
            ? DesignProject::dimensionsForVariant($this->variant)
            : null;
    }

    /**
     * Calculate exact required materials for this order item's quantity from its variant rules.
     *
     * @return list<array{material: Material, quantity_per_unit: float, required_quantity: float}>
     */
    public function requiredMaterials(): array
    {
        $this->loadMissing('variant.materialRequirements.material');
        if ($this->variant === null) {
            return [];
        }

        $requirements = [];
        foreach ($this->variant->materialRequirements as $rule) {
            if ($rule->material === null) {
                continue;
            }
            $requirements[] = [
                'material' => $rule->material,
                'quantity_per_unit' => $rule->quantity_per_unit,
                'required_quantity' => $rule->neededForQuantity((int) $this->quantity),
            ];
        }

        return $requirements;
    }

    public function fulfillmentLines(): HasMany
    {
        return $this->hasMany(FulfillmentLine::class);
    }

    public function billingPrice(): ?string
    {
        // Older orders do not have a price snapshot.
        if (array_key_exists('unit_price_snapshot', $this->getAttributes())) {
            return $this->unit_price_snapshot;
        }

        return $this->variant->unit_price;
    }
}
