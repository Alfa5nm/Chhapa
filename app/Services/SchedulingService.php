<?php

namespace App\Services;

use App\Models\JobSchedule;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductionJob;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchedulingService
{
    public function __construct(private readonly InventoryService $inventoryService)
    {
    }

    /**
     * Atomically validate all F13 production constraints, create a ProductionJob + JobSchedule,
     * and reserve required materials via Member 1's InventoryService.
     *
     * @param  list<array{material_id: int, quantity: float|int|string}>  $materialRequirements
     */
    public function scheduleOrderItem(
        PrintingBusiness $business,
        User $actor,
        OrderItem $orderItem,
        WorkflowTemplate $workflowTemplate,
        Machine $machine,
        DateTimeInterface $startsAt,
        DateTimeInterface $endsAt,
        ?int $quantity = null,
        ?User $assignedUser = null,
        array $materialRequirements = [],
        ?string $notes = null,
        bool $allowLate = false,
    ): ProductionJob {
        $start = Carbon::instance($startsAt);
        $end = Carbon::instance($endsAt);

        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages([
                'ends_at' => 'Schedule end time must be after the start time.',
            ]);
        }

        return DB::transaction(function () use (
            $business,
            $actor,
            $orderItem,
            $workflowTemplate,
            $machine,
            $start,
            $end,
            $quantity,
            $assignedUser,
            $materialRequirements,
            $notes,
            $allowLate,
        ): ProductionJob {
            // Lock target machine row so concurrent schedulers serialize cleanly.
            $lockedMachine = Machine::lockForUpdate()->findOrFail($machine->id);

            $orderItem->loadMissing(['order', 'variant.product']);
            $order = $orderItem->order;

            // 1. OrderItem tenant isolation + proof/preflight gate (F06 + F07)
            if ($order === null || $order->printing_business_id !== $business->id) {
                throw ValidationException::withMessages([
                    'order_item_id' => 'This order item does not belong to your printing business.',
                ]);
            }

            if (!$orderItem->isReadyForProduction()) {
                throw ValidationException::withMessages([
                    'order_item_id' => sprintf(
                        'Order item #%d cannot be scheduled: latest artwork version must pass preflight and have an active customer proof approval.',
                        $orderItem->id
                    ),
                ]);
            }

            $jobQuantity = $quantity !== null ? $quantity : (int) $orderItem->quantity;
            if ($jobQuantity <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Production job quantity must be greater than zero.',
                ]);
            }

            // 2. Workflow template business isolation + product and method match (F11)
            if ($workflowTemplate->printing_business_id !== $business->id) {
                throw ValidationException::withMessages([
                    'workflow_template_id' => 'Selected workflow template does not belong to your printing business.',
                ]);
            }

            if (!$workflowTemplate->is_active) {
                throw ValidationException::withMessages([
                    'workflow_template_id' => 'Selected workflow template is inactive.',
                ]);
            }

            if (!$workflowTemplate->matchesOrderItem($orderItem)) {
                throw ValidationException::withMessages([
                    'workflow_template_id' => sprintf(
                        'Workflow template "%s" (%s) does not match order item method "%s".',
                        $workflowTemplate->name,
                        $workflowTemplate->printing_method,
                        (string) ($orderItem->variant?->method ?? 'unknown')
                    ),
                ]);
            }

            // 3. Machine ownership, active status, and PrintingCapability match (F12)
            if ($lockedMachine->printing_business_id !== $business->id) {
                throw ValidationException::withMessages([
                    'machine_id' => 'Selected machine does not belong to your printing business.',
                ]);
            }

            if (!$lockedMachine->isActive()) {
                throw ValidationException::withMessages([
                    'machine_id' => sprintf(
                        'Machine "%s" is not active (current status: %s).',
                        $lockedMachine->name,
                        $lockedMachine->status
                    ),
                ]);
            }

            $method = (string) ($orderItem->variant?->method ?? '');
            $dimensions = $orderItem->printableDimensionsMm();
            $widthMm = $dimensions[0] ?? null;
            $heightMm = $dimensions[1] ?? null;

            if (!$lockedMachine->supports($method, $widthMm, $heightMm)) {
                $sizeLabel = ($widthMm !== null && $heightMm !== null)
                    ? sprintf('%.0f × %.0f mm', $widthMm, $heightMm)
                    : 'unspecified size';

                throw ValidationException::withMessages([
                    'machine_id' => sprintf(
                        'Machine "%s" does not support method "%s" at %s.',
                        $lockedMachine->name,
                        $method,
                        $sizeLabel
                    ),
                ]);
            }

            // 4. Optional operator tenant & role validation
            if ($assignedUser !== null) {
                if (
                    !$assignedUser->belongsToBusiness($business->id)
                    || !$assignedUser->hasRole(User::ROLE_PRODUCTION_STAFF, User::ROLE_BUSINESS_ADMIN)
                ) {
                    throw ValidationException::withMessages([
                        'assigned_user_id' => 'Assigned operator must be production staff or admin belonging to your business.',
                    ]);
                }
            }

            // 5. MachineDowntime exclusion
            $downtime = $lockedMachine->overlappingDowntime($start, $end);
            if ($downtime !== null) {
                throw ValidationException::withMessages([
                    'starts_at' => sprintf(
                        'Machine "%s" is unavailable due to maintenance/downtime (%s) from %s to %s.',
                        $lockedMachine->name,
                        $downtime->reason,
                        $downtime->starts_at?->format('Y-m-d H:i'),
                        $downtime->ends_at?->format('Y-m-d H:i'),
                    ),
                ]);
            }

            // 6. Overlapping JobSchedule conflict detection (machine + assigned operator)
            $conflicts = JobSchedule::findConflicts(
                machineId: $lockedMachine->id,
                startsAt: $start,
                endsAt: $end,
                assignedUserId: $assignedUser?->id,
            );

            if ($conflicts->isNotEmpty()) {
                $first = $conflicts->first();
                $reason = $first->machine_id === $lockedMachine->id
                    ? sprintf(
                        'Machine "%s" is already booked for Job #%d from %s to %s.',
                        $lockedMachine->name,
                        $first->production_job_id,
                        $first->starts_at?->format('Y-m-d H:i'),
                        $first->ends_at?->format('Y-m-d H:i'),
                    )
                    : sprintf(
                        'Operator %s is already assigned to Job #%d from %s to %s.',
                        $first->assignedUser?->name ?? '#'.$first->assigned_user_id,
                        $first->production_job_id,
                        $first->starts_at?->format('Y-m-d H:i'),
                        $first->ends_at?->format('Y-m-d H:i'),
                    );

                throw ValidationException::withMessages(['starts_at' => $reason]);
            }

            // 7. Due-date check against OrderItem::due_date / Order::due_date
            $dueDate = $orderItem->due_date ?? $order->due_date;
            if ($dueDate !== null && $end->greaterThan($dueDate) && !$allowLate) {
                throw ValidationException::withMessages([
                    'ends_at' => sprintf(
                        'Scheduled end time (%s) exceeds the order due date (%s). Adjust the slot or confirm a late schedule override.',
                        $end->format('Y-m-d H:i'),
                        $dueDate->format('Y-m-d H:i'),
                    ),
                ]);
            }

            // 8. Persist ProductionJob & JobSchedule
            $job = ProductionJob::create([
                'printing_business_id' => $business->id,
                'order_item_id' => $orderItem->id,
                'workflow_template_id' => $workflowTemplate->id,
                'quantity' => $jobQuantity,
                'state' => ProductionJob::STATE_SCHEDULED,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $job->schedules()->create([
                'machine_id' => $lockedMachine->id,
                'assigned_user_id' => $assignedUser?->id,
                'starts_at' => $start,
                'ends_at' => $end,
            ]);

            // A manual quantity can raise the variant minimum without double-counting it.
            $quantities = [];
            foreach ($materialRequirements as $row) {
                $id = (int) $row['material_id'];
                $quantities[$id] = ($quantities[$id] ?? 0) + (float) $row['quantity'];
            }
            foreach ($orderItem->variant->materialRequirements as $rule) {
                $id = $rule->material_id;
                $quantities[$id] = max($quantities[$id] ?? 0, $rule->neededForQuantity($jobQuantity));
            }

            ksort($quantities);
            foreach ($quantities as $materialId => $reqQty) {
                $material = Material::findOrFail($materialId);
                if ($material->printing_business_id !== $business->id) {
                    throw ValidationException::withMessages([
                        'materials' => sprintf('Material "%s" does not belong to your printing business.', $material->name),
                    ]);
                }

                $this->inventoryService->reserveForJob(
                    material: $material,
                    actor: $actor,
                    quantity: $reqQty,
                    productionJobId: $job->id,
                    orderItem: $orderItem,
                );
            }

            if (in_array($order->status, [Order::STATUS_SUBMITTED, Order::STATUS_QUOTED, Order::STATUS_APPROVED], true)) {
                $order->update(['status' => Order::STATUS_IN_PRODUCTION]);
            }

            return $job->load(['orderItem.order', 'orderItem.variant.product', 'workflowTemplate', 'schedule.machine', 'schedule.assignedUser', 'materialReservations.material']);
        }, 3);
    }

    public function advanceJob(ProductionJob $job, string $targetState): ProductionJob
    {
        if ($targetState === ProductionJob::STATE_CANCELLED) {
            return $this->cancelJob($job);
        }

        return DB::transaction(function () use ($job, $targetState): ProductionJob {
            $locked = ProductionJob::lockForUpdate()->findOrFail($job->id);

            return $locked->advance($targetState);
        }, 3);
    }

    public function cancelJob(ProductionJob $job): ProductionJob
    {
        return DB::transaction(function () use ($job): ProductionJob {
            $locked = ProductionJob::lockForUpdate()->findOrFail($job->id);
            $locked->advance(ProductionJob::STATE_CANCELLED);

            $activeReservations = MaterialReservation::where('production_job_id', $locked->id)
                ->where('status', MaterialReservation::STATUS_ACTIVE)
                ->get();

            foreach ($activeReservations as $reservation) {
                $this->inventoryService->releaseReservation($reservation);
            }

            return $locked->fresh(['materialReservations.material', 'schedule.machine']);
        }, 3);
    }
}
