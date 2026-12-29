<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class ProductionJob extends Model
{
    public const STATE_PENDING = 'pending';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_COMPLETED = 'completed';
    public const STATE_CANCELLED = 'cancelled';

    public const STATES = [
        self::STATE_PENDING,
        self::STATE_SCHEDULED,
        self::STATE_IN_PROGRESS,
        self::STATE_COMPLETED,
        self::STATE_CANCELLED,
    ];

    public const ALLOWED_TRANSITIONS = [
        self::STATE_PENDING => [self::STATE_SCHEDULED, self::STATE_CANCELLED],
        self::STATE_SCHEDULED => [self::STATE_IN_PROGRESS, self::STATE_CANCELLED],
        self::STATE_IN_PROGRESS => [self::STATE_COMPLETED, self::STATE_CANCELLED],
        self::STATE_COMPLETED => [],
        self::STATE_CANCELLED => [],
    ];

    protected $fillable = [
        'printing_business_id',
        'order_item_id',
        'workflow_template_id',
        'quantity',
        'state',
        'notes',
        'material_consumed_at',
        'material_consumed_by_id',
    ];

    protected function casts(): array
    {
        return [
            'printing_business_id' => 'integer',
            'order_item_id' => 'integer',
            'workflow_template_id' => 'integer',
            'quantity' => 'integer',
            'material_consumed_at' => 'datetime',
            'material_consumed_by_id' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function workflowTemplate(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(JobSchedule::class)->orderBy('starts_at');
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(JobSchedule::class)->latestOfMany('id');
    }

    public function materialReservations(): HasMany
    {
        return $this->hasMany(MaterialReservation::class)->orderByDesc('id');
    }

    public function progressRecords(): HasMany
    {
        return $this->hasMany(JobProgress::class)->orderBy('recorded_at')->orderBy('id');
    }

    public function qualityChecks(): HasMany
    {
        return $this->hasMany(QualityCheck::class)->orderByDesc('inspected_at')->orderByDesc('id');
    }

    public function latestQualityCheck(): HasOne
    {
        return $this->hasOne(QualityCheck::class)->latestOfMany('id');
    }

    public function reprintRecord(): HasOne
    {
        return $this->hasOne(ReprintJob::class, 'production_job_id');
    }

    public function childReprints(): HasMany
    {
        return $this->hasMany(ReprintJob::class, 'original_job_id')->orderBy('id');
    }

    public function consumptionMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'production_job_id')->orderByDesc('occurred_at');
    }

    public function consumedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'material_consumed_by_id');
    }

    public function isCancelled(): bool
    {
        return $this->state === self::STATE_CANCELLED;
    }

    public function isCompleted(): bool
    {
        return $this->state === self::STATE_COMPLETED;
    }

    public function isReprint(): bool
    {
        return $this->reprintRecord()->exists();
    }

    public function hasRecordedConsumption(): bool
    {
        return $this->material_consumed_at !== null;
    }

    /**
     * @return list<int>
     */
    public function completedStepIds(): array
    {
        return $this->progressRecords()
            ->where('state', JobProgress::STATE_COMPLETED)
            ->pluck('workflow_step_id')
            ->unique()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function allRequiredStepsCompleted(): bool
    {
        if ($this->workflowTemplate === null) {
            return false;
        }

        $completedIds = $this->completedStepIds();

        return $this->workflowTemplate->steps()
            ->where('required', true)
            ->when($completedIds !== [], fn ($q) => $q->whereNotIn('id', $completedIds))
            ->doesntExist();
    }

    public function acceptedQuantity(): int
    {
        return (int) $this->qualityChecks()->sum('accepted_qty');
    }

    public function canTransitionTo(string $targetState): bool
    {
        return in_array($targetState, self::ALLOWED_TRANSITIONS[$this->state] ?? [], true);
    }

    public function advance(string $targetState): self
    {
        if (!in_array($targetState, self::STATES, true)) {
            throw ValidationException::withMessages([
                'state' => 'Unsupported production job state: '.$targetState.'.',
            ]);
        }

        if (!$this->canTransitionTo($targetState)) {
            throw ValidationException::withMessages([
                'state' => sprintf(
                    'Cannot advance job #%d from %s to %s.',
                    $this->id,
                    $this->state,
                    $targetState
                ),
            ]);
        }

        if ($targetState === self::STATE_COMPLETED && !$this->allRequiredStepsCompleted()) {
            throw ValidationException::withMessages([
                'state' => sprintf(
                    'Cannot mark job #%d complete before all required workflow steps are finished.',
                    $this->id
                ),
            ]);
        }

        $this->state = $targetState;
        $this->save();

        return $this;
    }
}
