<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedbackComment extends Model
{
    protected $fillable = [
        'design_feedback_id',
        'user_id',
        'body',
        'edited_at',
    ];

    protected function casts(): array
    {
        return [
            'design_feedback_id' => 'integer',
            'user_id' => 'integer',
            'edited_at' => 'datetime',
        ];
    }

    public function feedback(): BelongsTo
    {
        return $this->belongsTo(DesignFeedback::class, 'design_feedback_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function edit(string $body): self
    {
        $this->body = trim($body);
        $this->edited_at = now();
        $this->save();

        return $this;
    }

    public function isEdited(): bool
    {
        return $this->edited_at !== null;
    }
}
