@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            修改出库订单
        @endslot
        @component('components.box')
            <outbound-order-form
              :commodities="{{ Auth::user()->commodities }}"
              :countries='{!! json_encode(config('countries')) !!}'
              :warehouse-address='{!! json_encode(App\OrderAddress::warehouse(Auth::user())) !!}'
              :order='{{ $order->toJson() }}'
              save-url='{{ route('home.outbound-orders.update', $order->id) }}'
              order-type='{{ $order->order_type }}'
            ></outbound-order-form>
        @endcomponent
    @endcomponent
@endsection
