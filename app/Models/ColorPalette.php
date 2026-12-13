<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ColorPalette extends Model
{
    public const MAX_COLORS = 10;
    public const DEFAULT_EXTRACTED_COUNT = 5;

    protected $fillable = [
        'user_id',
        'design_project_id',
        'source_asset_id',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'design_project_id' => 'integer',
            'source_asset_id' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    public function sourceAsset(): BelongsTo
    {
        return $this->belongsTo(DesignAsset::class, 'source_asset_id');
    }

    public function colors(): HasMany
    {
        return $this->hasMany(PaletteColor::class)->orderBy('position');
    }

    /**
     * Extract dominant hex colors from an uploaded raster asset using PHP GD and save them on this palette.
     */
    public function extractColors(?DesignAsset $asset = null, int $limit = self::DEFAULT_EXTRACTED_COUNT): bool
    {
        $target = $asset ?? $this->sourceAsset;
        if ($target === null || !$target->isRaster() || !Storage::disk('local')->exists($target->file_path)) {
            return false;
        }

        $bytes = Storage::disk('local')->get($target->file_path);
        if (!is_string($bytes) || $bytes === '') {
            return false;
        }

        $hexColors = self::extractHexColorsFromBytes($bytes, $limit);
        if ($hexColors === []) {
            return false;
        }

        $this->source_asset_id = $target->id;
        $this->save();
        $this->replaceColors($hexColors);

        return true;
    }

    /**
     * Sample raster image bytes via PHP GD and return up to $limit distinct dominant hex colors.
     *
     * @return list<string>
     */
    public static function extractHexColorsFromBytes(string $bytes, int $limit = self::DEFAULT_EXTRACTED_COUNT): array
    {
        if (!function_exists('imagecreatefromstring')) {
            return [];
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return [];
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($source);
            return [];
        }

        $sampleSize = 32;
        $thumb = imagecreatetruecolor($sampleSize, $sampleSize);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $sampleSize, $sampleSize, $srcW, $srcH);
        imagedestroy($source);

        $buckets = [];
        for ($y = 0; $y < $sampleSize; $y++) {
            for ($x = 0; $x < $sampleSize; $x++) {
                $rgba = imagecolorat($thumb, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha >= 64) {
                    continue;
                }

                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                // Group similar tones into 32-step buckets while tracking exact sum for true centroid color
                $key = sprintf('%d:%d:%d', intdiv($r, 32), intdiv($g, 32), intdiv($b, 32));
                if (!isset($buckets[$key])) {
                    $buckets[$key] = ['count' => 0, 'r' => 0, 'g' => 0, 'b' => 0];
                }
                $buckets[$key]['count']++;
                $buckets[$key]['r'] += $r;
                $buckets[$key]['g'] += $g;
                $buckets[$key]['b'] += $b;
            }
        }
        imagedestroy($thumb);

        if ($buckets === []) {
            return [];
        }

        uasort($buckets, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $selectedRgb = [];
        foreach ($buckets as $bucket) {
            $r = (int) round($bucket['r'] / $bucket['count']);
            $g = (int) round($bucket['g'] / $bucket['count']);
            $b = (int) round($bucket['b'] / $bucket['count']);

            if ($selectedRgb !== [] && self::isTooCloseToExisting($r, $g, $b, $selectedRgb)) {
                continue;
            }

            $selectedRgb[] = [$r, $g, $b];
            if (count($selectedRgb) >= $limit) {
                break;
            }
        }

        return array_map(
            fn (array $rgb): string => sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]),
            $selectedRgb
        );
    }

    /**
     * @param  list<string>  $hexColors
     */
    public function replaceColors(array $hexColors): void
    {
        DB::transaction(function () use ($hexColors): void {
            $this->colors()->delete();
            $rows = [];
            foreach (array_values($hexColors) as $index => $hex) {
                $normalized = PaletteColor::normalizeHex($hex);
                $color = new PaletteColor(['position' => $index, 'hex_value' => $normalized]);
                if ($color->isValid()) {
                    $rows[] = ['position' => $index, 'hex_value' => $normalized];
                }
            }
            if ($rows !== []) {
                $this->colors()->createMany($rows);
            }
        }, 3);

        $this->load('colors');
    }

    /**
     * Apply saved palette colors across editable DesignElement rows of a DesignProject.
     *
     * @param  list<int>|null  $elementIds
     */
    public function applyToProject(DesignProject $project, ?array $elementIds = null): int
    {
        $hexList = $this->colors()->pluck('hex_value')->all();
        if ($hexList === []) {
            return 0;
        }

        return DB::transaction(function () use ($project, $elementIds, $hexList): int {
            $query = $project->elements()->lockForUpdate();
            if ($elementIds !== null && $elementIds !== []) {
                $query->whereIn('id', $elementIds);
            }

            $elements = $query->get();
            $colorCount = count($hexList);

            foreach ($elements as $index => $element) {
                $hex = $hexList[$index % $colorCount];
                $element->applyColor($hex);
                $element->color_palette_id = $this->id;
                $element->save();
            }

            return $elements->count();
        }, 3);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int}>  $existing
     */
    private static function isTooCloseToExisting(int $r, int $g, int $b, array $existing): bool
    {
        foreach ($existing as [$er, $eg, $eb]) {
            $distanceSq = ($r - $er) ** 2 + ($g - $eg) ** 2 + ($b - $eb) ** 2;
            if ($distanceSq < 1800) {
                return true;
            }
        }

        return false;
    }
}
