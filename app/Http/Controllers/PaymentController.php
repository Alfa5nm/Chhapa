<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PaymentController
{
    public function index(Request $request): View
    {
        Gate::authorize('view-payment-ledger');

        $user = $request->user();
        $isStaff = $user->managed_business_id !== null
            && $user->hasRole($user::ROLE_FINANCE_STAFF, $user::ROLE_BUSINESS_ADMIN);

        $invoiceQuery = Invoice::query()
            ->with(['order.customer', 'order.business', 'lines', 'payments.recorder'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        if ($isStaff) {
            $invoiceQuery->where('printing_business_id', $user->managed_business_id);
        } else {
            $invoiceQuery->whereHas('order', fn ($q) => $q->where('user_id', $user->id));
        }

        $invoices = $invoiceQuery->get();

        $totalInvoiced = round($invoices->sum(fn (Invoice $invoice): float => $invoice->total()), 2);
        $totalPaid = round($invoices->sum(fn (Invoice $invoice): float => $invoice->paidAmount()), 2);
        $totalOutstanding = round($invoices->sum(fn (Invoice $invoice): float => $invoice->outstandingBalance()), 2);

        $payments = Payment::query()
            ->with(['invoice.order.customer', 'recorder'])
            ->when(
                $isStaff,
                fn ($q) => $q->where('printing_business_id', $user->managed_business_id),
                fn ($q) => $q->whereHas('invoice.order', fn ($orderQ) => $orderQ->where('user_id', $user->id)),
            )
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        return view('payments.ledger', [
            'invoices' => $invoices,
            'payments' => $payments,
            'methods' => Payment::METHOD_LABELS,
            'isStaff' => $isStaff,
            'totalInvoiced' => $totalInvoiced,
            'totalPaid' => $totalPaid,
            'totalOutstanding' => $totalOutstanding,
        ]);
    }

    public function show(Request $request, Invoice $invoice): View
    {
        Gate::authorize('view-invoice-payments', $invoice);

        $invoice->load(['order.customer', 'order.business', 'lines', 'payments.recorder']);

        return view('payments.show', [
            'invoice' => $invoice,
            'total' => $invoice->total(),
            'paid' => round($invoice->paidAmount(), 2),
            'outstanding' => $invoice->outstandingBalance(),
            'paymentStatus' => $invoice->paymentStatus(),
            'methods' => Payment::METHOD_LABELS,
            'canRecord' => Gate::allows('record-payment', $invoice),
        ]);
    }

    public function store(StorePaymentRequest $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        Gate::authorize('record-payment', $invoice);

        $data = $request->validated();
        $paidAt = !empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();

        $payment = Payment::record(
            invoice: $invoice,
            recorder: $request->user(),
            amount: $data['amount'],
            method: $data['method'],
            reference: $data['reference'],
            paidAt: $paidAt,
            notes: $data['notes'] ?? null,
        );

        $freshInvoice = $invoice->fresh();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Payment recorded.',
                'payment' => [
                    'id' => $payment->id,
                    'invoice_id' => $payment->invoice_id,
                    'amount' => (float) $payment->amount,
                    'method' => $payment->method,
                    'reference' => $payment->reference,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ],
                'outstanding_balance' => $freshInvoice->outstandingBalance(),
            ], 201);
        }

        return to_route('payments.show', $invoice)
            ->with('success', sprintf(
                'Recorded payment of %s (%s). Outstanding balance: %s.',
                number_format((float) $payment->amount, 2),
                $payment->reference,
                number_format($freshInvoice->outstandingBalance(), 2),
            ));
    }
}
