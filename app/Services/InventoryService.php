<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\OrderItem;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function postMovement(
        Material $material,
        User $actor,
        string $type,
        float $quantity,
        string $reason,
        ?int $productionJobId = null,
        ?DateTimeInterface $occurredAt = null,
    ): InventoryMovement {
        if (!in_array($type, InventoryMovement::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Unsupported inventory movement type.']);
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required for every inventory movement.']);
        }

        $signedQuantity = $this->normalizeQuantity($type, round($quantity, 3));

        return DB::transaction(function () use (
            $material,
            $actor,
            $type,
            $signedQuantity,
            $trimmedReason,
            $productionJobId,
            $occurredAt,
        ): InventoryMovement {
            $locked = Material::lockForUpdate()->findOrFail($material->id);
            $available = $locked->availableQuantity();

            if ($signedQuantity < 0 && ($available + $signedQuantity) < -0.0001) {
                throw ValidationException::withMessages([
                    'quantity' => sprintf(
                        'Insufficient available stock for %s (available: %s %s).',
                        $locked->name,
                        rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.'),
                        $locked->unit,
                    ),
                ]);
            }

            return $locked->movements()->create([
                'user_id' => $actor->id,
                'production_job_id' => $productionJobId,
                'type' => $type,
                'quantity' => $signedQuantity,
                'reason' => $trimmedReason,
                'occurred_at' => $occurredAt ?? now(),
            ]);
        }, 3);
    }

    public function reserveForJob(
        Material $material,
        User $actor,
        float $quantity,
        ?int $productionJobId = null,
        ?OrderItem $orderItem = null,
    ): MaterialReservation {
        $requested = round($quantity, 3);
        if ($requested <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Reservation quantity must be greater than zero.']);
        }

        return DB::transaction(function () use (
            $material,
            $actor,
            $requested,
            $productionJobId,
            $orderItem,
        ): MaterialReservation {
            $locked = Material::lockForUpdate()->findOrFail($material->id);
            $available = $locked->availableQuantity();

            if ($available + 0.0001 < $requested) {
                throw ValidationException::withMessages([
                    'quantity' => sprintf(
                        'Insufficient available stock for %s (available: %s %s, requested: %s %s).',
                        $locked->name,
                        rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.'),
                        $locked->unit,
                        rtrim(rtrim(number_format($requested, 3, '.', ''), '0'), '.'),
                        $locked->unit,
                    ),
                ]);
            }

            return $locked->reservations()->create([
                'user_id' => $actor->id,
                'production_job_id' => $productionJobId,
                'order_item_id' => $orderItem?->id,
                'quantity' => $requested,
                'status' => MaterialReservation::STATUS_ACTIVE,
            ]);
        }, 3);
    }

    public function releaseReservation(MaterialReservation $reservation): MaterialReservation
    {
        return DB::transaction(function () use ($reservation): MaterialReservation {
            $lockedMaterial = Material::lockForUpdate()->findOrFail($reservation->material_id);
            $lockedReservation = MaterialReservation::lockForUpdate()->findOrFail($reservation->id);

            if ($lockedReservation->status !== MaterialReservation::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'reservation' => 'Only active reservations can be released.',
                ]);
            }

            $lockedReservation->update(['status' => MaterialReservation::STATUS_RELEASED]);
            $lockedMaterial->touch();

            return $lockedReservation;
        }, 3);
    }

    public function consumeReservation(
        MaterialReservation $reservation,
        User $actor,
        ?string $reason = null,
    ): InventoryMovement {
        return DB::transaction(function () use ($reservation, $actor, $reason): InventoryMovement {
            $lockedMaterial = Material::lockForUpdate()->findOrFail($reservation->material_id);
            $lockedReservation = MaterialReservation::lockForUpdate()->findOrFail($reservation->id);

            if ($lockedReservation->status !== MaterialReservation::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'reservation' => 'Only active reservations can be consumed.',
                ]);
            }

            $lockedReservation->update(['status' => MaterialReservation::STATUS_CONSUMED]);

            return $lockedMaterial->movements()->create([
                'user_id' => $actor->id,
                'production_job_id' => $lockedReservation->production_job_id,
                'type' => InventoryMovement::TYPE_USAGE,
                'quantity' => -round((float) $lockedReservation->quantity, 3),
                'reason' => trim($reason ?: 'Consumed from reservation #'.$lockedReservation->id),
                'occurred_at' => now(),
            ]);
        }, 3);
    }

    private function normalizeQuantity(string $type, float $quantity): float
    {
        if (abs($quantity) < 0.001) {
            throw ValidationException::withMessages(['quantity' => 'Movement quantity must not be zero.']);
        }

        if ($type === InventoryMovement::TYPE_RECEIPT || $type === InventoryMovement::TYPE_RETURN) {
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Receipts and returns must use a positive quantity.']);
            }

            return $quantity;
        }

        if ($type === InventoryMovement::TYPE_USAGE) {
            return -abs($quantity);
        }

        return $quantity;
    }
}
