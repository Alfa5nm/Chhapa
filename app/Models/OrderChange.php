<?php

namespace App\Models;

use App\Notifications\OrderChangeStatusNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class OrderChange extends Model
{
    public const DECISION_PENDING = 'pending';
    public const DECISION_APPROVED = 'approved';
    public const DECISION_REJECTED = 'rejected';

    public const DECISIONS = [
        self::DECISION_PENDING,
        self::DECISION_APPROVED,
        self::DECISION_REJECTED,
    ];

    protected $fillable = [
        'order_id',
        'order_item_id',
        'requested_by_id',
        'proposed_change',
        'impact_summary',
        'decision',
        'decision_notes',
        'reviewed_by_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'order_item_id' => 'integer',
            'requested_by_id' => 'integer',
            'reviewed_by_id' => 'integer',
            'proposed_change' => 'array',
            'impact_summary' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function isPending(): bool
    {
        return $this->decision === self::DECISION_PENDING;
    }

    /**
     * Calculate downstream impact of a proposed change across proof, stock, schedule, and pricing.
     *
     * @param  array<string, mixed>  $proposed
     * @return array<string, mixed>
     */
    public static function assessImpact(Order $order, ?OrderItem $item, array $proposed): array
    {
        $impact = [
            'proof' => 'No proof impact.',
            'stock' => 'No material stock impact.',
            'schedule' => 'No production schedule conflict detected.',
            'pricing' => 'No indicative price change.',
        ];

        if ($item !== null) {
            $item->loadMissing(['variant.materialRequirements.material', 'materialReservations', 'productionJobs.schedules', 'proofApprovals']);

            // 1. Proof status impact
            $artworkChanging = isset($proposed['artwork_version_id']) || isset($proposed['design_project_id']);
            $hasActiveProof = $item->proofApprovals()
                ->where('decision', ProofApproval::DECISION_APPROVED)
                ->whereNull('invalidated_at')
                ->exists();

            if ($artworkChanging && $hasActiveProof) {
                $impact['proof'] = 'Active proof approval will be invalidated; prepress & customer re-approval required.';
            } elseif ($artworkChanging) {
                $impact['proof'] = 'Artwork reference updated; preflight & proof approval required before production.';
            } elseif ($hasActiveProof && isset($proposed['quantity'])) {
                $impact['proof'] = 'Approved proof remains valid for current artwork version.';
            }

            // 2. Material stock & reservation impact
            if (isset($proposed['quantity'])) {
                $newQty = (int) $proposed['quantity'];
                $deltaUnits = $newQty - $item->quantity;
                $rules = $item->variant?->materialRequirements ?? collect();
                $activeReserved = (float) $item->materialReservations
                    ->where('status', MaterialReservation::STATUS_ACTIVE)
                    ->sum('quantity');

                if ($rules->isNotEmpty() && $deltaUnits !== 0) {
                    $shortages = [];
                    $deltas = [];
                    foreach ($rules as $rule) {
                        $deltaMat = round($deltaUnits * $rule->quantity_per_unit, 3);
                        $available = $rule->material?->availableQuantity() ?? 0.0;
                        $deltas[] = sprintf(
                            '%s: %s%s %s',
                            $rule->material?->name ?? 'Material',
                            $deltaMat > 0 ? '+' : '',
                            rtrim(rtrim(number_format($deltaMat, 3, '.', ''), '0'), '.'),
                            $rule->material?->unit ?? ''
                        );
                        if ($deltaMat > 0 && $available + 0.0001 < $deltaMat) {
                            $shortages[] = $rule->material?->name ?? 'Material';
                        }
                    }

                    $impact['stock'] = 'Material delta: '.implode('; ', $deltas)
                        .($activeReserved > 0 ? sprintf(' (active reservations on item: %s).', rtrim(rtrim(number_format($activeReserved, 3, '.', ''), '0'), '.')) : '.')
                        .($shortages !== [] ? ' Insufficient available stock for: '.implode(', ', $shortages).'.' : '');
                } elseif ($activeReserved > 0) {
                    $impact['stock'] = 'Active material reservations exist; verify reserved quantities after approval.';
                }

                // 4. Pricing impact
                if ($item->unit_price_snapshot !== null) {
                    $oldTotal = round($item->quantity * (float) $item->unit_price_snapshot, 2);
                    $newTotal = round($newQty * (float) $item->unit_price_snapshot, 2);
                    $diff = round($newTotal - $oldTotal, 2);
                    $impact['pricing'] = sprintf(
                        'Indicative line total: ৳%s → ৳%s (%s৳%s).',
                        number_format($oldTotal, 2),
                        number_format($newTotal, 2),
                        $diff >= 0 ? '+' : '-',
                        number_format(abs($diff), 2),
                    );
                } else {
                    $impact['pricing'] = 'Quotation required (unit price pending formal quote).';
                }
            }

            // 3. Production job & schedule impact
            $activeJobs = $item->productionJobs->whereNotIn('state', [ProductionJob::STATE_CANCELLED, ProductionJob::STATE_COMPLETED]);
            if ($activeJobs->isNotEmpty()) {
                $scheduleNotes = [];
                if (isset($proposed['due_date'])) {
                    $proposedDue = CarbonImmutable::parse((string) $proposed['due_date']);
                    foreach ($activeJobs as $job) {
                        foreach ($job->schedules as $schedule) {
                            if ($schedule->ends_at !== null && $schedule->ends_at->gt($proposedDue)) {
                                $scheduleNotes[] = sprintf('Job #%d scheduled until %s exceeds proposed due date.', $job->id, $schedule->ends_at->format('Y-m-d H:i'));
                            }
                        }
                    }
                }
                $impact['schedule'] = $scheduleNotes !== []
                    ? implode(' ', $scheduleNotes)
                    : sprintf('%d active production job(s) linked; job quantities/deadlines will update on approval.', $activeJobs->count());
            } elseif (isset($proposed['due_date'])) {
                $impact['schedule'] = 'Due date updated to '.CarbonImmutable::parse((string) $proposed['due_date'])->format('Y-m-d H:i').'.';
            }
        } elseif (isset($proposed['due_date'])) {
            $impact['schedule'] = 'Order due date updated to '.CarbonImmutable::parse((string) $proposed['due_date'])->format('Y-m-d H:i').'.';
        }

        return $impact;
    }

    /**
     * Atomically approve this change request and apply approved updates to the Order/OrderItem.
     */
    public function approve(User $reviewer, ?string $notes = null): bool
    {
        $approved = DB::transaction(function () use ($reviewer, $notes): bool {
            $locked = self::lockForUpdate()->with(['order', 'orderItem.variant.product'])->findOrFail($this->id);

            if (!$locked->isPending()) {
                throw ValidationException::withMessages([
                    'decision' => 'This change request has already been reviewed.',
                ]);
            }

            $order = Order::lockForUpdate()->findOrFail($locked->order_id);
            $proposed = $locked->proposed_change ?? [];
            $item = $locked->order_item_id !== null
                ? OrderItem::lockForUpdate()->findOrFail($locked->order_item_id)
                : null;

            if ($item !== null) {
                if (isset($proposed['quantity'])) {
                    $quantity = (int) $proposed['quantity'];
                    if ($quantity < $item->fulfillmentLines()->sum('quantity')) {
                        throw ValidationException::withMessages([
                            'quantity' => 'The new quantity cannot be lower than the number already handed over.',
                        ]);
                    }
                    if ($quantity !== $item->quantity && $order->invoice()->exists()) {
                        throw ValidationException::withMessages([
                            'quantity' => 'This order has a final invoice. Record a billing adjustment instead.',
                        ]);
                    }
                    $item->changeQuantity($quantity, $order->is_bulk);

                    ProductionJob::where('order_item_id', $item->id)
                        ->whereIn('state', [ProductionJob::STATE_PENDING, ProductionJob::STATE_SCHEDULED])
                        ->update(['quantity' => (int) $proposed['quantity']]);
                }

                if (isset($proposed['due_date'])) {
                    $item->due_date = CarbonImmutable::parse((string) $proposed['due_date']);
                    $item->save();
                }

                $artworkChanged = false;
                if (array_key_exists('design_project_id', $proposed) && $proposed['design_project_id'] !== null) {
                    $item->design_project_id = (int) $proposed['design_project_id'];
                    $artworkChanged = true;
                }
                if (array_key_exists('artwork_version_id', $proposed) && $proposed['artwork_version_id'] !== null) {
                    $newVersionId = (int) $proposed['artwork_version_id'];
                    if ($item->artwork_version_id !== $newVersionId) {
                        $item->artwork_version_id = $newVersionId;
                        $artworkChanged = true;
                    }
                }

                if ($artworkChanged) {
                    $item->save();
                    if ($item->wasChanged('artwork_version_id')) {
                        $item->attachSelectedArtwork();
                    }
                    ProofApproval::where('order_item_id', $item->id)
                        ->when($item->artwork_version_id !== null, fn ($q) => $q->where('artwork_version_id', '!=', $item->artwork_version_id))
                        ->whereNull('invalidated_at')
                        ->update(['invalidated_at' => now()]);
                }
            } elseif (isset($proposed['due_date'])) {
                $order->due_date = CarbonImmutable::parse((string) $proposed['due_date']);
                $order->save();
            }

            $locked->update([
                'impact_summary' => self::assessImpact($order, $item, $proposed),
                'decision' => self::DECISION_APPROVED,
                'decision_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);

        if ($approved) {
            $this->notifyBothEnds(self::DECISION_APPROVED, $reviewer);
        }

        return $approved;
    }

    public function reject(User $reviewer, ?string $notes = null): bool
    {
        $rejected = DB::transaction(function () use ($reviewer, $notes): bool {
            $locked = self::lockForUpdate()->findOrFail($this->id);

            if (!$locked->isPending()) {
                throw ValidationException::withMessages([
                    'decision' => 'This change request has already been reviewed.',
                ]);
            }

            $locked->update([
                'decision' => self::DECISION_REJECTED,
                'decision_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);

        if ($rejected) {
            $this->notifyBothEnds(self::DECISION_REJECTED, $reviewer);
        }

        return $rejected;
    }

    private function notifyBothEnds(string $event, User $reviewer): void
    {
        $this->loadMissing(['order.customer', 'requester']);
        $order = $this->order;
        if ($order === null) {
            return;
        }

        $staff = User::where('managed_business_id', $order->printing_business_id)
            ->whereIn('role', [User::ROLE_SALES_STAFF, User::ROLE_BUSINESS_ADMIN])
            ->get();

        $recipients = collect([$order->customer, $this->requester])
            ->filter()
            ->merge($staff)
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new OrderChangeStatusNotification($this, $event, $reviewer));
        }
    }
}
