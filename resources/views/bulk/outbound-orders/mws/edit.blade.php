@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '修改亚马逊大宗订单'])
        @component('components.box')
            <mws-vc-outbound-order-form
                    :commodities='{{ \Auth::user()->bulkCommodities }}'
                    :init-order='{{ $order->toJson() }}'
                    type='{{ $order->type }}'
            ></mws-vc-outbound-order-form>
        @endcomponent
    @endcomponent
@endsection

@push('header-js')
    <script>
        {{--window.Laravel.qiniuToken = '{!! \App\Helper::qiniuToken() !!}';--}}
    </script>
@endpush
