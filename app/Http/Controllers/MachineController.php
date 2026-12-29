<?php

namespace App\Http\Controllers;

use App\Http\Requests\MachineRequest;
use App\Models\Machine;
use App\Models\JobSchedule;
use App\Models\ProductionJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\PrintingCapability;
use Illuminate\Http\Request;

class MachineController
{
    private function machines(Request $request)
    {
        return $request->user()->managedBusiness->machines()->with([
            'downtimes',
            'schedules' => fn ($query) => $query->where('ends_at', '>', now())
                ->whereHas('productionJob', fn ($job) => $job->where('state', '!=', ProductionJob::STATE_CANCELLED)),
        ])->get();
    }

    public function index(Request $request)
    {
        return view('equipment.machines', [
            'machines' => $this->machines($request)->load('capabilities'),
            'methods' => PrintingCapability::methods(),
        ]);
    }

    public function availability(Request $request)
    {
        $machines = $this->machines($request);

        return view('equipment.availability', compact('machines'));
    }

    public function store(MachineRequest $request)
    {
        Machine::create($request->validated() + [
            'printing_business_id' => $request->user()->managed_business_id, 'status' => 'active',
        ]);

        return to_route('machines.index')->with('success', 'Machine registered.');
    }

    public function status(MachineRequest $request, Machine $machine)
    {
        $machine->update($request->validated());

        return back()->with('success', 'Machine status updated.');
    }

    public function capability(MachineRequest $request, Machine $machine)
    {
        $machine->capabilities()->updateOrCreate(['method' => $request->validated('method')], $request->validated());

        return back()->with('success', 'Print limits saved.');
    }

    public function maintenance(MachineRequest $request, Machine $machine, ?int $window = null)
    {
        $data = $request->validated();
        $zone = $data['timezone'] ?? config('app.timezone');
        $start = CarbonImmutable::parse($data['starts_at'], $zone)->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($data['ends_at'], $zone)->setTimezone(config('app.timezone'));

        DB::transaction(function () use ($machine, $window, $data, $start, $end) {
            Machine::lockForUpdate()->findOrFail($machine->id);
            $entry = $window ? $this->upcoming($machine, $window) : $machine->downtimes()->make();
            if ($window && $start <= now()) {
                throw ValidationException::withMessages(['starts_at' => 'Choose a future start for rescheduling.']);
            }
            $overlap = $machine->downtimes()->when($window, fn ($q) => $q->whereKeyNot($window))
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
            if ($overlap || JobSchedule::findConflicts($machine->id, $start, $end)->isNotEmpty()) {
                throw ValidationException::withMessages(['starts_at' => 'This time overlaps maintenance or a scheduled job.']);
            }
            $entry->fill(['starts_at' => $start, 'ends_at' => $end, 'reason' => $data['reason']])->save();
        });

        return back()->with('success', $window ? 'Maintenance updated.' : 'Maintenance scheduled.');
    }

    public function cancel(Machine $machine, int $window)
    {
        DB::transaction(fn () => $this->upcoming($machine, $window)->delete());

        return back()->with('success', 'Maintenance cancelled.');
    }

    private function upcoming(Machine $machine, int $window)
    {
        $entry = $machine->downtimes()->lockForUpdate()->findOrFail($window);
        if ($entry->starts_at <= now()) {
            throw ValidationException::withMessages(['starts_at' => 'Only upcoming maintenance can be changed.']);
        }

        return $entry;
    }
}
