@foreach ($machines as $machine)
    @include('equipment.downtime', ['manage' => request()->boolean('manage')])
@endforeach
