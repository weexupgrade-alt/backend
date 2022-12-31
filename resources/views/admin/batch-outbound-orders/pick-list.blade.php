<title>小包分拣单 {{$id}} 拣货单</title>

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
        <caption><h3>小包分拣单 {{$id}} 拣货单</h3></caption>
        <thead>
            <tr>
                <th width="150">条码</th>
                <th width="100">数量</th>
                <th width="100">储位</th>
                <th width="100">库存</th>
            </tr>
        <thead>
        <tbody>
        @foreach ($pickLists as $key => $pickList)
            <tr>
                <td>{{ $pickList['barCode'] }}</td>
                <td>{{ $pickList['count'] }}</td>
                <td>{{ $pickList['storageContainerId'] }}</td>
                <td>{{ $pickList['totalCount'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
