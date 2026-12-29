<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\ReportingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController
{
    public function __construct(private readonly ReportingService $reportingService)
    {
    }

    public function index(Request $request): View
    {
        Gate::authorize('view-business-reports');

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string', Rule::in(Order::STATUSES)],
        ]);

        $business = $request->user()->managedBusiness;
        $dashboard = $this->reportingService->buildDashboard($business, $filters);

        return view('reports.dashboard', [
            'dashboard' => $dashboard,
            'statuses' => Order::STATUSES,
        ]);
    }
}
