@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => 'FBA订单列表'])
        @component('components.box')

                <table class="table table-bordered table-hover">
                    <thead>
                    <tr>
                        <th>ShipmentId</th>
                        <th>ShipmentName</th>
                        {{--<th>sku</th>--}}
                        <th>ShipmentStatus</th>
                        <th>操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    @if (!empty($data))
                        @if (isset($data['member']['ShipmentId']))
                            <tr>

                                <td>{{ $data['member']['ShipmentId'] }}</td>
                                <td>{{ $data['member']['ShipmentName'] }}</td>
                                {{--<td>{{ $data['member']['product']['SellerSKU'] }}</td>--}}
                                <td>{{ $data['member']['ShipmentStatus'] }}</td>
                                <td><a href="{{ route('bulk.mws-outbound-orders.inbound-shipment-cancel', [$data['member']['ShipmentId'],$data['member']['ShipmentName'],$data['member']['DestinationFulfillmentCenterId']]) }}">取消</a></td>

                            </tr>
                        @else
                            @foreach($data['member'] AS $key => $item)
                            <tr>

                                <td>{{ $item['ShipmentId'] }}</td>
                                <td>{{ $item['ShipmentName'] }}</td>
                                {{--<td>{{ $item['product']['SellerSKU'] }}</td>--}}
                                <td>{{ $item['ShipmentStatus'] }}</td>
                                <td><a href="{{ route('bulk.mws-outbound-orders.inbound-shipment-cancel', [$item['ShipmentId'],$item['ShipmentName'],$item['DestinationFulfillmentCenterId']]) }}">取消</a></td>

                            </tr>
                            @endforeach
                         @endif
                     @else
                        <tr>
                            <td colspan="5" style="text-align: center">暂无数据</td>
                        </tr>

                     @endif
                    </tbody>
                </table>
        @endcomponent
    @endcomponent
@endsection