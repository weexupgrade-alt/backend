@component('components.panel', ['title' => trans('outbound-orders.shipping-order-information')])
<div class="table-responsive">
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead">
            <tr>
                <th>{{trans('app.user-id')}}</th>
                <th>{{trans('outbound-orders.order-id')}}</th>
                <th>{{trans('outbound-orders.shipping-method')}}</th>
                <th>{{trans('outbound-orders.weight')}}</th>
                <th>{{trans('outbound-orders.tracking-number')}}</th>
                <th>{{trans('outbound-orders.status')}}</th>
                @if($order->hasScanOrderAt())
                    <th>{{trans('outbound-orders.scan-order-at')}}</th>
                @endif
                @if($order->getTrackUrl())
                    <th>Track</th>
                @endif
                @if(!empty($order->sku_info))
                    <th>SKU info</th>
                @endif
            </tr>
        </thead>
        <tbody class="ant-table-tbody">
            <tr>
                <td>{{ $order->user_id }}</td>
                <td>{{ $order->orderId }}</td>
                <td>{{ $order->shipping_channel_key }}</td>
                <td>{{ $order->weight }}</td>
                <td>{{ $order->tracking_no }}</td>
                <td>{{ $order->humanState() }}</td>
                @if($order->hasScanOrderAt())
                    <td>
                        @if(is_null($order->scan_order_at))
                            {{ $order->updated_at }}
                        @else
                            {{ $order->scan_order_at }}
                        @endif
                    </td>
                @endif
                @if($order->getTrackUrl())
                    <td>
                        @if ($order->getShippingChannel()->getAttribute('api') !== 'zipto_exp' && $order->getShippingChannel()->getAttribute('api') !== 'osm')
                        {{ link_to($order->getTrackUrl(), 'Track', ['target' => '_blank']) }}
                        @endif
                    </td>
                @endif
                @if(!empty($order->sku_info))
                    <td>{{ $order->sku_info }}</td>
                @endif
            </tr>
        </tbody>
    </table>
</div>
@endcomponent

@component('components.panel', ['title' => trans('outbound-orders.receiver-information')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead">
            <tr>
                <th>{{trans('outbound-orders.name')}}</th>
                <th>{{trans('outbound-orders.contact-info')}}</th>
                <th>{{trans('outbound-orders.postal-code')}}</th>
                <th>{{trans('outbound-orders.state')}}</th>
                <th>{{trans('outbound-orders.city')}}</th>
                <th>{{trans('outbound-orders.address1')}}</th>
                <th>{{trans('outbound-orders.address2')}}</th>
                @if(!empty($order->shipTo->street3))
                    <th>{{trans('outbound-orders.address3')}}</th>
                @endif
            </tr>
        </thead>
        <tbody class="ant-table-tbody">
            <td>{{ $order->shipTo->contact_name }}</td>
            <td>{{ $order->shipTo->phone }}</td>
            <td>{{ $order->shipTo->postal_code }}</td>
            <td>{{ $order->shipTo->state }}</td>
            <td>{{ $order->shipTo->city }}</td>
            <td>{{ $order->shipTo->street1 }}</td>
            <td>{{ $order->shipTo->street2 }}</td>
            @if(!empty($order->shipTo->street3))
                <td>{{ $order->shipTo->street3 }}</td>
            @endif
        </tbody>
    </table>
@endcomponent

@include('components.price-table', ['priceTable' => $order->userViewPriceTable(), 'hideDiscount' => true])

@component('components.panel', ['title' => trans('outbound-orders.outbound-order-commodities')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead">
            <tr>
                <th>{{trans('outbound-orders.barcode')}}</th>
                <th>SKU</th>
                <th>{{trans('outbound-orders.chinese-name')}}</th>
                <th>{{trans('outbound-orders.english-name')}}</th>
                <th>{{trans('outbound-orders.quantity-required')}}</th>
                <th>{{trans('outbound-orders.quantity-in-stock')}}</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody">
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->commodity->barCode }}</td>
                <td>{{ $item->commodity->SKU }}</td>
                <td>{{ $item->commodity->declareChineseName }}</td>
                <td>{{ $item->commodity->declareEnglishName }}</td>
                <td>{{ $item->count }}</td>
                <td>{{ $item->commodity->totalCountByWarehouse($order->warehouse_id) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endcomponent