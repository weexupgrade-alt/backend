@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => '亚马逊订单列表'])
        @component('components.box')
            {{--@include('components.search-form', [--}}
                {{--'fields' => [--}}
                    {{--[--}}
                        {{--'name' => __('outbound-orders.order-id'),--}}
                        {{--'key' => "search[like][orderId]",--}}
                        {{--'value' =>  $search['like']['orderId'] ?? null--}}
                    {{--],--}}
                    {{--[--}}
                        {{--'name' => 'Tracking',--}}
                        {{--'key' => "search[relates][deliveries.boxes|tracking_no]",--}}
                        {{--'value' =>  $search['relates']['deliveries.boxes|tracking_no'] ?? null--}}
                    {{--],--}}
                    {{--[--}}
                        {{--'name' => __('订单类型'),--}}
                        {{--'type' => 'select',--}}
                        {{--'key' => "search[equals][type]",--}}
                        {{--'value' => $search['equals']['type'] ?? null,--}}
                        {{--'collections' => collect(App\BulkOutboundOrder::types())->map(function($type) {--}}
                            {{--return [$type['type'], $type['name']];--}}
                        {{--})--}}
                    {{--],--}}
                    {{--[--}}
                        {{--'name' => __('状态'),--}}
                        {{--'type' => 'select',--}}
                        {{--'key' => "search[equals][state]",--}}
                        {{--'value' => $search['equals']['state'] ?? null,--}}
                        {{--'collections' => collect((new App\BulkOutboundOrder)->getStates())->map(function($state) {--}}
                            {{--return [$state, __('states.' . $state)];--}}
                        {{--})--}}
                    {{--],--}}

                {{--]--}}
            {{--])--}}
            <div class="table-responsive">
                <table class="table table-striped table-bordered @if(isset($class)){{$class}}@endif" @if(isset($style)) style="{{ $style }}"@endif>
                    <thead>
                    <tr>
                        <td>AmazonOrderId</td>
                        <td>SellerOrderId</td>
                        <td>PurchaseDate</td>
                        <td>OrderStatus</td>
                        <td>ShipServiceLevel</td>
                        <td>ShippingAddress</td>
                        <td>OrderTotal</td>
                        <td>BuyerName</td>
                        <td>BuyerEmail</td>

                    </tr>
                    </thead>
                    <tbody>
                    @foreach($orders as $order)
                        <tr>
                            <td>{{ $order['AmazonOrderId'] }}</td>
                            <td>{{ $order['SellerOrderId'] }}</td>
                            <td>{{ $order['PurchaseDate'] }}</td>
                            <td>{{ $order['OrderStatus'] }}</td>
                            <td>{{ $order['ShipServiceLevel'] }}</td>
                            <td>
                                {{ $order['ShippingAddress']['Name'] }} <br />
                                {{ $order['ShippingAddress']['AddressLine1'] }} <br />
                                {{ $order['ShippingAddress']['City'] }} <br />
                                {{ $order['ShippingAddress']['StateOrRegion'] }} <br />
                                {{ $order['ShippingAddress']['PostalCode'] }} <br />
                                {{ $order['ShippingAddress']['CountryCode'] }} <br />

                            </td>
                            <td>{{ $order['OrderTotal']['CurrencyCode'] }}</td>
                            <td>{{ $order['BuyerName'] }}</td>
                            <td>{{ $order['BuyerEmail'] }}</td>

                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endcomponent
    @endcomponent
@endsection