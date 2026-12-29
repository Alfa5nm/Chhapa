<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\JobProgress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintingBusiness;
use App\Models\ProductionJob;
use App\Models\QualityCheck;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportingService
{
    /**
     * Build the full operational & financial dashboard directly from live source tables,
     * strictly scoped to the given PrintingBusiness.
     *
     * @param  array{from?: ?string, to?: ?string, status?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function buildDashboard(PrintingBusiness $business, array $filters = []): array
    {
        $from = $this->parseStartOfDay($filters['from'] ?? null);
        $to = $this->parseEndOfDay($filters['to'] ?? null);
        $status = isset($filters['status']) && in_array($filters['status'], Order::STATUSES, true)
            ? $filters['status']
            : null;

        $orderStatusCounts = $this->orderStatusCounts($business, $from, $to, $status);
        $sales = $this->salesAndBalances($business, $from, $to, $status);
        $delayedJobs = $this->delayedJobs($business, $from, $to);
        $qcSummary = $this->qualitySummary($business, $from, $to);
        $progressSummary = $this->progressSummary($business, $from, $to);
        $materialUsage = $this->materialUsage($business, $from, $to);

        return [
            'business' => $business,
            'filters' => [
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
                'status' => $status,
            ],
            'orderStatusCounts' => $orderStatusCounts,
            'ordersTotal' => array_sum($orderStatusCounts),
            'sales' => $sales,
            'delayedJobs' => $delayedJobs,
            'qcSummary' => $qcSummary,
            'progressSummary' => $progressSummary,
            'materialUsage' => $materialUsage,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function orderStatusCounts(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?string $status = null,
    ): array {
        $counts = array_fill_keys(Order::STATUSES, 0);

        $query = Order::query()
            ->where('printing_business_id', $business->id);

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }
        if ($status !== null) {
            $query->where('status', $status);
        }

        $rows = $query
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        foreach ($rows as $rowStatus => $aggregate) {
            if (array_key_exists($rowStatus, $counts)) {
                $counts[$rowStatus] = (int) $aggregate;
            }
        }

        return $counts;
    }

    /**
     * @return array{
     *     invoices_count: int,
     *     invoiced_total: float,
     *     collected_total: float,
     *     outstanding_total: float,
     *     unpaid_invoices_count: int,
     *     invoices: Collection<int, array<string, mixed>>
     * }
     */
    public function salesAndBalances(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?string $status = null,
    ): array {
        $invoiceQuery = Invoice::query()
            ->with(['order.customer', 'lines', 'payments'])
            ->where('printing_business_id', $business->id);

        if ($from !== null) {
            $invoiceQuery->where('issued_at', '>=', $from);
        }
        if ($to !== null) {
            $invoiceQuery->where('issued_at', '<=', $to);
        }
        if ($status !== null) {
            $invoiceQuery->whereHas('order', fn ($q) => $q->where('status', $status));
        }

        $invoices = $invoiceQuery->orderByDesc('issued_at')->orderByDesc('id')->get();

        $invoicedTotal = 0.0;
        $outstandingTotal = 0.0;
        $unpaidCount = 0;

        $invoiceRows = $invoices->map(function (Invoice $invoice) use (&$invoicedTotal, &$outstandingTotal, &$unpaidCount): array {
            $total = $invoice->total();
            $paid = round($invoice->paidAmount(), 2);
            $balance = $invoice->outstandingBalance();

            $invoicedTotal += $total;
            $outstandingTotal += $balance;
            if ($balance > 0.0) {
                $unpaidCount++;
            }

            return [
                'invoice' => $invoice,
                'total' => $total,
                'paid' => $paid,
                'balance' => $balance,
                'payment_status' => $invoice->paymentStatus(),
            ];
        });

        $paymentQuery = Payment::query()
            ->where('printing_business_id', $business->id)
            ->where('status', Payment::STATUS_POSTED);

        if ($from !== null) {
            $paymentQuery->where('paid_at', '>=', $from);
        }
        if ($to !== null) {
            $paymentQuery->where('paid_at', '<=', $to);
        }
        if ($status !== null) {
            $paymentQuery->whereHas('invoice.order', fn ($q) => $q->where('status', $status));
        }

        $collectedTotal = round((float) $paymentQuery->sum('amount'), 2);

        return [
            'invoices_count' => $invoices->count(),
            'invoiced_total' => round($invoicedTotal, 2),
            'collected_total' => $collectedTotal,
            'outstanding_total' => round($outstandingTotal, 2),
            'unpaid_invoices_count' => $unpaidCount,
            'invoices' => $invoiceRows,
        ];
    }

    /**
     * Active production jobs whose OrderItem (or Order) due_date has already passed.
     *
     * @return Collection<int, array{job: ProductionJob, due_date: Carbon}>
     */
    public function delayedJobs(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
    ): Collection {
        $now = now();

        $query = ProductionJob::query()
            ->with(['orderItem.order.customer', 'orderItem.variant.product', 'schedule.machine'])
            ->where('printing_business_id', $business->id)
            ->whereNotIn('state', [ProductionJob::STATE_COMPLETED, ProductionJob::STATE_CANCELLED]);

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }

        return $query->get()
            ->map(function (ProductionJob $job) use ($now): ?array {
                $dueDate = $job->orderItem?->due_date ?? $job->orderItem?->order?->due_date;
                if ($dueDate === null || !$dueDate->isBefore($now)) {
                    return null;
                }

                return [
                    'job' => $job,
                    'due_date' => $dueDate,
                ];
            })
            ->filter()
            ->sortBy('due_date')
            ->values();
    }

    /**
     * @return array{checks_count: int, accepted_qty: int, rejected_qty: int, unresolved_reprints: int}
     */
    public function qualitySummary(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
    ): array {
        $query = QualityCheck::query()
            ->whereHas('productionJob', fn ($q) => $q->where('printing_business_id', $business->id));

        if ($from !== null) {
            $query->where('inspected_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('inspected_at', '<=', $to);
        }

        $checks = $query->get(['accepted_qty', 'rejected_qty', 'resolution_state']);

        return [
            'checks_count' => $checks->count(),
            'accepted_qty' => (int) $checks->sum('accepted_qty'),
            'rejected_qty' => (int) $checks->sum('rejected_qty'),
            'unresolved_reprints' => $checks
                ->filter(fn (QualityCheck $check): bool => $check->rejected_qty > 0 && $check->resolution_state === QualityCheck::RESOLUTION_REPRINT_REQUIRED)
                ->count(),
        ];
    }

    /**
     * @return array{records_count: int, completed_steps: int}
     */
    public function progressSummary(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
    ): array {
        $query = JobProgress::query()
            ->whereHas('productionJob', fn ($q) => $q->where('printing_business_id', $business->id));

        if ($from !== null) {
            $query->where('recorded_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('recorded_at', '<=', $to);
        }

        $records = $query->get(['state']);

        return [
            'records_count' => $records->count(),
            'completed_steps' => $records->where('state', JobProgress::STATE_COMPLETED)->count(),
        ];
    }

    /**
     * Summarize material consumption from InventoryMovement usage entries scoped to this business.
     *
     * @return Collection<int, array{material_id: int, material_name: string, unit: string, used_quantity: float, movements_count: int}>
     */
    public function materialUsage(
        PrintingBusiness $business,
        ?Carbon $from = null,
        ?Carbon $to = null,
    ): Collection {
        $query = InventoryMovement::query()
            ->with('material')
            ->where('type', InventoryMovement::TYPE_USAGE)
            ->whereHas('material', fn ($q) => $q->where('printing_business_id', $business->id));

        if ($from !== null) {
            $query->where('occurred_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('occurred_at', '<=', $to);
        }

        return $query->get()
            ->groupBy('material_id')
            ->map(function (Collection $movements, $materialId): array {
                $material = $movements->first()?->material;
                $used = $movements->sum(fn (InventoryMovement $m): float => abs((float) $m->quantity));

                return [
                    'material_id' => (int) $materialId,
                    'material_name' => $material?->name ?? 'Material #'.$materialId,
                    'unit' => $material?->unit ?? '',
                    'used_quantity' => round((float) $used, 3),
                    'movements_count' => $movements->count(),
                ];
            })
            ->sortByDesc('used_quantity')
            ->values();
    }

    private function parseStartOfDay(?string $date): ?Carbon
    {
        if (!is_string($date) || trim($date) === '') {
            return null;
        }

        return Carbon::parse($date)->startOfDay();
    }

    private function parseEndOfDay(?string $date): ?Carbon
    {
        if (!is_string($date) || trim($date) === '') {
            return null;
        }

        return Carbon::parse($date)->endOfDay();
    }
}
