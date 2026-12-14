<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class DesignFeedback extends Model
{
    public const STATE_OPEN = 'open';
    public const STATE_RESOLVED = 'resolved';

    public const STATES = [
        self::STATE_OPEN,
        self::STATE_RESOLVED,
    ];

    public const LAYOUT_FLAGS = [
        'out_of_bounds' => 'Element extends outside printable area bounds',
        'bleed_margin' => 'Element sits within 3 mm bleed/safety margin',
        'low_resolution' => 'Low-resolution raster artwork warning',
        'small_text' => 'Text below 8 pt legibility threshold',
        'empty_image_frame' => 'Unfilled image placeholder on whiteboard',
    ];

    protected $table = 'design_feedbacks';

    protected $fillable = [
        'artwork_version_id',
        'order_item_id',
        'user_id',
        'state',
        'layout_warnings',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'artwork_version_id' => 'integer',
            'order_item_id' => 'integer',
            'user_id' => 'integer',
            'resolved_by' => 'integer',
            'layout_warnings' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function artworkVersion(): BelongsTo
    {
        return $this->belongsTo(ArtworkVersion::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(FeedbackComment::class, 'design_feedback_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->state === self::STATE_OPEN;
    }

    public function isResolved(): bool
    {
        return $this->state === self::STATE_RESOLVED;
    }

    public function resolve(User $user): self
    {
        $this->state = self::STATE_RESOLVED;
        $this->resolved_by = $user->id;
        $this->resolved_at = now();
        $this->save();

        return $this;
    }

    public function reopen(): self
    {
        $this->state = self::STATE_OPEN;
        $this->resolved_by = null;
        $this->resolved_at = null;
        $this->save();

        return $this;
    }

    /**
     * Inspect linked DesignElements and raster image dimensions for basic layout warnings (F25).
     *
     * @return list<array{code: string, message: string}>
     */
    public static function detectLayoutWarnings(ArtworkVersion $version, ?OrderItem $orderItem = null): array
    {
        $version->loadMissing(['orderItem.variant.product', 'project.elements']);
        $item = $orderItem ?? $version->orderItem;
        $variant = $item?->variant;
        $bounds = $variant !== null ? DesignProject::dimensionsForVariant($variant) : null;
        $warnings = [];

        if ($version->project !== null) {
            $maxW = $bounds[0] ?? $version->project->width;
            $maxH = $bounds[1] ?? $version->project->height;

            foreach ($version->project->elements as $element) {
                $label = ucfirst($element->kind).' #'.$element->id;

                if (
                    $element->x < 0
                    || $element->y < 0
                    || ($element->x + $element->width) > $maxW
                    || ($element->y + $element->height) > $maxH
                ) {
                    $warnings[] = [
                        'code' => 'out_of_bounds',
                        'message' => sprintf(
                            '%s extends outside %.0f × %.0f mm printable bounds (x=%.1f, y=%.1f, w=%.1f, h=%.1f).',
                            $label,
                            $maxW,
                            $maxH,
                            $element->x,
                            $element->y,
                            $element->width,
                            $element->height
                        ),
                    ];
                } elseif (
                    $element->x < 3.0
                    || $element->y < 3.0
                    || ($element->x + $element->width) > ($maxW - 3.0)
                    || ($element->y + $element->height) > ($maxH - 3.0)
                ) {
                    $warnings[] = [
                        'code' => 'bleed_margin',
                        'message' => sprintf('%s is within 3 mm of the printable edge; consider inward padding.', $label),
                    ];
                }

                if ($element->kind === DesignElement::KIND_TEXT && $element->font_size !== null && $element->font_size < 8) {
                    $warnings[] = [
                        'code' => 'small_text',
                        'message' => sprintf('%s font size (%d pt) may be hard to read when printed.', $label, $element->font_size),
                    ];
                }

                if ($element->kind === DesignElement::KIND_IMAGE && $element->design_asset_id === null) {
                    $warnings[] = [
                        'code' => 'empty_image_frame',
                        'message' => sprintf('%s is an empty image placeholder without an uploaded asset.', $label),
                    ];
                }
            }
        }

        if ($version->isRasterPreviewable() && is_string($version->snapshot_path) && Storage::disk('local')->exists($version->snapshot_path)) {
            $bytes = Storage::disk('local')->get($version->snapshot_path);
            $info = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;
            if ($info !== false) {
                $pxW = (int) $info[0];
                $pxH = (int) $info[1];
                if ($bounds !== null && $bounds[0] > 0 && $bounds[1] > 0) {
                    $effectiveDpi = min($pxW / ($bounds[0] / 25.4), $pxH / ($bounds[1] / 25.4));
                    if ($effectiveDpi < 150) {
                        $warnings[] = [
                            'code' => 'low_resolution',
                            'message' => sprintf(
                                'Artwork v%d raster dimensions (%d × %d px) are ~%.0f DPI for %.0f × %.0f mm (recommended >= 150 DPI).',
                                $version->version,
                                $pxW,
                                $pxH,
                                $effectiveDpi,
                                $bounds[0],
                                $bounds[1]
                            ),
                        ];
                    }
                } elseif (min($pxW, $pxH) < 300) {
                    $warnings[] = [
                        'code' => 'low_resolution',
                        'message' => sprintf('Artwork v%d raster dimensions (%d × %d px) may appear pixelated in print.', $version->version, $pxW, $pxH),
                    ];
                }
            }
        }

        return $warnings;
    }
}
