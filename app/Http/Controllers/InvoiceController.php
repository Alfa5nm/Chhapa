<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceAdjustmentRequest;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Http\Request;

class InvoiceController
{
    public function show(Order $order)
    {
        $invoice = $order->invoice;
        if ($invoice) {
            $invoice->load('lines');
        } else {
            $order->load('items.variant.product');
        }

        $total = $invoice?->total() ?? 0;
        $paid = $invoice?->paidAmount() ?? 0;
        $balance = round($total - $paid, 2);

        return view('dispatch.invoice', [
            'order' => $order,
            'invoice' => $invoice,
            'total' => $total,
            'paid' => $paid,
            'balance' => $balance,
            'status' => $balance <= 0 ? 'Paid' : ($paid > 0 ? 'Partially paid' : 'Unpaid'),
        ]);
    }

    public function store(Request $request, Order $order)
    {
        Invoice::issue($order, $request->user());

        return to_route('invoices.show', $order)->with('success', 'Final invoice issued.');
    }

    public function adjust(InvoiceAdjustmentRequest $request, Order $order)
    {
        $invoice = $order->invoice()->firstOrFail();
        $invoice->adjust($request->user(), $request->signedAmount(), $request->validated('reason'));

        return to_route('invoices.show', $order)->with('success', 'Adjustment recorded.');
    }
}
