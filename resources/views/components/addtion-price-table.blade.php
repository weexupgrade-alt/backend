@component('components.panel', ['title' => '附加费用信息'])
    @if(isset($priceTable['error']))
        <p>{{trans('app.no-charges-information')}} {{ $priceTable['error'] }}</p>
    @else
        <table style="word-break:break-word;width:100%;">
            <thead class="ant-table-thead">
            <tr>
                <th>保留费用名</th>
                <th>附加费用名</th>
                <th>附加费用金额</th>
                <th>附加费用备注</th>
                <th>操作</th>
            </tr>
            <thead>
            <tbody class="ant-table-tbody">
            @foreach ($priceTable as $chargeName => $addtionPrice)
                @foreach ($addtionPrice as $item)
                <tr>
                    <td>{{ $chargeName }}</td>
                    <td>{{ $item['name']}}</td>
                    <td>{{ $item['price']}}</td>
                    <td>{{ $item['remark'] ?? '--' }}</td>
                    <td>
                        <a href="{{ route('admin.bulk-outbound-orders.destroy-addtion-price', ['id' => $order->id, 'charge_name' => $chargeName, 'name' => $item['name']]) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-danger btn-xs" >
                            删除
                        </a>
                    </td>
                </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    @endif
@endcomponent