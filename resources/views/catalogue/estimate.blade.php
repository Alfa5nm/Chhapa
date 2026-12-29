<div class="stack" data-estimate data-price="{{ $variant->unit_price }}">
    <label>Quantity ({{ $variant->min_quantity }}–{{ $variant->max_quantity }})
        <input type="number" min="{{ $variant->min_quantity }}" max="{{ $variant->max_quantity }}"
            value="{{ $variant->min_quantity }}" @if (!empty($ordering)) name="items[0][quantity]" required @endif>
    </label>
    <output aria-live="polite"></output>
</div>
