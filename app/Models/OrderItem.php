<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class OrderItem extends Model
{
    protected $fillable = [
        'product_variant_id',
        'design_project_id',
        'artwork_version_id',
        'quantity',
        'unit_price_snapshot',
        'specifications',
        'due_date',
    ];

    protected function casts(): array
    {
        return [
            'product_variant_id' => 'integer',
            'design_project_id' => 'integer',
            'artwork_version_id' => 'integer',
            'quantity' => 'integer',
            'unit_price_snapshot' => 'float',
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

    public function designProject(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class);
    }

    public function artworkVersion(): BelongsTo
    {
        return $this->belongsTo(ArtworkVersion::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(OrderChange::class)->orderByDesc('id');
    }

    public function materialReservations(): HasMany
    {
        return $this->hasMany(MaterialReservation::class)->orderByDesc('id');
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
     * @return array{label: string, class: string}
     */
    public function prepressSummary(): array
    {
        $latest = $this->latestArtworkVersion;
        if ($latest === null && ! $this->relationLoaded('latestArtworkVersion')) {
            $latest = $this->latestArtworkVersion()->first();
        }

        if ($latest === null) {
            return ['label' => 'Needs artwork', 'class' => 'pending'];
        }

        if ($latest->hasFailedPreflight()) {
            return ['label' => 'Preflight failed (v'.$latest->version.')', 'class' => 'rejected'];
        }

        if (! $latest->hasPassedPreflight()) {
            return ['label' => 'Needs preflight (v'.$latest->version.')', 'class' => 'pending'];
        }

        $proof = $latest->proofForOrderItem($this);
        if ($proof === null || $proof->isInvalidated()) {
            return ['label' => 'Ready to send proof (v'.$latest->version.')', 'class' => 'warning'];
        }

        if ($proof->decision === ProofApproval::DECISION_REJECTED) {
            return ['label' => 'Proof changes requested (v'.$latest->version.')', 'class' => 'rejected'];
        }

        if ($proof->decision === ProofApproval::DECISION_APPROVED) {
            return ['label' => 'Approved · Ready for production', 'class' => 'approved'];
        }

        return ['label' => 'Awaiting customer proof (v'.$latest->version.')', 'class' => 'warning'];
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

    public function changeQuantity(int $q, bool $allowBulk = false): bool
    {
        $this->loadMissing('variant.product');
        $variant = $this->variant;

        if ($variant !== null) {
            $maxAllowed = $allowBulk ? max(1000000, $variant->max_quantity) : $variant->max_quantity;
            if ($q < $variant->min_quantity || $q > $maxAllowed) {
                throw ValidationException::withMessages([
                    'quantity' => sprintf(
                        'Quantity for %s (%s) must be between %d and %d.',
                        $variant->product?->name ?? 'selected item',
                        $variant->size,
                        $variant->min_quantity,
                        $maxAllowed,
                    ),
                ]);
            }
        }

        if ($q < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1.',
            ]);
        }

        $this->quantity = $q;

        return $this->save();
    }

    public function lineSubtotal(): ?float
    {
        if ($this->unit_price_snapshot === null) {
            return null;
        }

        return round($this->quantity * (float) $this->unit_price_snapshot, 2);
    }
}
