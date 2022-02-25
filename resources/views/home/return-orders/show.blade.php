@component('components.panel', ['title' => trans('return-orders.shipping-order-information')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <th>{{trans('app.user-id')}}</th>
            <th>{{trans('return-orders.order-id')}}</th>
            <th>{{trans('return-orders.shipping-method')}}</th>
            <th>{{trans('return-orders.tracking-number')}}</th>
            <th>{{trans('return-orders.status')}}</th>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ $order->user_id }}</td>
            <td>{{ $order->orderId }}</td>
            <td>{{ $order->shipping_channel_key }}</td>
            <td>{{ $order->tracking_no }}</td>
            <td>{{ $order->humanState() }}</td>
        </tbody>
    </table>
    <?php $extendInfo = $order->extend_info; ?>
    @if($extendInfo)
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
            <th>计费重(g)</th>
            <th>计费长(cm)</th>
            <th>计费宽(cm)</th>
            <th>计费高(cm)</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ isset($extendInfo['actualWeight']) ? (float)$extendInfo['actualWeight'] : '-' }}</td>
            <td>{{ isset($extendInfo['actualLength']) ? (float)$extendInfo['actualLength'] : '-' }}</td>
            <td>{{ isset($extendInfo['actualWidth']) ? (float)$extendInfo['actualWidth'] : '-' }}</td>
            <td>{{ isset($extendInfo['actualHeight']) ? (float)$extendInfo['actualHeight'] : '-' }}</td>
        </tbody>
    </table>
    @endif
@endcomponent

@component('components.panel', ['title' => trans('return-orders.sender-information')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <th>{{trans('return-orders.name')}}</th>
            <th>{{trans('return-orders.contact-info')}}</th>
            <th>{{trans('return-orders.postal-code')}}</th>
            <th>{{trans('return-orders.state')}}</th>
            <th>{{trans('return-orders.city')}}</th>
            <th>{{trans('return-orders.address1')}}</th>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ $order->shipFrom->contact_name }}</td>
            <td>{{ $order->shipFrom->phone }}</td>
            <td>{{ $order->shipFrom->postal_code }}</td>
            <td>{{ $order->shipFrom->state }}</td>
            <td>{{ $order->shipFrom->city }}</td>
            <td>{{ $order->shipFrom->street1 }}</td>
        </tbody>
    </table>
@endcomponent

@include('components.price-table', ['priceTable' => $order->priceTable ])

@component('components.panel', ['title' => trans('return-orders.return-order-commodities')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
        <tr>
            <th>{{trans('return-orders.barcode')}}</th>
            <th>SKU</th>
            <th>{{trans('return-orders.chinese-name')}}</th>
            <th>{{trans('return-orders.english-name')}}</th>
            <th>{{trans('return-orders.amount')}}</th>
        </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->commodity->barCode }}</td>
                <td>{{ $item->commodity->SKU }}</td>
                <td>{{ $item->commodity->declareChineseName }}</td>
                <td>{{ $item->commodity->declareEnglishName }}</td>
                <td>{{ $item->count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endcomponent
