<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\JobProgress;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\Order;
use App\Models\ProductionJob;
use App\Models\QualityCheck;
use App\Models\ReprintJob;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionExecutionService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly SchedulingService $schedulingService,
    ) {
    }

    public function recordStepProgress(
        ProductionJob $job,
        WorkflowStep $step,
        User $actor,
        string $state,
        int $completedQuantity,
        ?string $notes = null,
    ): JobProgress {
        if (!in_array($state, JobProgress::STATES, true)) {
            throw ValidationException::withMessages(['state' => 'Unsupported progress state.']);
        }

        return DB::transaction(function () use ($job, $step, $actor, $state, $completedQuantity, $notes): JobProgress {
            $lockedJob = ProductionJob::lockForUpdate()->findOrFail($job->id);

            if ($lockedJob->isCancelled() || $lockedJob->isCompleted()) {
                throw ValidationException::withMessages([
                    'workflow_step_id' => sprintf(
                        'Cannot record step progress for job #%d while its state is %s.',
                        $lockedJob->id,
                        $lockedJob->state
                    ),
                ]);
            }

            if ($step->workflow_template_id !== $lockedJob->workflow_template_id) {
                throw ValidationException::withMessages([
                    'workflow_step_id' => 'Selected step does not belong to this job\'s workflow template.',
                ]);
            }

            if ($completedQuantity < 0 || $completedQuantity > $lockedJob->quantity) {
                throw ValidationException::withMessages([
                    'completed_quantity' => sprintf(
                        'Completed quantity must be between 0 and %d.',
                        $lockedJob->quantity
                    ),
                ]);
            }

            $completedStepIds = $lockedJob->completedStepIds();
            if (in_array($step->id, $completedStepIds, true)) {
                throw ValidationException::withMessages([
                    'workflow_step_id' => sprintf('Step "%s" is already marked completed for this job.', $step->name),
                ]);
            }

            if (!$step->canStart($completedStepIds)) {
                throw ValidationException::withMessages([
                    'workflow_step_id' => sprintf(
                        'Complete earlier required workflow steps before recording "%s".',
                        $step->name
                    ),
                ]);
            }

            if ($lockedJob->state === ProductionJob::STATE_PENDING || $lockedJob->state === ProductionJob::STATE_SCHEDULED) {
                $lockedJob->state = ProductionJob::STATE_IN_PROGRESS;
                $lockedJob->save();
            }

            return $lockedJob->progressRecords()->create([
                'workflow_step_id' => $step->id,
                'user_id' => $actor->id,
                'state' => $state,
                'completed_quantity' => $completedQuantity,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'recorded_at' => now(),
            ]);
        }, 3);
    }

    /**
     * Record actual material consumption once per production job.
     *
     * @param  list<array{material_id: int, quantity: float|int|string}>  $manualUsages
     * @return list<InventoryMovement>
     */
    public function consumeJobMaterials(
        ProductionJob $job,
        User $actor,
        array $manualUsages = [],
        ?string $notes = null,
    ): array {
        return DB::transaction(function () use ($job, $actor, $manualUsages, $notes): array {
            $lockedJob = ProductionJob::lockForUpdate()->findOrFail($job->id);

            if ($lockedJob->isCancelled()) {
                throw ValidationException::withMessages([
                    'job' => 'Cannot record material consumption for a cancelled job.',
                ]);
            }

            if ($lockedJob->hasRecordedConsumption()) {
                throw ValidationException::withMessages([
                    'job' => sprintf('Material consumption has already been recorded for job #%d.', $lockedJob->id),
                ]);
            }

            $movements = [];

            $activeReservations = MaterialReservation::where('production_job_id', $lockedJob->id)
                ->where('status', MaterialReservation::STATUS_ACTIVE)
                ->orderBy('id')
                ->get();

            foreach ($activeReservations as $reservation) {
                $reason = $notes !== null && trim($notes) !== ''
                    ? trim($notes).' (Job #'.$lockedJob->id.')'
                    : 'Production consumption for Job #'.$lockedJob->id;
                $movements[] = $this->inventoryService->consumeReservation($reservation, $actor, $reason);
            }

            $aggregated = [];
            foreach ($manualUsages as $row) {
                $matId = (int) ($row['material_id'] ?? 0);
                $qty = round((float) ($row['quantity'] ?? 0), 3);
                if ($matId > 0 && $qty > 0) {
                    $aggregated[$matId] = ($aggregated[$matId] ?? 0.0) + $qty;
                }
            }

            ksort($aggregated);
            foreach ($aggregated as $materialId => $qty) {
                $material = Material::findOrFail($materialId);
                if ($material->printing_business_id !== $lockedJob->printing_business_id) {
                    throw ValidationException::withMessages([
                        'materials' => sprintf('Material "%s" does not belong to your printing business.', $material->name),
                    ]);
                }

                $reason = $notes !== null && trim($notes) !== ''
                    ? trim($notes).' (Job #'.$lockedJob->id.')'
                    : 'Actual production usage for Job #'.$lockedJob->id;

                $movements[] = $this->inventoryService->postMovement(
                    material: $material,
                    actor: $actor,
                    type: InventoryMovement::TYPE_USAGE,
                    quantity: $qty,
                    reason: $reason,
                    productionJobId: $lockedJob->id,
                );
            }

            if ($movements === []) {
                throw ValidationException::withMessages([
                    'materials' => 'No active reservations or material quantities were provided to record consumption.',
                ]);
            }

            $lockedJob->material_consumed_at = now();
            $lockedJob->material_consumed_by_id = $actor->id;
            $lockedJob->save();

            return $movements;
        }, 3);
    }

    public function recordQualityInspection(
        ProductionJob $job,
        User $inspector,
        int $acceptedQty,
        int $rejectedQty,
        ?string $notes = null,
        ?string $reprintReason = null,
    ): QualityCheck {
        return DB::transaction(function () use (
            $job,
            $inspector,
            $acceptedQty,
            $rejectedQty,
            $notes,
            $reprintReason,
        ): QualityCheck {
            $lockedJob = ProductionJob::lockForUpdate()->with(['orderItem.order', 'reprintRecord.qualityCheck'])->findOrFail($job->id);

            if (!$lockedJob->isCompleted()) {
                throw ValidationException::withMessages([
                    'job' => sprintf(
                        'Job #%d must be marked completed before recording quality inspection.',
                        $lockedJob->id
                    ),
                ]);
            }

            if ($acceptedQty < 0 || $rejectedQty < 0 || ($acceptedQty + $rejectedQty) <= 0) {
                throw ValidationException::withMessages([
                    'accepted_qty' => 'Inspect at least 1 unit across accepted and rejected quantities.',
                ]);
            }

            if (($acceptedQty + $rejectedQty) > $lockedJob->quantity) {
                throw ValidationException::withMessages([
                    'accepted_qty' => sprintf(
                        'Accepted (%d) + rejected (%d) cannot exceed job quantity (%d).',
                        $acceptedQty,
                        $rejectedQty,
                        $lockedJob->quantity
                    ),
                ]);
            }

            if ($rejectedQty > 0 && trim((string) $reprintReason) === '' && trim((string) $notes) === '') {
                throw ValidationException::withMessages([
                    'reprint_reason' => 'Provide a defect / reprint reason when units are rejected.',
                ]);
            }

            $resolution = $rejectedQty > 0
                ? QualityCheck::RESOLUTION_REPRINT_REQUIRED
                : QualityCheck::RESOLUTION_PASSED;

            $check = $lockedJob->qualityChecks()->create([
                'user_id' => $inspector->id,
                'accepted_qty' => $acceptedQty,
                'rejected_qty' => $rejectedQty,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'resolution_state' => $resolution,
                'inspected_at' => now(),
            ]);

            if ($rejectedQty > 0) {
                $reason = trim((string) ($reprintReason ?: $notes));
                $reprintJob = ProductionJob::create([
                    'printing_business_id' => $lockedJob->printing_business_id,
                    'order_item_id' => $lockedJob->order_item_id,
                    'workflow_template_id' => $lockedJob->workflow_template_id,
                    'quantity' => $rejectedQty,
                    'state' => ProductionJob::STATE_PENDING,
                    'notes' => 'Reprint for Job #'.$lockedJob->id.': '.$reason,
                ]);

                ReprintJob::create([
                    'quality_check_id' => $check->id,
                    'original_job_id' => $lockedJob->id,
                    'production_job_id' => $reprintJob->id,
                    'reason' => $reason,
                ]);
            } else {
                // If this job itself is a corrective reprint, resolve its parent check once all reprints finish cleanly.
                if ($lockedJob->reprintRecord !== null) {
                    $parentCheck = QualityCheck::lockForUpdate()->find($lockedJob->reprintRecord->quality_check_id);
                    if ($parentCheck !== null && $parentCheck->resolution_state === QualityCheck::RESOLUTION_REPRINT_REQUIRED) {
                        $parentCheck->update(['resolution_state' => QualityCheck::RESOLUTION_RESOLVED]);
                    }
                }
            }

            $this->syncOrderCompletion($lockedJob->orderItem?->order);

            return $check->load(['reprintJobs.productionJob', 'inspector']);
        }, 3);
    }

    public function waiveQualityRejection(
        QualityCheck $check,
        User $manager,
        string $waiverNotes,
    ): QualityCheck {
        $trimmed = trim($waiverNotes);
        if ($trimmed === '') {
            throw ValidationException::withMessages(['waiver_notes' => 'Waiver justification notes are required.']);
        }

        return DB::transaction(function () use ($check, $manager, $trimmed): QualityCheck {
            $lockedCheck = QualityCheck::lockForUpdate()->with(['productionJob.orderItem.order', 'reprintJobs.productionJob'])->findOrFail($check->id);

            if ($lockedCheck->resolution_state !== QualityCheck::RESOLUTION_REPRINT_REQUIRED) {
                throw ValidationException::withMessages([
                    'quality_check' => 'Only unresolved rejections awaiting reprint can be waived.',
                ]);
            }

            $lockedCheck->update([
                'resolution_state' => QualityCheck::RESOLUTION_WAIVED,
                'waived_by_id' => $manager->id,
                'waived_at' => now(),
                'waiver_notes' => $trimmed,
            ]);

            foreach ($lockedCheck->reprintJobs as $reprint) {
                $childJob = $reprint->productionJob;
                if ($childJob !== null && !$childJob->isCompleted() && !$childJob->isCancelled()) {
                    $this->schedulingService->cancelJob($childJob);
                }
            }

            $this->syncOrderCompletion($lockedCheck->productionJob?->orderItem?->order);

            return $lockedCheck->fresh(['waiverManager', 'reprintJobs.productionJob']);
        }, 3);
    }

    private function syncOrderCompletion(?Order $order): void
    {
        if ($order === null) {
            return;
        }

        $order->loadMissing('items.productionJobs');
        if ($order->items->isEmpty()) {
            return;
        }

        foreach ($order->items as $item) {
            if ($item->hasUnresolvedQualityRejections()) {
                if ($order->status === Order::STATUS_COMPLETED) {
                    $order->update(['status' => Order::STATUS_IN_PRODUCTION]);
                }

                return;
            }

            $hasOpenJobs = $item->productionJobs
                ->whereNotIn('state', [ProductionJob::STATE_COMPLETED, ProductionJob::STATE_CANCELLED])
                ->isNotEmpty();

            if ($hasOpenJobs || $item->acceptedProducedQuantity() < $item->quantity) {
                return;
            }
        }

        $order->update(['status' => Order::STATUS_COMPLETED]);
    }
}
