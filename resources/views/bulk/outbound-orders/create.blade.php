@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '选择订单类型'])
        @component('components.box')
            <div class="btn-group">
                @foreach($types as $type)
                    <a type="button" class="btn btn-default" href="?type={{ $type['type'] }}">{{ $type['name'] }}</a>
                @endforeach
            </div>
        @endcomponent
    @endcomponent
@endsection