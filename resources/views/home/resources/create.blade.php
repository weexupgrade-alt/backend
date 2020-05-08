@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => __('actions.create') . $model->modelName() ])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 0px;">
                <form action="{{ route(\App\Helper::getRouteOfAction('store')) }}" method="POST" class="form-horizontal" style="margin-top:20px;">
                    @include($form_path)
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection