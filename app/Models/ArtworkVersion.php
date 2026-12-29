<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArtworkVersion extends Model
{
    protected $fillable = [
        'design_project_id',
        'order_item_id',
        'design_asset_id',
        'user_id',
        'version',
        'snapshot_path',
        'original_name',
        'mime_type',
        'file_size',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'design_project_id' => 'integer',
            'order_item_id' => 'integer',
            'design_asset_id' => 'integer',
            'user_id' => 'integer',
            'version' => 'integer',
            'file_size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (ArtworkVersion $version): void {
            if ($version->order_item_id !== null) {
                ProofApproval::where('order_item_id', $version->order_item_id)
                    ->where('artwork_version_id', '!=', $version->id)
                    ->whereNull('invalidated_at')
                    ->update(['invalidated_at' => now()]);

                // A revision before scheduling withdraws the automatic release.
                Order::whereKey($version->orderItem->order_id)
                    ->where('status', Order::STATUS_IN_PRODUCTION)
                    ->whereDoesntHave('items.productionJobs', fn ($jobs) => $jobs->where('state', '!=', ProductionJob::STATE_CANCELLED))
                    ->update(['status' => Order::STATUS_SUBMITTED]);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(DesignAsset::class, 'design_asset_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(ArtworkCheck::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function latestCheck(): HasOne
    {
        return $this->hasOne(ArtworkCheck::class)->latestOfMany('id');
    }

    public function feedbackThreads(): HasMany
    {
        return $this->hasMany(DesignFeedback::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function proofApprovals(): HasMany
    {
        return $this->hasMany(ProofApproval::class);
    }

    public function hasPassedPreflight(): bool
    {
        $check = $this->latestCheck()->first();

        return $check !== null && $check->isPassing();
    }

    public function hasFailedPreflight(): bool
    {
        $check = $this->latestCheck()->first();

        return $check !== null && $check->isFailed();
    }

    public function proofForOrderItem(OrderItem $orderItem): ?ProofApproval
    {
        return $this->proofApprovals()
            ->where('order_item_id', $orderItem->id)
            ->first();
    }

    public function isLatestForOrderItem(): bool
    {
        if ($this->order_item_id === null) {
            return false;
        }

        return (int) self::where('order_item_id', $this->order_item_id)->max('version') === (int) $this->version;
    }

    /**
     * Create a new immutable ArtworkVersion row without modifying prior versions.
     */
    public static function createRevision(
        string $snapshotPath,
        ?DesignProject $project = null,
        ?OrderItem $orderItem = null,
        ?DesignAsset $asset = null,
        ?User $uploader = null,
        ?string $originalName = null,
        ?string $mimeType = null,
        ?int $fileSize = null,
        ?string $notes = null,
    ): self {
        return DB::transaction(function () use (
            $snapshotPath,
            $project,
            $orderItem,
            $asset,
            $uploader,
            $originalName,
            $mimeType,
            $fileSize,
            $notes,
        ): self {
            $projectMax = 0;
            $orderItemMax = 0;

            if ($project !== null) {
                DesignProject::lockForUpdate()->findOrFail($project->id);
                $projectMax = (int) self::where('design_project_id', $project->id)->max('version');
            }

            if ($orderItem !== null) {
                OrderItem::lockForUpdate()->findOrFail($orderItem->id);
                $orderItemMax = (int) self::where('order_item_id', $orderItem->id)->max('version');
            }

            $nextVersion = max($projectMax, $orderItemMax) + 1;

            return self::create([
                'design_project_id' => $project?->id,
                'order_item_id' => $orderItem?->id,
                'design_asset_id' => $asset?->id,
                'user_id' => $uploader?->id,
                'version' => $nextVersion,
                'snapshot_path' => $snapshotPath,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'notes' => $notes,
            ]);
        }, 3);
    }

    public function mockupConfigurations(): HasMany
    {
        return $this->hasMany(MockupConfiguration::class);
    }

    public function placementFor(PrintableArea $area): ?MockupConfiguration
    {
        $this->loadMissing('mockupConfigurations');

        return $this->mockupConfigurations->firstWhere('printable_area_id', $area->id);
    }

    public function savedMockupPlacementFits(): ?bool
    {
        $area = $this->mockupVariant()?->productTemplate?->printableArea;
        if ($area === null) {
            return null;
        }

        $placement = $this->placementFor($area);
        if ($placement === null) {
            return null;
        }

        $pixels = $this->mockupImageSize();

        return $pixels !== null && $placement->fitsArtwork($area, $pixels);
    }

    public function mockupVariant(): ?ProductVariant
    {
        return $this->order_item_id !== null ? $this->orderItem?->variant : $this->project?->variant;
    }

    /** @return array{int, int}|null */
    public function mockupImageSize(): ?array
    {
        if (!$this->isRasterPreviewable()) {
            return null;
        }

        $path = Storage::disk('local')->path($this->snapshot_path);
        $size = is_file($path) && is_readable($path) ? @getimagesize($path) : false;
        if (!$size || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return [$size[0], $size[1]];
    }

    public function isRasterPreviewable(): bool
    {
        return in_array($this->mime_type, DesignAsset::RASTER_MIME_TYPES, true);
    }
}
