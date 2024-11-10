<title>大宗出库 {{$order->orderId}} 分箱单</title>

<style>
    .print-table {
        display: flex;
        justify-content: center;
        align-items: center;
    }

    table {
        border-collapse: collapse;
        border-spacing: 0px;
        align-items: center;
    }

    table, th, td {
        padding: 5px;
        border: 1px solid black;
        text-align: center;
    }
</style>

<div class="print-table">
    <table>
        <caption><h3>大宗出库 {{$order->orderId}} 分箱单</h3></caption>
        <thead>
        <tr>
            <th width="200">箱子ID</th>
            <th width="200">SKU</th>
            <th width="150">旧条码</th>
            <th width="150">新条码</th>
            <th width="60">数量</th>
        </tr>
        <thead>
        <tbody>

        @php
            $boxNo = 1;
            // 在循环箱子之前，先准备好所有新条码的数据
            $allNewBarcodes = [];

            // 并收集所有新条码
            foreach ($boxes as $boxId => $items) {
                foreach ($items as $item) {
                    if (!empty($item['new_barcodes'])) {
                        $barcode = $item['commodity']->barCode;
                        if (!isset($allNewBarcodes[$barcode])) {
                            $allNewBarcodes[$barcode] = [];
                        }
                        foreach ($item['new_barcodes'] as $new_barcode) {
                            $allNewBarcodes[$barcode][] = [
                                'barcode' => $new_barcode->new_barcode,
                                'count' => $new_barcode['count'],
                                'remaining' => $new_barcode['count']
                            ];
                        }
                    }
                }
            }
        @endphp
        @foreach ($boxes as $boxId => $items)
            @php
                $index = 0;
            @endphp
            @foreach ($items as $item)
                <tr>
                    @if($index == 0)
                        <td rowspan="{{count($items)}}">箱子{{ $boxNo }}</td>
                    @endif
                    <td>{{ $item['commodity']->SKU }}</td>
                    <td>{{ $item['commodity']->barCode }}</td>
                    <td>
                        @php
                            $itemQuantity = $item['sum'];
                            $remainingQuantity = $itemQuantity;
                            $allocatedBarcodes = [];
                            $barcode = $item['commodity']->barCode;

                            if (isset($allNewBarcodes[$barcode])) {
                                foreach ($allNewBarcodes[$barcode] as &$currentNewBarcode) {
                                    if ($currentNewBarcode['remaining'] > 0 && $remainingQuantity > 0) {
                                        $allocateCount = min($currentNewBarcode['remaining'], $remainingQuantity);

                                        $allocatedBarcodes[] = [
                                            'barcode' => $currentNewBarcode['barcode'],
                                            'count' => $allocateCount
                                        ];

                                        $currentNewBarcode['remaining'] -= $allocateCount;
                                        $remainingQuantity -= $allocateCount;
                                    }

                                    if ($remainingQuantity == 0) {
                                        break;
                                    }
                                }
                            }
                        @endphp

                        @foreach ($allocatedBarcodes as $allocated)
                            {{ $allocated['barcode'] }} * {{ $allocated['count'] }}<br>
                        @endforeach
                    </td>
                    <td>{{ $item['sum'] }}</td>
                </tr>
                @php
                    $index++;
                @endphp
            @endforeach
            @php
                $boxNo++;
            @endphp
        @endforeach
        </tbody>
    </table>
</div>
