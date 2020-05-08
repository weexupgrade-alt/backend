@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            产品详情
        @endslot

        @component('components.box')
            @include('admin.commodities.commodity', ['commodity' => $commodity])
        @endcomponent
    @endcomponent
@endsection
