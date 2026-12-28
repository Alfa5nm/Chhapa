<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class WorkflowTemplate extends Model
{
    public const MAX_STEPS = 100;

    protected $fillable = ['printing_business_id', 'product_id', 'name', 'printing_method', 'is_active'];

    public function productionJobs()
    {
        return $this->hasMany(ProductionJob::class);
    }

    public function matchesOrderItem(OrderItem $item): bool
    {
        $variant = $item->variant;

        return $variant && $variant->product_id === $this->product_id
            && $variant->method === $this->printing_method;
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function steps()
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('position');
    }

    public function syncSteps(array $steps): void
    {
        $keep = array_filter(array_column($steps, 'id'));
        $this->steps()->whereNotIn('id', $keep)->delete();

        // Reserve the first positions for the new order while swapping steps.
        $existing = collect();
        if ($keep) {
            $this->steps()->increment('position', self::MAX_STEPS);
            $existing = $this->steps()->get()->keyBy('id');
        }

        foreach (array_values($steps) as $index => $data) {
            $step = isset($data['id'])
                ? $existing->get($data['id']) ?? throw new ModelNotFoundException
                : $this->steps()->make();
            $step->fill([
                'position' => $index + 1,
                'name' => $data['name'],
                'required' => $data['required'] ?? false,
            ])->save();
        }
    }

    public function addStep(string $name, bool $required = true): WorkflowStep
    {
        return $this->steps()->create([
            'name' => $name, 'required' => $required,
            'position' => 1 + $this->steps()->max('position'),
        ]);
    }
}
