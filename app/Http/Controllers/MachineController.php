<?php

namespace App\Http\Controllers;

use App\Http\Requests\MachineRequest;
use App\Models\Machine;
use App\Models\PrintingCapability;
use Illuminate\Http\Request;

class MachineController
{
    public function index(Request $request)
    {
        return view('equipment.machines', [
            'machines' => Machine::where('printing_business_id', $request->user()->managed_business_id)
                ->with(['capabilities', 'downtimes'])->get(),
            'methods' => PrintingCapability::methods(),
        ]);
    }

    public function availability(Request $request)
    {
        $machines = $request->user()->managedBusiness->machines()->with('downtimes')->get();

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

    public function maintenance(MachineRequest $request, Machine $machine)
    {
        $machine->downtimes()->create($request->validated());

        return back()->with('success', 'Maintenance scheduled.');
    }
}
