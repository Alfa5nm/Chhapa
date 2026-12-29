@php
    $retry = $errors->any() && old('editor') == $workflow?->id;
    $selectedProduct = $retry ? old('product_id') : $workflow?->product_id;
    $steps = $retry ? old('steps', []) : ($workflow?->steps->toArray() ?? [['required' => true]]);
@endphp

<details class="panel" @if (!$workflow || $retry) open @endif>
    <summary><strong>{{ $workflow?->name ?? 'New workflow' }}</strong>
        @if ($workflow)
            · {{ $workflow->product?->name ?? 'Select a product' }} · {{ $workflow->printing_method }}
        @endif
    </summary>
    @if ($workflow)
        <button type="button" class="text-button" data-copy-workflow>Use as template</button>
    @else
        <p class="muted">Start here or open an existing workflow and choose Use as template.</p>
    @endif
    <form method="post" action="{{ route('workflows.save', $workflow) }}" data-workflow data-product="{{ $workflow?->product_id }}" data-method="{{ $workflow?->printing_method }}">
        @csrf
        <input type="hidden" name="editor" value="{{ $workflow?->id }}">
        <div class="form-grid">
            <label>Workflow name<input name="name" required maxlength="100"
                    value="{{ $retry ? old('name') : $workflow?->name }}"></label>
            <label>Product<select name="product_id" required>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}"
                            data-methods="{{ $product->variants->pluck('method')->unique()->values()->toJson() }}"
                            @selected($selectedProduct == $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select></label>
            <label>Printing method<select required name="printing_method"
                    data-current="{{ $retry ? old('printing_method') : $workflow?->printing_method }}"></select></label>
        </div>
        <p data-method-note role="status" hidden></p>
        <p class="muted">Drag steps or use Move up and Move down. Required steps must be completed in sequence.</p>
        <ol>
            @foreach ($steps as $step)
                @include('equipment.step')
            @endforeach
        </ol>
        <button class="text-button" type="button" data-add>Add step</button>
        <button class="button">Save workflow</button>
    </form>
</details>
