@extends('layouts.home')

@section('content')
    @component('components.content-page')
        @slot('title')
            修改退件订单
        @endslot
        @component('components.box')
            <return-order-form
                    :commodities="{{ Auth::user()->commodities }}"
                    :countries='{!! json_encode(config('countries')) !!}'
                    :warehouse-address='{!! json_encode(App\OrderAddress::warehouse(Auth::user())) !!}'
                    :order='{!! json_encode($order->toArray()) !!}'
                    save-url='{{ route('home.return-orders.update', $order->id) }}'
            ></return-order-form>
        @endcomponent
    @endcomponent
@endsection
