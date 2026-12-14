<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ArtworkCheck extends Model
{
    public const RESULT_PASSED = 'passed';
    public const RESULT_WARNING = 'warning';
    public const RESULT_FAILED = 'failed';

    public const RESULTS = [
        self::RESULT_PASSED,
        self::RESULT_WARNING,
        self::RESULT_FAILED,
    ];

    public const CHECK_DIMENSIONS = 'dimensions';
    public const CHECK_FILE_TYPE = 'file_type';
    public const CHECK_PRINTABLE_AREA = 'printable_area';
    public const CHECK_RESOLUTION = 'resolution';
    public const CHECK_COLOR_SUITABILITY = 'color_suitability';

    public const CHECK_LABELS = [
        self::CHECK_DIMENSIONS => 'Dimensions',
        self::CHECK_FILE_TYPE => 'File type',
        self::CHECK_PRINTABLE_AREA => 'Printable area',
        self::CHECK_RESOLUTION => 'Resolution',
        self::CHECK_COLOR_SUITABILITY => 'Color suitability',
    ];

    public const CHECK_STATUS_PASS = 'pass';
    public const CHECK_STATUS_WARNING = 'warning';
    public const CHECK_STATUS_FAIL = 'fail';

    public const CHECK_STATUSES = [
        self::CHECK_STATUS_PASS,
        self::CHECK_STATUS_WARNING,
        self::CHECK_STATUS_FAIL,
    ];

    protected $fillable = [
        'artwork_version_id',
        'user_id',
        'result',
        'findings',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'artwork_version_id' => 'integer',
            'user_id' => 'integer',
            'findings' => 'array',
        ];
    }

    public function artworkVersion(): BelongsTo
    {
        return $this->belongsTo(ArtworkVersion::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isFailed(): bool
    {
        if ($this->result === self::RESULT_FAILED) {
            return true;
        }

        foreach ((array) $this->findings as $finding) {
            if (($finding['status'] ?? null) === self::CHECK_STATUS_FAIL) {
                return true;
            }
        }

        return false;
    }

    public function isPassing(): bool
    {
        return !$this->isFailed() && in_array($this->result, [self::RESULT_PASSED, self::RESULT_WARNING], true);
    }

    public function record(string $result, ?string $notes = null, ?array $findings = null): self
    {
        $this->result = $result;
        $this->notes = $notes;
        if ($findings !== null) {
            $this->findings = $findings;
        }
        $this->save();

        return $this;
    }

    public static function recordForVersion(
        ArtworkVersion $version,
        User $reviewer,
        string $result,
        array $findings = [],
        ?string $notes = null,
    ): self {
        $normalizedResult = self::resolveOverallResult($result, $findings);

        return self::create([
            'artwork_version_id' => $version->id,
            'user_id' => $reviewer->id,
            'result' => $normalizedResult,
            'findings' => $findings,
            'notes' => $notes,
        ]);
    }

    /**
     * Guarantee that any failed individual finding forces the overall preflight result to failed.
     */
    public static function resolveOverallResult(?string $requestedResult, array $findings): string
    {
        $hasFail = false;
        $hasWarning = false;

        foreach ($findings as $finding) {
            $status = $finding['status'] ?? null;
            if ($status === self::CHECK_STATUS_FAIL) {
                $hasFail = true;
            } elseif ($status === self::CHECK_STATUS_WARNING) {
                $hasWarning = true;
            }
        }

        if ($hasFail || $requestedResult === self::RESULT_FAILED) {
            return self::RESULT_FAILED;
        }

        if ($requestedResult === self::RESULT_WARNING || ($requestedResult === null && $hasWarning)) {
            return self::RESULT_WARNING;
        }

        return self::RESULT_PASSED;
    }

    /**
     * Inspect an ArtworkVersion's file metadata, printable area bounds, and DesignElements
     * to produce default findings for all 5 preflight checks.
     *
     * @return array<string, array{status: string, message: string}>
     */
    public static function inspectVersion(ArtworkVersion $version, ?OrderItem $orderItem = null): array
    {
        $version->loadMissing(['orderItem.variant.product', 'project.elements']);
        $item = $orderItem ?? $version->orderItem;
        $variant = $item?->variant;
        $bounds = $variant !== null ? DesignProject::dimensionsForVariant($variant) : null;

        $findings = [];

        // 1. File type check
        $mime = (string) $version->mime_type;
        $fileExists = is_string($version->snapshot_path) && Storage::disk('local')->exists($version->snapshot_path);
        if (!in_array($mime, DesignAsset::ALLOWED_MIME_TYPES, true)) {
            $findings[self::CHECK_FILE_TYPE] = [
                'status' => self::CHECK_STATUS_FAIL,
                'message' => 'Unsupported artwork MIME type ('.$mime.'). Allowed: PNG, JPG, SVG, PDF.',
            ];
        } elseif (!$fileExists) {
            $findings[self::CHECK_FILE_TYPE] = [
                'status' => self::CHECK_STATUS_FAIL,
                'message' => 'Stored artwork file is missing from private storage.',
            ];
        } else {
            $findings[self::CHECK_FILE_TYPE] = [
                'status' => self::CHECK_STATUS_PASS,
                'message' => 'Valid print upload format ('.$mime.').',
            ];
        }

        // 2. Dimensions check
        if ($bounds !== null && $version->project !== null) {
            $wDiff = abs($version->project->width - $bounds[0]);
            $hDiff = abs($version->project->height - $bounds[1]);
            if ($wDiff > 2.0 || $hDiff > 2.0) {
                $findings[self::CHECK_DIMENSIONS] = [
                    'status' => self::CHECK_STATUS_WARNING,
                    'message' => sprintf(
                        'Design canvas (%.0f × %.0f mm) differs from variant printable area (%.0f × %.0f mm).',
                        $version->project->width,
                        $version->project->height,
                        $bounds[0],
                        $bounds[1]
                    ),
                ];
            } else {
                $findings[self::CHECK_DIMENSIONS] = [
                    'status' => self::CHECK_STATUS_PASS,
                    'message' => sprintf('Matches printable dimensions (%.0f × %.0f mm).', $bounds[0], $bounds[1]),
                ];
            }
        } elseif ($bounds !== null) {
            $findings[self::CHECK_DIMENSIONS] = [
                'status' => self::CHECK_STATUS_PASS,
                'message' => sprintf('Target printable area: %.0f × %.0f mm (%s).', $bounds[0], $bounds[1], $variant->printable_area),
            ];
        } else {
            $findings[self::CHECK_DIMENSIONS] = [
                'status' => self::CHECK_STATUS_WARNING,
                'message' => 'No variant printable dimensions attached; verify trim size manually.',
            ];
        }

        // 3. Printable area bounds check
        $outOfBounds = [];
        if ($bounds !== null && $version->project !== null) {
            foreach ($version->project->elements as $element) {
                if (
                    $element->x < 0
                    || $element->y < 0
                    || ($element->x + $element->width) > $bounds[0]
                    || ($element->y + $element->height) > $bounds[1]
                ) {
                    $outOfBounds[] = $element->kind.' #'.$element->id;
                }
            }
        }

        $placementFits = $version->savedMockupPlacementFits();
        if ($placementFits === false) {
            $findings[self::CHECK_PRINTABLE_AREA] = [
                'status' => self::CHECK_STATUS_FAIL,
                'message' => 'Saved mockup placement does not fit the printable area after rotation and scaling.',
            ];
        } elseif ($outOfBounds !== []) {
            $findings[self::CHECK_PRINTABLE_AREA] = [
                'status' => self::CHECK_STATUS_FAIL,
                'message' => 'Design elements extend outside printable area bounds: '.implode(', ', $outOfBounds).'.',
            ];
        } else {
            $findings[self::CHECK_PRINTABLE_AREA] = [
                'status' => self::CHECK_STATUS_PASS,
                'message' => $placementFits === true
                    ? 'Saved mockup placement fits the printable area after rotation and scaling.'
                    : 'All inspected artwork elements sit within printable area bounds.',
            ];
        }

        // 4. Resolution check
        if (!$version->isRasterPreviewable()) {
            $findings[self::CHECK_RESOLUTION] = [
                'status' => self::CHECK_STATUS_PASS,
                'message' => 'Vector / PDF artwork is resolution-independent.',
            ];
        } else {
            $imageInfo = false;
            if ($fileExists) {
                $bytes = Storage::disk('local')->get($version->snapshot_path);
                if (is_string($bytes) && $bytes !== '') {
                    $imageInfo = @getimagesizefromstring($bytes);
                }
            }

            if ($imageInfo === false) {
                $findings[self::CHECK_RESOLUTION] = [
                    'status' => self::CHECK_STATUS_WARNING,
                    'message' => 'Could not inspect raster pixel dimensions automatically; verify DPI manually.',
                ];
            } else {
                $pxW = (int) $imageInfo[0];
                $pxH = (int) $imageInfo[1];
                $minSide = min($pxW, $pxH);
                if ($bounds !== null && $bounds[0] > 0 && $bounds[1] > 0) {
                    $dpiW = $pxW / ($bounds[0] / 25.4);
                    $dpiH = $pxH / ($bounds[1] / 25.4);
                    $effectiveDpi = min($dpiW, $dpiH);
                    if ($effectiveDpi < 72 || $minSide < 150) {
                        $findings[self::CHECK_RESOLUTION] = [
                            'status' => self::CHECK_STATUS_WARNING,
                            'message' => sprintf('Low raster resolution (%d × %d px, ~%.0f DPI for %.0f × %.0f mm).', $pxW, $pxH, $effectiveDpi, $bounds[0], $bounds[1]),
                        ];
                    } else {
                        $findings[self::CHECK_RESOLUTION] = [
                            'status' => self::CHECK_STATUS_PASS,
                            'message' => sprintf('Raster resolution %d × %d px (~%.0f DPI).', $pxW, $pxH, $effectiveDpi),
                        ];
                    }
                } else {
                    $findings[self::CHECK_RESOLUTION] = [
                        'status' => $minSide < 150 ? self::CHECK_STATUS_WARNING : self::CHECK_STATUS_PASS,
                        'message' => sprintf('Detected raster dimensions %d × %d px.', $pxW, $pxH),
                    ];
                }
            }
        }

        // 5. Color suitability check
        if ($version->project !== null && $version->project->elements->isNotEmpty()) {
            $invalidColors = $version->project->elements
                ->filter(fn (DesignElement $el) => !preg_match('/\A#[0-9A-Fa-f]{6}\z/', (string) $el->color))
                ->count();

            $findings[self::CHECK_COLOR_SUITABILITY] = $invalidColors > 0
                ? [
                    'status' => self::CHECK_STATUS_FAIL,
                    'message' => $invalidColors.' design element(s) have invalid hex color values.',
                ]
                : [
                    'status' => self::CHECK_STATUS_PASS,
                    'message' => 'All design element colors use valid hex codes; verify RGB-to-CMYK conversion during press setup.',
                ];
        } else {
            $findings[self::CHECK_COLOR_SUITABILITY] = [
                'status' => self::CHECK_STATUS_PASS,
                'message' => 'Color profile suitable for proof review; confirm substrate ink profile before press run.',
            ];
        }

        return $findings;
    }
}
