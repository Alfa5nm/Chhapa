<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\ArtworkVersion;
use App\Models\Order;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Services\OrderProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = Order::with([
            'customer',
            'business',
            'items.variant.product',
            'changes',
        ])->orderByDesc('id');

        if ($user->managed_business_id !== null) {
            $query->where('printing_business_id', $user->managed_business_id);
        } else {
            $query->where('user_id', $user->id);
        }

        return view('orders.index', [
            'orders' => $query->paginate(15),
            'canCreateOrder' => Gate::allows('create', Order::class),
            'canViewChangeQueue' => Gate::allows('viewChangeQueue', Order::class),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Order::class);
        $user = $request->user();

        $businesses = PrintingBusiness::whereHas('products', fn ($query) => $query->published())
            ->with(['products' => function ($query): void {
                $query->published()->with('variants')->orderBy('name');
            }])
            ->orderBy('name')
            ->get();

        $projects = $user->designProjects()->with('variant.product')->get();
        $artworkVersions = ArtworkVersion::where('user_id', $user->id)
            ->orWhereHas('project', fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('id')
            ->get();

        return view('orders.builder', [
            'businesses' => $businesses,
            'projects' => $projects,
            'artworkVersions' => $artworkVersions,
            'selectedVariantId' => $request->integer('variant') ?: null,
        ]);
    }

    public function store(StoreOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $business = PrintingBusiness::findOrFail((int) $data['printing_business_id']);

        $variantIds = array_unique(array_map(fn (array $row): int => (int) $row['product_variant_id'], $data['items']));
        $variants = ProductVariant::whereIn('id', $variantIds)->get()->keyBy('id');

        $order = DB::transaction(function () use ($request, $data, $user, $business, $variants): Order {
            $order = new Order([
                'status' => Order::STATUS_DRAFT,
                'due_date' => $data['due_date'] ?? null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'is_bulk' => $request->boolean('is_bulk_order'),
            ]);
            $order->customer()->associate($user);
            $order->business()->associate($business);
            $order->save();

            foreach ($data['items'] as $row) {
                $variant = $variants->get((int) $row['product_variant_id']);
                $item = $order->items()->create([
                    'product_variant_id' => $variant->id,
                    'design_project_id' => isset($row['design_project_id']) && $row['design_project_id'] !== ''
                        ? (int) $row['design_project_id']
                        : null,
                    'artwork_version_id' => isset($row['artwork_version_id']) && $row['artwork_version_id'] !== ''
                        ? (int) $row['artwork_version_id']
                        : null,
                    'quantity' => (int) $row['quantity'],
                    'unit_price_snapshot' => $variant->unit_price,
                    'specifications' => isset($row['specifications']) && trim((string) $row['specifications']) !== ''
                        ? trim((string) $row['specifications'])
                        : null,
                    'due_date' => $row['due_date'] ?? null,
                ]);
                $item->attachSelectedArtwork();
            }

            $order->submit();

            return $order;
        }, 3);

        return to_route('orders.show', $order)
            ->with('success', sprintf('Submitted Order #%d with %d item(s) to %s.', $order->id, $order->items()->count(), $business->name));
    }

    public function show(Order $order, OrderProgress $progress): View
    {
        Gate::authorize('view', $order);

        $order->load([
            'customer',
            'business',
            'items.variant.product',
            'items.designProject',
            'items.latestArtworkVersion.latestCheck',
            'items.latestArtworkVersion.proofApprovals',
            'items.fulfillmentLines',
            'items.productionJobs.schedules.machine',
            'items.materialReservations.material',
            'changes.requester',
            'changes.reviewer',
            'changes.orderItem.variant.product',
        ]);

        return view('orders.show', [
            'order' => $order,
            'progress' => $progress->forOrder($order),
            'canRequestChange' => Gate::allows('requestChange', $order),
            'canDecideChange' => Gate::allows('decideChange', $order),
        ]);
    }
}
