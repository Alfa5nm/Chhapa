<?php

namespace App\Models;

use InvalidArgumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignElement extends Model
{
    public const KIND_TEXT = 'text';
    public const KIND_IMAGE = 'image';
    public const KIND_SHAPE = 'shape';

    public const KINDS = [
        self::KIND_TEXT,
        self::KIND_IMAGE,
        self::KIND_SHAPE,
    ];

    public const SHAPES = ['rect', 'circle', 'line'];

    protected $fillable = [
        'design_asset_id',
        'color_palette_id',
        'kind',
        'x',
        'y',
        'width',
        'height',
        'rotation',
        'color',
        'font_size',
        'content',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'design_asset_id' => 'integer',
            'color_palette_id' => 'integer',
            'x' => 'float',
            'y' => 'float',
            'width' => 'float',
            'height' => 'float',
            'rotation' => 'float',
            'font_size' => 'integer',
            'position' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(DesignAsset::class, 'design_asset_id');
    }

    public function palette(): BelongsTo
    {
        return $this->belongsTo(ColorPalette::class, 'color_palette_id');
    }

    public function move(float $x, float $y): self
    {
        $this->x = $x;
        $this->y = $y;

        return $this;
    }

    public function applyColor(string $hex): self
    {
        $normalized = strtoupper(trim($hex));
        if (!preg_match('/\A#[0-9A-F]{6}\z/', $normalized)) {
            throw new InvalidArgumentException('Color must be a 6-digit hex code such as #842E25.');
        }

        $this->color = $normalized;

        return $this;
    }
}
