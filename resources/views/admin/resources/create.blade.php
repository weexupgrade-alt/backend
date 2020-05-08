@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('actions.create') . $model->modelName() ])
        @component('components.box')
            <form action="{{ route(\App\Helper::getRouteOfAction('store')) }}" method="POST" class="form-horizontal">
                @include($form_path)
            </form>
        @endcomponent
    @endcomponent
@endsection