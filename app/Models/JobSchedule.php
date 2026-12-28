<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobSchedule extends Model
{
    protected $fillable = [
        'production_job_id',
        'machine_id',
        'assigned_user_id',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'production_job_id' => 'integer',
            'machine_id' => 'integer',
            'assigned_user_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function productionJob(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * Find active schedules overlapping the requested machine or assigned operator window.
     *
     * @return Collection<int, JobSchedule>
     */
    public static function findConflicts(
        int $machineId,
        DateTimeInterface $startsAt,
        DateTimeInterface $endsAt,
        ?int $assignedUserId = null,
        ?int $ignoreScheduleId = null,
    ): Collection {
        $query = self::query()
            ->with(['productionJob', 'machine', 'assignedUser'])
            ->whereHas('productionJob', function ($jobQuery): void {
                $jobQuery->where('state', '!=', ProductionJob::STATE_CANCELLED);
            })
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->where(function ($scope) use ($machineId, $assignedUserId): void {
                $scope->where('machine_id', $machineId);
                if ($assignedUserId !== null) {
                    $scope->orWhere('assigned_user_id', $assignedUserId);
                }
            });

        if ($ignoreScheduleId !== null) {
            $query->where('id', '!=', $ignoreScheduleId);
        }

        return $query->orderBy('starts_at')->get();
    }

    /**
     * Check whether this schedule instance conflicts with any other active schedule.
     */
    public function conflicts(?int $ignoreScheduleId = null): bool
    {
        if ($this->starts_at === null || $this->ends_at === null || $this->machine_id === null) {
            return false;
        }

        return self::findConflicts(
            machineId: $this->machine_id,
            startsAt: $this->starts_at,
            endsAt: $this->ends_at,
            assignedUserId: $this->assigned_user_id,
            ignoreScheduleId: $ignoreScheduleId ?? ($this->exists ? $this->id : null),
        )->isNotEmpty();
    }
}
