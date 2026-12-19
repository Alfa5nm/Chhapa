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
    @foreach ($workflows as $workflow)
        @include('equipment.workflow-form')
    @endforeach
    @include('equipment.workflow-form', ['workflow' => null])
    <template id="new-step">@include('equipment.step', ['step' => ['required' => true]])</template>
    <script src="{{ asset('js/workflows.js') }}" defer></script>
@endsection
