@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '修改大宗订单'])
        @component('components.box')
            @if($order->type == 'wayfair')
                <wayfair-outbound-order-form
                        :commodities='{{ \Auth::user()->bulkCommodities }}'
                        :init-order='{{ $order->toJson() }}'
                ></wayfair-outbound-order-form>
            @else
                <vc-outbound-order-form
                        :commodities='{{ \Auth::user()->bulkCommodities }}'
                        :init-order='{{ $order->toJson() }}'
                        type='{{ $order->type }}'
                ></vc-outbound-order-form>
            @endif
        @endcomponent
    @endcomponent
@endsection

@push('header-js')
    <script>
        {{--window.Laravel.qiniuToken = '{!! \App\Helper::qiniuToken() !!}';--}}
    </script>
@endpush
