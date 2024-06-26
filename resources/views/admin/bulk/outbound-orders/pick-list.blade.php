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
                <th width="100">数量</th>
                <th width="100">储位区域</th>
                <th width="100">储位ID</th>
                <th width="150">Tracking</th>
                <th width="150">扫描时间</th>
                <th width="100">库存</th>
            </tr>
        <thead>
        <tbody>
        @foreach ($commodities as $key => $commodity)
            @php
                $index = 0;
                $remain = $commodity["sum"];
                $pickTurnsZero = 0;
            @endphp
            @if ($commodity["storageSum"] == 0 || empty($commodity["storages"]))
                <tr>
                    <td>{{ $commodity["commodity"]->barCode }}</td>
                    <td>{{ $commodity["sum"] }}/{{ $commodity["storageSum"] }}</td>
                    <td>N/A</td>
                    <td>N/A</td>
                    <td>N/A</td>
                    <td>N/A</td>
                    <td>N/A</td>
                </tr>
            @else
                @foreach ($commodity["storages"] as $storage)
                    @php
                        $mounted_count = $storage->mounted_count;
                        $rowspan = count($commodity['storages']);

                        if ($remain > 0 && $remain < $mounted_count) {
                            $pick = $remain;
                        } elseif ($remain <= 0) {
                            $pick = 0;
                            $pickTurnsZero++;
                        } else {
                            $pick = $mounted_count;
                        }

                        $remain -= $mounted_count;

                        $scanedAtFormat = 'N/A';
                        if ($storage->box->entryBox) {
                            $scanedAt = $storage->box->entryBox->entry->scan_order_at;
                            if ($scanedAt) {
                                $scanedAtFormat = \Carbon\Carbon::parse($scanedAt)->format('Y-m-d');
                            }
                        }
                    @endphp
                    <tr>
                        @if ($index == 0)
                        <td rowspan="{{$rowspan}}">{{ $commodity["commodity"]->barCode }}</td>
                        <td rowspan="{{$rowspan}}">{{ $commodity["sum"] }}/{{ $commodity["storageSum"] }}</td>
                        @endif
                        @if ($pickTurnsZero <= 2)
                        <td>{{ $storage->box->container->storage_area }}</td>
                        <td>{{ $storage->join_container_id }}</td>
                        @if($storage->box->boxId)
                        <td>{{ $storage->box->boxId }}</td>
                        @else
                        <td>{{ $storage->box->tracking_no }}</td>
                        @endif
                        <td>{{ $scanedAtFormat }}</td>
                        <td>{{ $pick }}/{{ $storage->mounted_count }}</td>
                        @endif
                    </tr>
                    @php
                    $index++;
                    @endphp
                @endforeach
            @endif
        @endforeach
        </tbody>
    </table>
</div>
