@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @component('components.panel', ['title' => '销售业绩'])
                <sales-performance-page
                    :sales-performances='{!! json_encode($salesPerformances) !!}'
                    duration="{{$duration}}"
                ></sales-performance-page>
            @endcomponent
        @endcomponent
    @endcomponent
@endsection