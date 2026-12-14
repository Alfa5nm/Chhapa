<?php

namespace App\Http\Requests;

use App\Models\DesignFeedback;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreFeedbackCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $feedback = $this->route('feedback');
        if (!$feedback instanceof DesignFeedback) {
            return false;
        }

        $feedback->loadMissing('orderItem.order');
        $order = $feedback->orderItem?->order;

        return $order instanceof Order && Gate::allows('commentOnFeedback', $order);
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }
}
