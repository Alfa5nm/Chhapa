<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFeedbackCommentRequest;
use App\Http\Requests\StoreFeedbackRequest;
use App\Http\Requests\UpdateFeedbackCommentRequest;
use App\Models\ArtworkVersion;
use App\Models\DesignFeedback;
use App\Models\FeedbackComment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Notifications\PrepressActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FeedbackController
{
    public function index(Request $request, Order $order, OrderItem $orderItem): View
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('view', $order);

        $orderItem->load([
            'order.business',
            'order.customer',
            'variant.product',
            'artworkVersions.uploader',
            'artworkVersions.project.elements',
            'artworkVersions.feedbackThreads.author',
            'artworkVersions.feedbackThreads.resolver',
            'artworkVersions.feedbackThreads.comments.author',
        ]);

        $versions = $orderItem->artworkVersions;
        $requestedVersionId = $request->integer('version_id');
        $selectedVersion = $requestedVersionId > 0
            ? $versions->firstWhere('id', $requestedVersionId)
            : $versions->first();

        if ($selectedVersion === null) {
            $selectedVersion = $versions->first();
        }

        $layoutWarnings = $selectedVersion !== null
            ? DesignFeedback::detectLayoutWarnings($selectedVersion, $orderItem)
            : [];

        $threads = $orderItem->feedbackThreads()
            ->with(['artworkVersion', 'author', 'resolver', 'comments.author'])
            ->get();

        return view('feedback.panel', [
            'order' => $order,
            'orderItem' => $orderItem,
            'versions' => $versions,
            'selectedVersion' => $selectedVersion,
            'threads' => $threads,
            'layoutWarnings' => $layoutWarnings,
            'layoutFlags' => DesignFeedback::LAYOUT_FLAGS,
        ]);
    }

    public function store(
        StoreFeedbackRequest $request,
        Order $order,
        OrderItem $orderItem,
        ArtworkVersion $version,
    ): RedirectResponse|JsonResponse {
        abort_if($orderItem->order_id !== $order->id || $version->order_item_id !== $orderItem->id, 404);
        Gate::authorize('commentOnFeedback', $order);

        $user = $request->user();
        $canFlagLayout = Gate::allows('reviewArtwork', $order);
        $body = trim((string) $request->validated('body'));
        $selectedFlags = $canFlagLayout ? (array) $request->validated('layout_flags', []) : [];

        $warnings = [];
        foreach ($selectedFlags as $code) {
            if (isset(DesignFeedback::LAYOUT_FLAGS[$code])) {
                $warnings[] = [
                    'code' => $code,
                    'message' => DesignFeedback::LAYOUT_FLAGS[$code],
                ];
            }
        }

        if ($canFlagLayout && $request->boolean('include_auto_warnings')) {
            foreach (DesignFeedback::detectLayoutWarnings($version, $orderItem) as $autoWarning) {
                $warnings[] = $autoWarning;
            }
        }

        $feedback = DB::transaction(function () use ($version, $orderItem, $user, $body, $warnings): DesignFeedback {
            $feedback = DesignFeedback::create([
                'artwork_version_id' => $version->id,
                'order_item_id' => $orderItem->id,
                'user_id' => $user->id,
                'state' => DesignFeedback::STATE_OPEN,
                'layout_warnings' => $warnings !== [] ? array_values($warnings) : null,
            ]);

            $feedback->comments()->create([
                'user_id' => $user->id,
                'body' => $body,
            ]);

            return $feedback;
        }, 3);

        $feedback->load(['comments.author', 'artworkVersion']);
        $orderItem->loadMissing('variant.product');

        PrepressActivityNotification::dispatchForOrderItem(
            $orderItem,
            $user,
            'feedback_posted',
            sprintf('New feedback on Order #%d (v%d)', $order->id, $version->version),
            sprintf('%s: %s', $user->name, $body),
            route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $version->id], false),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Feedback thread posted on v'.$version->version.'.',
                'feedback' => [
                    'id' => $feedback->id,
                    'artwork_version_id' => $feedback->artwork_version_id,
                    'version' => $version->version,
                    'state' => $feedback->state,
                    'layout_warnings' => $feedback->layout_warnings ?? [],
                    'comments' => $feedback->comments->map(fn (FeedbackComment $c): array => [
                        'id' => $c->id,
                        'body' => $c->body,
                        'author' => $c->author?->name,
                        'created_at' => $c->created_at?->toIso8601String(),
                    ])->all(),
                ],
            ], 201);
        }

        return to_route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $version->id])
            ->with('success', 'Posted feedback thread on Artwork Version v'.$version->version.'.');
    }

    public function reply(StoreFeedbackCommentRequest $request, DesignFeedback $feedback): RedirectResponse|JsonResponse
    {
        $feedback->loadMissing(['orderItem.order', 'artworkVersion']);
        $orderItem = $feedback->orderItem;
        $order = $orderItem->order;

        Gate::authorize('commentOnFeedback', $order);

        $comment = $feedback->comments()->create([
            'user_id' => $request->user()->id,
            'body' => trim((string) $request->validated('body')),
        ]);

        PrepressActivityNotification::dispatchForOrderItem(
            $orderItem,
            $request->user(),
            'feedback_replied',
            sprintf('Feedback reply on Order #%d (v%d)', $order->id, $feedback->artworkVersion->version),
            sprintf('%s: %s', $request->user()->name, $comment->body),
            route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $feedback->artwork_version_id], false),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Reply added.',
                'comment' => [
                    'id' => $comment->id,
                    'design_feedback_id' => $feedback->id,
                    'body' => $comment->body,
                    'created_at' => $comment->created_at?->toIso8601String(),
                ],
            ], 201);
        }

        return to_route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $feedback->artwork_version_id])
            ->with('success', 'Reply added to v'.$feedback->artworkVersion->version.' feedback thread.');
    }

    public function resolve(Request $request, DesignFeedback $feedback): RedirectResponse|JsonResponse
    {
        $feedback->loadMissing(['orderItem.order', 'artworkVersion']);
        $orderItem = $feedback->orderItem;
        $order = $orderItem->order;

        Gate::authorize('reviewArtwork', $order);

        $feedback->resolve($request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Feedback thread resolved.',
                'state' => $feedback->state,
            ]);
        }

        return to_route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $feedback->artwork_version_id])
            ->with('success', 'Marked feedback thread on v'.$feedback->artworkVersion->version.' as resolved.');
    }

    public function reopen(Request $request, DesignFeedback $feedback): RedirectResponse|JsonResponse
    {
        $feedback->loadMissing(['orderItem.order', 'artworkVersion']);
        $orderItem = $feedback->orderItem;
        $order = $orderItem->order;

        Gate::authorize('reviewArtwork', $order);

        $feedback->reopen();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Feedback thread reopened.',
                'state' => $feedback->state,
            ]);
        }

        return to_route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $feedback->artwork_version_id])
            ->with('success', 'Reopened feedback thread on v'.$feedback->artworkVersion->version.'.');
    }

    public function updateComment(UpdateFeedbackCommentRequest $request, FeedbackComment $comment): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $comment);

        $comment->loadMissing('feedback.orderItem.order');
        $comment->edit((string) $request->validated('body'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Comment updated.',
                'comment' => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'edited_at' => $comment->edited_at?->toIso8601String(),
                ],
            ]);
        }

        $feedback = $comment->feedback;
        $orderItem = $feedback->orderItem;

        return to_route('order-items.feedback.index', [$orderItem->order, $orderItem, 'version_id' => $feedback->artwork_version_id])
            ->with('success', 'Comment updated.');
    }
}
