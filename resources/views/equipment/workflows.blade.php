@extends('layout')
@section('title', 'Production workflows')
@section('content')
<header class="page-heading">
    <h1>Production workflows</h1>
    <a href="{{ route('machines.index') }}">Machine availability</a>
</header>
@if ($errors->any())
    <p role="alert" class="notice">{{ $errors->first() }}</p>
@endif
@foreach ($workflows->push(null) as $workflow)
    <details class="panel" @if (!$workflow || ($errors->any() && old('editor') == $workflow->id)) open @endif>
        <summary><strong>{{ $workflow?->name ?? 'New workflow' }}</strong>
            @if ($workflow)
                · {{ $workflow->product->name }} · {{ $workflow->printing_method }}
            @endif
        </summary>
        <form method="post" action="{{ route('workflows.save', $workflow) }}" data-workflow>
            @csrf
            <input type="hidden" name="editor" value="{{ $workflow?->id }}">
            @php($retry = $errors->any() && old('editor') == $workflow?->id)
            <div class="form-grid">
                <label>Workflow name<input name="name" required maxlength="100" value="{{ $retry ? old('name') : $workflow?->name }}"></label>
                <label>Product<select name="product_id" required>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" data-methods="{{ $product->variants->pluck('method')->unique()->values()->toJson() }}"
                            @selected(($retry ? old('product_id') : $workflow?->product_id) == $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select></label>
                <label>Printing method<select required name="printing_method" data-current="{{ $retry ? old('printing_method') : $workflow?->printing_method }}"></select></label>
            </div>
            <ol>
                @foreach ($retry ? old('steps', []) : ($workflow?->steps->toArray() ?? [['required' => true]]) as $step)
                    @include('equipment.step')
                @endforeach
            </ol>
            <button class="text-button" type="button" data-add>Add step</button>
            <button class="button">Save workflow</button>
        </form>
    </details>
@endforeach
<template id="new-step">@include('equipment.step', ['step' => ['required' => true]])</template>
<script src="{{ asset('js/workflows.js') }}" defer></script>
@endsection
