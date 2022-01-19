@component('components.panel', ['title' => '订单信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
                <th>客户ID</th>
                <th>订单号</th>
                <th>运输方式</th>
                <th>跟踪号</th>
                <th>订单状态</th>
                <th>Label</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <tr>
                <td>{{ $order->user_id }}</td>
                <td>{{ $order->orderId }}</td>
                <td>{{ $order->shipping_channel_key }}</td>
                <td>{{ $order->tracking_no }}</td>
                <td>{{ $order->humanState() }}</td>
                <td><a target="_blank" href="{{ $order->label_image_url }}">Label</a></td>
            </tr>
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


@component('components.panel', ['title' => '发件人信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
                <th>姓名</th>
                <th>电话</th>
                <th>邮编</th>
                <th>州</th>
                <th>城市</th>
                <th>地址1</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <tr>
                <td>{{ $order->shipFrom->contact_name }}</td>
                <td>{{ $order->shipFrom->phone }}</td>
                <td>{{ $order->shipFrom->postal_code }}</td>
                <td>{{ $order->shipFrom->state }}</td>
                <td>{{ $order->shipFrom->city }}</td>
                <td>{{ $order->shipFrom->street1 }}</td>
            </tr>
        </tbody>
    </table>
@endcomponent


@include('components.price-table', ['priceTable' => $order->priceTable ])

@component('components.panel', ['title' => '退货货物信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
                <th>条码</th>
                <th>SKU</th>
                <th>申报中文名称</th>
                <th>申报英文名称</th>
                <th>数量</th>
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
