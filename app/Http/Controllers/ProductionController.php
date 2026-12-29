<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsumeJobMaterialsRequest;
use App\Http\Requests\StoreJobProgressRequest;
use App\Models\JobProgress;
use App\Models\ProductionJob;
use App\Models\WorkflowStep;
use App\Services\ProductionExecutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProductionController
{
    public function __construct(private readonly ProductionExecutionService $executionService)
    {
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ProductionJob::class);

        $business = $request->user()->managedBusiness;

        $jobs = $business->productionJobs()
            ->with([
                'orderItem.order.customer',
                'orderItem.variant.product',
                'workflowTemplate.steps',
                'schedule.machine',
                'schedule.assignedUser',
                'progressRecords.workflowStep',
                'progressRecords.recorder',
                'materialReservations.material',
                'consumptionMovements.material',
                'reprintRecord.originalJob',
                'consumedBy',
            ])
            ->get();

        $materials = $business->materials()->orderBy('name')->get();

        return view('production.progress', [
            'business' => $business,
            'jobs' => $jobs,
            'materials' => $materials,
            'progressStates' => JobProgress::STATES,
        ]);
    }

    public function recordProgress(StoreJobProgressRequest $request, ProductionJob $job): RedirectResponse
    {
        Gate::authorize('recordProgress', $job);

        $data = $request->validated();
        $step = WorkflowStep::findOrFail((int) $data['workflow_step_id']);

        $progress = $this->executionService->recordStepProgress(
            job: $job,
            step: $step,
            actor: $request->user(),
            state: $data['state'],
            completedQuantity: (int) $data['completed_quantity'],
            notes: $data['notes'] ?? null,
        );

        return to_route('production.index')
            ->with('success', 'Recorded "'.$progress->workflowStep->name.'" ('.$progress->state.') for Job #'.$job->id.'.');
    }

    public function consume(ConsumeJobMaterialsRequest $request, ProductionJob $job): RedirectResponse
    {
        Gate::authorize('consumeMaterials', $job);

        $data = $request->validated();
        $manualUsages = [];
        foreach ((array) ($data['materials'] ?? []) as $row) {
            if (!empty($row['material_id']) && !empty($row['quantity'])) {
                $manualUsages[] = [
                    'material_id' => (int) $row['material_id'],
                    'quantity' => (float) $row['quantity'],
                ];
            }
        }

        $movements = $this->executionService->consumeJobMaterials(
            job: $job,
            actor: $request->user(),
            manualUsages: $manualUsages,
            notes: $data['notes'] ?? null,
        );

        return to_route('production.index')
            ->with('success', 'Recorded '.count($movements).' material consumption movement(s) for Job #'.$job->id.'.');
    }
}
