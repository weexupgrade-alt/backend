<div style="width: 100%">
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
        <tr>
            <th>订单号</th>
            <th>追踪号</th>
            <th>条码</th>
            <th>SKU</th>
            <th>申报中文名称</th>
            <th>申报英文名称</th>
            <th>需求数量</th>
            <th>库存总数</th>
            {{-- <th>密集区数量</th> --}}
        </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
        @foreach ($batchOrder->orders as $order)
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $order->orderId }}</td>
                    <td>{{ $order->tracking_no }}</td>
                    <td>{{ $item->commodity->barCode }}</td>
                    <td>{{ $item->commodity->SKU }}</td>
                    <td>{{ $item->commodity->declareChineseName }}</td>
                    <td>{{ $item->commodity->declareEnglishName }}</td>
                    <td>{{ $item->count }}</td>
                    <td>{{ $item->commodity->totalCountByWarehouse($order->warehouse_id) }}</td>
                    {{-- <td>{{ $item->commodity->stackCountByWarehouse($order->warehouse_id) }}</td> --}}
                </tr>
            @endforeach
        @endforeach

        </tbody>
    </table>
</div>
