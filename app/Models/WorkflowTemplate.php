<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowTemplate extends Model
{
    protected $fillable = ['printing_business_id', 'product_id', 'name', 'printing_method'];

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
        $this->steps()->whereNotIn('id', array_filter(array_column($steps, 'id')))->delete();
        // Move existing positions beyond the editor limit before swapping them.
        $this->steps()->increment('position', 100);
        foreach (array_values($steps) as $index => $data) {
            $step = isset($data['id']) ? $this->steps()->findOrFail($data['id']) : $this->steps()->make();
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
