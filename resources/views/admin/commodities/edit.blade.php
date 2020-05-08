@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            修改产品
        @endslot

        @component('components.box')
        <div class="ant-card">
            <div class="ant-card-body">
            {!! Form::model($commodity, ['route' => [$routeNameSpace . '.update', $commodity->id], 'method' => 'PUT', 'enctype' => 'multipart/form-data', 'class' => 'ant-form ant-form-horizontal ant-form-hide-required-mark']) !!}
                @include('home.commodities.form')
            {!! Form::close() !!}
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection
