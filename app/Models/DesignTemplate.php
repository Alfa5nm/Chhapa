<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class DesignTemplate extends Model
{
    protected $fillable = ['name', 'category', 'default_width', 'default_height', 'layout'];

    protected function casts(): array
    {
        return [
            'default_width' => 'float',
            'default_height' => 'float',
            'layout' => 'array',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(DesignProject::class);
    }

    /**
     * Create an editable DesignProject seeded with this template's elements.
     */
    public function instantiate(User $owner, ?string $title = null, ?ProductVariant $variant = null): DesignProject
    {
        [$width, $height] = $variant !== null
            ? DesignProject::dimensionsForVariant($variant)
            : [$this->default_width, $this->default_height];

        return DB::transaction(function () use ($owner, $title, $variant, $width, $height): DesignProject {
            $project = new DesignProject([
                'title' => $title ?: $this->name,
                'width' => $width,
                'height' => $height,
            ]);
            $project->owner()->associate($owner);
            $project->template()->associate($this);
            $project->variant()->associate($variant);
            $project->save();

            $elements = [];
            foreach ($this->layout ?? [] as $index => $item) {
                if (!is_array($item) || !in_array($item['kind'] ?? null, DesignElement::KINDS, true)) {
                    continue;
                }

                $elements[] = [
                    'kind' => $item['kind'],
                    'x' => (float) ($item['x'] ?? 10),
                    'y' => (float) ($item['y'] ?? 10),
                    'width' => (float) ($item['width'] ?? 40),
                    'height' => (float) ($item['height'] ?? 20),
                    'rotation' => (float) ($item['rotation'] ?? 0),
                    'color' => (string) ($item['color'] ?? '#27241F'),
                    'font_size' => isset($item['font_size']) ? (int) $item['font_size'] : null,
                    'content' => isset($item['content']) ? (string) $item['content'] : null,
                    'position' => $index,
                ];
            }

            if ($elements !== []) {
                $project->elements()->createMany($elements);
            }

            return $project->load('elements');
        });
    }
}
