<a class="back" href="{{ route('dispatch.index') }}">← Handovers and invoices</a>
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $order->business->name }} · Order #{{ $order->id }} · {{ $order->customer->name }}</p>
        <h1>{{ $title }}</h1>
    </div>
</header>
@if ($errors->any())
    <p role="alert" class="notice error">{{ $errors->first() }}</p>
@endif
