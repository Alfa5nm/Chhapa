<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Machine extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_INACTIVE = 'inactive';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        'offline',
        self::STATUS_MAINTENANCE,
        self::STATUS_INACTIVE,
    ];

    protected $fillable = [
        'printing_business_id',
        'name',
        'code',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'printing_business_id' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function capabilities(): HasMany
    {
        return $this->hasMany(PrintingCapability::class);
    }

    public function downtimes(): HasMany
    {
        return $this->hasMany(MachineDowntime::class)->orderBy('starts_at');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(JobSchedule::class)->orderBy('starts_at');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function currentStatus(): string
    {
        if (! $this->isActive()) {
            return ucfirst($this->status).' (manual)';
        }

        $now = now();
        foreach ($this->downtimes as $window) {
            if ($window->starts_at <= $now && $now < $window->ends_at) {
                return 'Scheduled maintenance';
            }
        }

        return 'Active';
    }

    public function maintenanceWeek(): array
    {
        $today = CarbonImmutable::today('Asia/Dhaka');
        $week = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $today->addDays($i);
            $week[$day->format('D d M')] = $this->downtimes->contains(
                fn ($window) => $window->overlaps($day, $day->addDay())
            );
        }

        return $week;
    }

    public function nextOpening(): ?CarbonImmutable
    {
        if (! $this->isActive()) {
            return null;
        }

        $opening = CarbonImmutable::now();
        $windows = $this->downtimes->toBase()->concat($this->schedules)->sortBy('starts_at');
        foreach ($windows as $window) {
            if ($window->starts_at > $opening) {
                break;
            }
            if ($window->ends_at > $opening) {
                $opening = $window->ends_at->toImmutable();
            }
        }

        return $opening;
    }

    public function supports(string $method, ?float $widthMm = null, ?float $heightMm = null): bool
    {
        $this->loadMissing('capabilities');

        return $this->capabilities->contains(
            fn (PrintingCapability $capability): bool => $capability->supports($method, $widthMm, $heightMm)
        );
    }

    public function availableAt(DateTimeInterface $start, DateTimeInterface $end): bool
    {
        return $this->isActive() && $start < $end && ! $this->overlappingDowntime($start, $end);
    }

    public function overlappingDowntime(DateTimeInterface $startsAt, DateTimeInterface $endsAt): ?MachineDowntime
    {
        $startsAt = CarbonImmutable::instance($startsAt)->setTimezone(config('app.timezone'));
        $endsAt = CarbonImmutable::instance($endsAt)->setTimezone(config('app.timezone'));

        return $this->downtimes()
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->first();
    }
}
