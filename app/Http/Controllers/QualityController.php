<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreQualityCheckRequest;
use App\Http\Requests\WaiveQualityCheckRequest;
use App\Models\ProductionJob;
use App\Models\QualityCheck;
use App\Models\User;
use App\Services\ProductionExecutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QualityController
{
    public function __construct(private readonly ProductionExecutionService $executionService)
    {
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', QualityCheck::class);

        $user = $request->user();
        $business = $user->managedBusiness;

        $jobs = $business->productionJobs()
            ->where('state', ProductionJob::STATE_COMPLETED)
            ->with([
                'orderItem.order.customer',
                'orderItem.variant.product',
                'workflowTemplate',
                'qualityChecks.inspector',
                'qualityChecks.waiverManager',
                'qualityChecks.reprintJobs.productionJob',
                'reprintRecord.originalJob',
            ])
            ->get();

        return view('quality.inspection', [
            'business' => $business,
            'jobs' => $jobs,
            'canInspect' => $user->hasRole(User::ROLE_QUALITY_FULFILLMENT, User::ROLE_BUSINESS_ADMIN),
            'canWaive' => $user->isBusinessAdmin(),
        ]);
    }

    public function store(StoreQualityCheckRequest $request, ProductionJob $job): RedirectResponse
    {
        Gate::authorize('inspect', [QualityCheck::class, $job]);

        $data = $request->validated();

        $check = $this->executionService->recordQualityInspection(
            job: $job,
            inspector: $request->user(),
            acceptedQty: (int) $data['accepted_qty'],
            rejectedQty: (int) $data['rejected_qty'],
            notes: $data['notes'] ?? null,
            reprintReason: $data['reprint_reason'] ?? null,
        );

        $message = $check->rejected_qty > 0
            ? 'Recorded inspection for Job #'.$job->id.' ('.$check->rejected_qty.' rejected — linked Reprint Job #'.$check->reprintJobs->first()?->production_job_id.' created).'
            : 'Recorded passing inspection for Job #'.$job->id.' ('.$check->accepted_qty.' accepted).';

        return to_route('quality.index')->with('success', $message);
    }

    public function waive(WaiveQualityCheckRequest $request, QualityCheck $qualityCheck): RedirectResponse
    {
        Gate::authorize('waive', $qualityCheck);

        $this->executionService->waiveQualityRejection(
            check: $qualityCheck,
            manager: $request->user(),
            waiverNotes: (string) $request->validated('waiver_notes'),
        );

        return to_route('quality.index')
            ->with('success', 'Waived rejection on Quality Check #'.$qualityCheck->id.' for Job #'.$qualityCheck->production_job_id.'.');
    }
}
