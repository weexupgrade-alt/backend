@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{trans('commodities.edit-product')}}
        @endslot

        @component('components.box')
            {!! Form::model($commodity, ['route' => [ $routeNameSpace . '.update', $commodity->id], 'method' => 'PUT', 'enctype' => 'multipart/form-data', 'class' => 'form-horizontal']) !!}
            @include('home.commodities.form')
            {!! Form::close() !!}
        @endcomponent
    @endcomponent
@endsection