<?php

namespace App\Policies;

use App\Models\FeedbackComment;
use App\Models\User;

class FeedbackCommentPolicy
{
    public function update(User $user, FeedbackComment $comment): bool
    {
        $comment->loadMissing('feedback.orderItem.order');
        $order = $comment->feedback?->orderItem?->order;
        if ($order === null) {
            return false;
        }

        return $user->id === $comment->user_id
            && (new OrderPolicy())->commentOnFeedback($user, $order);
    }
}
