<li draggable="true">
    <div class="nav-links">
        @if (isset($step['id']))
            <input type="hidden" data-field="id" value="{{ $step['id'] }}">
        @endif
        <span aria-hidden="true" style="cursor: grab">⠿</span>
        <label>Step<input required maxlength="100" data-field="name"
                value="{{ $step['name'] ?? '' }}"></label>
        <label>Required<input type="checkbox" data-field="required" value="1"
                @checked($step['required'] ?? false)></label>
        <button class="text-button" type="button" data-move="up">Move up</button>
        <button class="text-button" type="button" data-move="down">Move down</button>
        <button class="text-button" type="button" data-move="remove">Remove</button>
    </div>
</li>
