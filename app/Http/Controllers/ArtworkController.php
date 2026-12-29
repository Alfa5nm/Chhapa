<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadArtworkVersionRequest;
use App\Http\Requests\UploadDesignAssetRequest;
use App\Models\ArtworkVersion;
use App\Models\DesignAsset;
use App\Models\DesignElement;
use App\Models\DesignProject;
use App\Models\Order;
use App\Models\OrderItem;
use App\Notifications\PrepressActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtworkController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $projects = $user->designProjects()
            ->with(['variant.product.business', 'artworkVersions.uploader'])
            ->get();

        $orderItems = OrderItem::with([
            'order.business',
            'order.customer',
            'variant.product',
            'artworkVersions.uploader',
        ])
            ->whereHas('order', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
                if ($user->managed_business_id !== null) {
                    $query->orWhere('printing_business_id', $user->managed_business_id);
                }
            })
            ->orderByDesc('id')
            ->get();

        $assets = $user->designAssets()->with('project')->get();

        return view('artwork.history', [
            'scopeTitle' => 'Artwork Version History & Assets',
            'scopeProject' => null,
            'scopeOrderItem' => null,
            'projects' => $projects,
            'orderItems' => $orderItems,
            'versions' => collect(),
            'assets' => $assets,
            'canUploadToScope' => false,
        ]);
    }

    public function projectHistory(Request $request, DesignProject $design): View
    {
        Gate::authorize('view', $design);

        $user = $request->user();
        $design->load(['variant.product.business', 'artworkVersions.uploader', 'artworkVersions.asset', 'artworkVersions.orderItem.order']);

        $orderItems = OrderItem::with(['order.business', 'variant.product'])
            ->whereHas('order', fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('id')
            ->get();

        return view('artwork.history', [
            'scopeTitle' => $design->title.' — Artwork History',
            'scopeProject' => $design,
            'scopeOrderItem' => null,
            'projects' => collect([$design]),
            'orderItems' => $orderItems,
            'versions' => $design->artworkVersions,
            'assets' => $user->designAssets()->with('project')->get(),
            'canUploadToScope' => Gate::allows('update', $design),
        ]);
    }

    public function orderItemHistory(Request $request, Order $order, OrderItem $orderItem): View
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('view', $order);

        $orderItem->load(['order.business', 'order.customer', 'variant.product', 'artworkVersions.uploader', 'artworkVersions.asset', 'artworkVersions.project']);

        return view('artwork.history', [
            'scopeTitle' => 'Order #'.$order->id.' · '.$orderItem->variant->product->name.' ('.$orderItem->variant->size.')',
            'scopeProject' => null,
            'scopeOrderItem' => $orderItem,
            'projects' => $request->user()->id === $order->user_id ? $request->user()->designProjects()->get() : collect(),
            'orderItems' => collect([$orderItem]),
            'versions' => $orderItem->artworkVersions,
            'assets' => $request->user()->designAssets()->with('project')->get(),
            'canUploadToScope' => Gate::allows('uploadForOrderItem', [ArtworkVersion::class, $orderItem]),
        ]);
    }

    public function storeAsset(UploadDesignAssetRequest $request, ?DesignProject $design = null): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $project = $design;
        if ($project === null && $request->filled('design_project_id')) {
            $project = DesignProject::findOrFail($request->integer('design_project_id'));
            Gate::authorize('update', $project);
        }

        $asset = DesignAsset::storeUploadedFile($request->file('file'), $user, $project);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Asset uploaded.',
                'asset' => [
                    'id' => $asset->id,
                    'original_name' => $asset->original_name,
                    'mime_type' => $asset->mime_type,
                    'file_size' => $asset->file_size,
                    'is_raster' => $asset->isRaster(),
                    'extension_label' => $asset->extensionLabel(),
                    'preview_url' => route('assets.download', ['asset' => $asset, 'inline' => 1]),
                    'download_url' => route('assets.download', $asset),
                ],
            ], 201);
        }

        return back()->with('success', 'Uploaded artwork asset "'.$asset->original_name.'".');
    }

    public function downloadAsset(Request $request, DesignAsset $asset): StreamedResponse
    {
        Gate::authorize('view', $asset);

        return $this->streamPrivateFile(
            $asset->file_path,
            $asset->original_name,
            $asset->mime_type,
            $request->boolean('inline') && $asset->isRaster(),
        );
    }

    public function destroyAsset(Request $request, DesignAsset $asset): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $asset);

        if ($asset->artworkVersions()->exists()) {
            $message = 'This asset is linked to saved artwork versions and cannot be deleted.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->withErrors(['asset' => $message]);
        }

        DesignElement::where('design_asset_id', $asset->id)->update(['design_asset_id' => null]);

        if (Storage::disk('local')->exists($asset->file_path)) {
            Storage::disk('local')->delete($asset->file_path);
        }

        $asset->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Asset deleted.']);
        }

        return back()->with('success', 'Design asset removed.');
    }

    public function storeProjectVersion(UploadArtworkVersionRequest $request, DesignProject $design): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $design);

        $orderItem = $request->filled('order_item_id')
            ? OrderItem::with('order')->findOrFail($request->integer('order_item_id'))
            : null;

        if ($orderItem !== null) {
            Gate::authorize('uploadForOrderItem', [ArtworkVersion::class, $orderItem]);
        }

        $version = $this->persistVersion($request, $design, $orderItem);

        if ($orderItem !== null) {
            $orderItem->loadMissing('variant.product', 'order');
            $isCustomer = $request->user()->id === $orderItem->order->user_id;
            PrepressActivityNotification::dispatchForOrderItem(
                $orderItem,
                $request->user(),
                'artwork_uploaded',
                sprintf('Artwork v%d uploaded on Order #%d', $version->version, $orderItem->order_id),
                sprintf('%s uploaded %s for %s.', $request->user()->name, $version->original_name ?? 'artwork', $orderItem->variant?->product?->name ?? 'item'),
                route($isCustomer ? 'order-items.preflight.show' : 'order-items.artwork.index', [$orderItem->order_id, $orderItem->id], false),
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Saved Artwork Version v'.$version->version.'.',
                'version' => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'original_name' => $version->original_name,
                    'mime_type' => $version->mime_type,
                    'notes' => $version->notes,
                    'created_at' => $version->created_at?->toIso8601String(),
                    'download_url' => route('artwork-versions.download', $version),
                    'mockup_url' => Gate::allows('viewMockup', $version) ? route('mockups.show', $version) : null,
                ],
            ], 201);
        }

        return to_route('designs.artwork.index', $design)
            ->with('success', 'Saved Artwork Version v'.$version->version.'.');
    }

    public function storeOrderItemVersion(UploadArtworkVersionRequest $request, Order $order, OrderItem $orderItem): RedirectResponse|JsonResponse
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('uploadForOrderItem', [ArtworkVersion::class, $orderItem]);

        $project = $request->filled('design_project_id')
            ? DesignProject::findOrFail($request->integer('design_project_id'))
            : null;

        if ($project !== null) {
            Gate::authorize('update', $project);
        }

        $version = $this->persistVersion($request, $project, $orderItem);

        $orderItem->loadMissing('variant.product', 'order');
        $isCustomer = $request->user()->id === $order->user_id;
        PrepressActivityNotification::dispatchForOrderItem(
            $orderItem,
            $request->user(),
            'artwork_uploaded',
            sprintf('Artwork v%d uploaded on Order #%d', $version->version, $order->id),
            sprintf('%s uploaded %s for %s.', $request->user()->name, $version->original_name ?? 'artwork', $orderItem->variant?->product?->name ?? 'item'),
            route($isCustomer ? 'order-items.preflight.show' : 'order-items.artwork.index', [$order, $orderItem], false),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Uploaded Artwork Version v'.$version->version.'.',
                'version' => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'original_name' => $version->original_name,
                    'mime_type' => $version->mime_type,
                    'notes' => $version->notes,
                    'created_at' => $version->created_at?->toIso8601String(),
                    'download_url' => route('artwork-versions.download', $version),
                ],
            ], 201);
        }

        return to_route('order-items.artwork.index', [$order, $orderItem])
            ->with('success', 'Uploaded Artwork Version v'.$version->version.'. Previous versions remain preserved.');
    }

    public function downloadVersion(Request $request, ArtworkVersion $version): StreamedResponse
    {
        Gate::authorize('download', $version);

        $filename = $version->original_name ?: ('artwork-v'.$version->version.'.png');
        $mime = $version->mime_type ?: 'application/octet-stream';

        return $this->streamPrivateFile(
            $version->snapshot_path,
            $filename,
            $mime,
            $request->boolean('inline') && $version->isRasterPreviewable(),
        );
    }

    private function persistVersion(
        UploadArtworkVersionRequest $request,
        ?DesignProject $project,
        ?OrderItem $orderItem,
    ): ArtworkVersion {
        $user = $request->user();
        $notes = $request->filled('notes') ? trim((string) $request->input('notes')) : null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $asset = DesignAsset::storeUploadedFile($file, $user, $project);

            return ArtworkVersion::createRevision(
                snapshotPath: $asset->file_path,
                project: $project,
                orderItem: $orderItem,
                asset: $asset,
                uploader: $user,
                originalName: $asset->original_name,
                mimeType: $asset->mime_type,
                fileSize: $asset->file_size,
                notes: $notes,
            );
        }

        $raw = (string) $request->input('snapshot_data');
        $bytes = base64_decode(substr($raw, strlen('data:image/png;base64,')), true);
        if ($bytes === false) {
            throw ValidationException::withMessages(['snapshot_data' => 'Could not decode snapshot PNG data.']);
        }

        $scope = $project !== null ? 'project-'.$project->id : 'order-item-'.$orderItem?->id;
        $path = 'artwork/versions/'.$scope.'/'.Str::uuid()->toString().'.png';
        Storage::disk('local')->put($path, $bytes);

        $slugTitle = $project !== null ? Str::slug($project->title) : 'artwork';
        $originalName = ($slugTitle !== '' ? $slugTitle : 'artwork').'-snapshot.png';

        return ArtworkVersion::createRevision(
            snapshotPath: $path,
            project: $project,
            orderItem: $orderItem,
            asset: null,
            uploader: $user,
            originalName: $originalName,
            mimeType: 'image/png',
            fileSize: strlen($bytes),
            notes: $notes,
        );
    }

    private function streamPrivateFile(string $path, string $downloadName, string $mime, bool $inline): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $safeName = str_replace(['"', '\\', '/'], '_', $downloadName);
        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($inline) {
            $headers['Content-Disposition'] = 'inline; filename="'.$safeName.'"';

            return response()->stream(function () use ($disk, $path): void {
                $stream = $disk->readStream($path);
                if (is_resource($stream)) {
                    fpassthru($stream);
                    fclose($stream);
                }
            }, 200, $headers);
        }

        return $disk->download($path, $safeName, $headers);
    }
}
