@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('actions.edit') . $model->modelName() ])
        @component('components.box')
            <form action="{{ route(\App\Helper::getRouteOfAction('update'), $resource->id) }}" method="POST" class="form-horizontal">
                {{ method_field('PATCH') }}
                @include($form_path)
            </form>
        @endcomponent
    @endcomponent
@endsection