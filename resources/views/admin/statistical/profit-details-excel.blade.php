{{-- wait to deleted --}}
<table>
    <thead>
    <tr>
        <th>结算日</th>
        <th>客户ID</th>
        <th>小包订单数</th>
        <th>小包订单处理费总额</th>
        <th>小包订单提成总额</th>
        <th>大宗订单数</th>
        <th>大宗订单运费总额</th>
        <th>大宗订单包材费总额</th>
        <th>大宗订单换标费总额</th>
        <th>大宗订单自提费总额</th>
        <th>大宗订单处理费总额</th>
        <th>大宗订单提成总额</th>
        <th>大宗储位费总额</th>
        <th>大宗储位费提成总额</th>
    </tr>
    </thead>
    <tbody>
    @foreach($profits as $item)
        <tr>
            <td>{{ \Carbon\Carbon::parse($item->planed_at)->format("Y-m-d") }}</td>
            <td>{{ $item->user_id }}</td>
            <td>{{ $item->detail_table->OutboundOrderCount }}</td>
            <td>{{ $item->detail_table->OutboundOrderHandlerCharge }}</td>
            <td>{{ $item->detail_table->OutboundOrderProfitAmount }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderCount }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderShippingCharge }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderPackingCharge }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderTagCharge }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderPickUpSelfCharge }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderHandlerCharge }}</td>
            <td>{{ $item->detail_table->BulkOutboundOrderProfitAmount }}</td>
            <td>{{ $item->detail_table->BulkWarehouseStorageCharge }}</td>
            <td>{{ $item->detail_table->BulkWarehouseStorageProfitAmount }}</td>
        </tr>
    @endforeach
    </tbody>
</table>