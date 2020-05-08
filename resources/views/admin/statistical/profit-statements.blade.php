@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '数据统计'])
        @component('components.box')
            @component('components.panel', ['title' => '提成流水'])
                <profit-statement-page
                    :profits='{!! json_encode($profits) !!}'
                ></profit-statement-page>
            @endcomponent
        @endcomponent
    @endcomponent
@endsection