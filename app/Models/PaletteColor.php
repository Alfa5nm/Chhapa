<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaletteColor extends Model
{
    protected $fillable = ['color_palette_id', 'position', 'hex_value'];

    protected function casts(): array
    {
        return [
            'color_palette_id' => 'integer',
            'position' => 'integer',
        ];
    }

    public function palette(): BelongsTo
    {
        return $this->belongsTo(ColorPalette::class, 'color_palette_id');
    }

    public function isValid(): bool
    {
        return is_int($this->position)
            && $this->position >= 0
            && is_string($this->hex_value)
            && preg_match('/\A#[0-9A-F]{6}\z/', strtoupper($this->hex_value)) === 1;
    }

    public static function normalizeHex(string $hex): string
    {
        return strtoupper(trim($hex));
    }
}
