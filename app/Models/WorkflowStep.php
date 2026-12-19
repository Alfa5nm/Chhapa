<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowStep extends Model
{
    protected $fillable = ['position', 'name', 'required'];

    protected $casts = ['required' => 'boolean'];

    public function workflowTemplate()
    {
        return $this->belongsTo(WorkflowTemplate::class);
    }

    public function canStart(array $completedStepIds = []): bool
    {
        return ! in_array($this->id, $completedStepIds, true)
            && $this->workflowTemplate->steps()->where('required', true)
                ->where('position', '<', $this->position)
                ->whereNotIn('id', $completedStepIds)->doesntExist();
    }
}
