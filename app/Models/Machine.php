<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class Machine extends Model
{
    protected $fillable = ['printing_business_id', 'name', 'status'];

    public function capabilities()
    {
        return $this->hasMany(PrintingCapability::class);
    }

    public function downtimes()
    {
        return $this->hasMany(MachineDowntime::class)->orderBy('starts_at');
    }

    public function availableAt(DateTimeInterface $start, DateTimeInterface $end): bool
    {
        $start = CarbonImmutable::instance($start)->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::instance($end)->setTimezone(config('app.timezone'));

        return $this->status === 'active' && $start < $end
            && $this->downtimes()->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)->doesntExist();
    }
}
