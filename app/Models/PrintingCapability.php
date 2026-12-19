<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintingCapability extends Model
{
    protected $fillable = ['method', 'max_width', 'max_height'];

    public static function methods(): array
    {
        $methods = [];
        foreach (CatalogueOptions::CATEGORIES as $category) {
            $methods += $category['methods'];
        }

        return array_keys($methods);
    }

    public function supports(string $method, ?float $width = null, ?float $height = null): bool
    {
        return $method === $this->method
            && ($width === null || ($width > 0 && $width <= $this->max_width))
            && ($height === null || ($height > 0 && $height <= $this->max_height));
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }
}
