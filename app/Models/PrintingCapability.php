<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TEMPORARY STUB for Member 3's F12 PrintingCapability model.
 */
class PrintingCapability extends Model
{
    protected $fillable = [
        'machine_id',
        'method',
        'max_width_mm',
        'max_height_mm',
        'min_width_mm',
        'min_height_mm',
    ];

    protected function casts(): array
    {
        return [
            'machine_id' => 'integer',
            'max_width_mm' => 'float',
            'max_height_mm' => 'float',
            'min_width_mm' => 'float',
            'min_height_mm' => 'float',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function supports(string $method, ?float $widthMm = null, ?float $heightMm = null): bool
    {
        if (strcasecmp($this->method, $method) !== 0) {
            return false;
        }

        if ($widthMm !== null) {
            if ($this->max_width_mm !== null && $widthMm > $this->max_width_mm) {
                return false;
            }
            if ($this->min_width_mm !== null && $widthMm < $this->min_width_mm) {
                return false;
            }
        }

        if ($heightMm !== null) {
            if ($this->max_height_mm !== null && $heightMm > $this->max_height_mm) {
                return false;
            }
            if ($this->min_height_mm !== null && $heightMm < $this->min_height_mm) {
                return false;
            }
        }

        return true;
    }
}
