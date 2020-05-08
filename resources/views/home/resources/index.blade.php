@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => $model->modelName() . __('actions.management')])
        @component('components.box')
            <a href="{{ route(\App\Helper::getRouteOfAction('create')) }}" class="ivu-btn ivu-btn-primary">{{ __('actions.create') . $model->modelName() }}</a>
            @isset($header_view)
                @include($header_view)
            @endisset
            <div style="margin-top: 10px;"></div>
            @component('partials.resource-list-table', [
                'resources' => $resources,
                'columns' => $columns
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route(\App\Helper::getRouteOfAction('edit'), '$resourceId') }}"> {{ __('actions.edit') }}</a>
                    <a data-method="delete" data-confirm="确定删除？" class="ivu-btn ivu-btn-danger ivu-btn-small" href="{{ route(\App\Helper::getRouteOfAction('destroy')
                    , '$resourceId') }}"> {{ __('actions.delete') }}</a>
                @endslot
            @endcomponent
        @endcomponent
    @endcomponent
@endsection