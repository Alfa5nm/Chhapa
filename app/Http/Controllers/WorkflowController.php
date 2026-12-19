<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkflowRequest;
use App\Models\WorkflowTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkflowController
{
    public function index(Request $request)
    {
        $business = $request->user()->managedBusiness;

        return view('equipment.workflows', [
            'products' => $business->products()->with('variants')->get(),
            'workflows' => WorkflowTemplate::where('printing_business_id', $business->id)
                ->with(['product', 'steps'])->get(),
        ]);
    }

    public function save(WorkflowRequest $request, ?WorkflowTemplate $workflow = null)
    {
        DB::transaction(function () use ($request, $workflow) {
            $template = $workflow
                ? WorkflowTemplate::lockForUpdate()->findOrFail($workflow->id)
                : new WorkflowTemplate(['printing_business_id' => $request->user()->managed_business_id]);
            $template->fill($request->safe()->only(['product_id', 'name', 'printing_method']))->save();
            $template->syncSteps($request->validated('steps'));
        });

        return to_route('workflows.index')->with('success', 'Workflow saved.');
    }
}
