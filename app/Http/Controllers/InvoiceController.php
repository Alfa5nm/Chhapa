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

        return view('dispatch.invoice', [
            'order' => $order,
            'invoice' => $invoice,
            'total' => $invoice?->total(),
            'paid' => $invoice?->paidAmount(),
            'balance' => $invoice?->outstandingBalance(),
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
        $invoice->adjust($request->user(), $request->validated('amount'), $request->validated('reason'));

        return to_route('invoices.show', $order)->with('success', 'Adjustment recorded.');
    }
}
