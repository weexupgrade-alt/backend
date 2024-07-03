<title>大宗出库 {{$order->orderId}} 拣货单</title>

<style>
.print-table {
    display:flex;
    justify-content:center;
    align-items:center;
}
table
{
    border-collapse: collapse;
    border-spacing: 0px;
    align-items: center;
}
table, th, td
{
    padding: 5px;
    border: 1px solid black;
    text-align: center;
}
</style>

<div class="print-table">
    <table>
        <caption><h3>大宗出库 {{$order->orderId}} 拣货单</h3></caption>
        <thead>
            <tr>
                <th width="150">条码</th>
                <th width="100">发货储位区域</th>
                <th width="100">储位</th>
                <th width="100">数量</th>
                <th width="100">库存</th>
            </tr>
        <thead>
        <tbody>
        @foreach ($pickLists as $key => $backlog)
            <tr>
                <td>{{ $backlog->commodity()->first()->barCode }}</td>
                <td>{{ $backlog->storage_area == \App\Warehouse::AREA_RACK ? '流通区' : '密集区' }}</td>
                <td>{{ $backlog->container()->first()->join_container_id }}</td>
                <td>{{ $backlog->count }}</td>
                <td>{{ $backlog->container->total_mounted_count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
