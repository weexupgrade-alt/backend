@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '创建Wayfair订单'])
        @component('components.box')
            <wayfair-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities()->withoutDisabled()->get() }}'
            ></wayfair-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection

@push('header-js')
    <script>
        {{--window.Laravel.qiniuToken = '{!! \App\Helper::qiniuToken() !!}';--}}
    </script>
@endpush
