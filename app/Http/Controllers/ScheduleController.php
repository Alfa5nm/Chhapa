<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdvanceProductionJobRequest;
use App\Http\Requests\StoreJobScheduleRequest;
use App\Models\JobSchedule;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionJob;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\SchedulingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ScheduleController
{
    public function __construct(private readonly SchedulingService $schedulingService)
    {
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ProductionJob::class);

        $business = $request->user()->managedBusiness;

        $orderItems = OrderItem::with([
            'order.customer',
            'variant.product',
            'latestArtworkVersion.latestCheck',
            'proofApprovals',
        ])
            ->whereHas('order', fn ($query) => $query->where('printing_business_id', $business->id)
                ->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED]))
            ->orderByDesc('id')
            ->get();

        // Wait for every item in the order, just like the release check.
        $blockedOrders = $orderItems->reject(fn (OrderItem $item) => $item->hasApprovedLatestArtwork())
            ->pluck('order_id');
        $eligibleOrderItems = $orderItems->whereNotIn('order_id', $blockedOrders)->values();
        $blockedOrderItems = $orderItems->whereIn('order_id', $blockedOrders)->values();

        $machines = $business->machines()
            ->with(['capabilities', 'downtimes'])
            ->get();

        $workflowTemplates = $business->workflowTemplates()
            ->with('product')->whereNotNull('product_id')->where('is_active', true)
            ->get();

        $operators = $business->users()
            ->whereIn('role', [User::ROLE_PRODUCTION_STAFF, User::ROLE_BUSINESS_ADMIN])
            ->orderBy('name')
            ->get();

        $materials = $business->materials()
            ->with(['movements', 'reservations'])
            ->get();

        $jobs = $business->productionJobs()
            ->with([
                'orderItem.order.customer',
                'orderItem.variant.product',
                'workflowTemplate',
                'schedule.machine',
                'schedule.assignedUser',
                'materialReservations.material',
            ])
            ->get();

        $schedules = JobSchedule::with(['productionJob.orderItem.variant.product', 'machine', 'assignedUser'])
            ->whereHas('machine', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderBy('starts_at')
            ->get();

        return view('scheduling.board', [
            'business' => $business,
            'eligibleOrderItems' => $eligibleOrderItems,
            'blockedOrderItems' => $blockedOrderItems,
            'machines' => $machines,
            'workflowTemplates' => $workflowTemplates,
            'operators' => $operators,
            'materials' => $materials,
            'jobs' => $jobs,
            'schedules' => $schedules,
        ]);
    }

    public function store(StoreJobScheduleRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $business = $user->managedBusiness;
        $data = $request->validated();

        $orderItem = OrderItem::with(['order', 'variant.product'])->findOrFail((int) $data['order_item_id']);
        if ($orderItem->order === null || !$user->belongsToBusiness($orderItem->order->printing_business_id)) {
            abort(403);
        }

        $workflowTemplate = WorkflowTemplate::findOrFail((int) $data['workflow_template_id']);
        $machine = Machine::findOrFail((int) $data['machine_id']);
        $assignedUser = !empty($data['assigned_user_id'])
            ? User::findOrFail((int) $data['assigned_user_id'])
            : null;

        $materialRequirements = [];
        foreach ((array) ($data['materials'] ?? []) as $row) {
            if (!empty($row['material_id']) && !empty($row['quantity'])) {
                $materialRequirements[] = [
                    'material_id' => (int) $row['material_id'],
                    'quantity' => (float) $row['quantity'],
                ];
            }
        }

        $job = $this->schedulingService->scheduleOrderItem(
            business: $business,
            actor: $user,
            orderItem: $orderItem,
            workflowTemplate: $workflowTemplate,
            machine: $machine,
            startsAt: Carbon::parse($data['starts_at']),
            endsAt: Carbon::parse($data['ends_at']),
            quantity: isset($data['quantity']) ? (int) $data['quantity'] : null,
            assignedUser: $assignedUser,
            materialRequirements: $materialRequirements,
            notes: $data['notes'] ?? null,
            allowLate: $request->boolean('allow_late'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Scheduled production job #'.$job->id.'.',
                'job' => $job,
            ], 201);
        }

        return to_route('scheduling.index')
            ->with('success', 'Released & scheduled Production Job #'.$job->id.' on '.$machine->name.'.');
    }

    public function advance(AdvanceProductionJobRequest $request, ProductionJob $job): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $job);

        $updated = $this->schedulingService->advanceJob($job, (string) $request->validated('state'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Updated job #'.$updated->id.' to '.$updated->state.'.',
                'state' => $updated->state,
            ]);
        }

        return to_route('scheduling.index')
            ->with('success', 'Updated Production Job #'.$updated->id.' to '.str_replace('_', ' ', $updated->state).'.');
    }

    public function cancel(Request $request, ProductionJob $job): RedirectResponse|JsonResponse
    {
        Gate::authorize('cancel', $job);

        $cancelled = $this->schedulingService->cancelJob($job);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Cancelled job #'.$cancelled->id.' and released active reservations.',
                'state' => $cancelled->state,
            ]);
        }

        return to_route('scheduling.index')
            ->with('success', 'Cancelled Production Job #'.$cancelled->id.' and released any active material reservations.');
    }
}
