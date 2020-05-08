@component('components.panel-sub', ['title' => __('货物信息')])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead">
        <tr>
            <th>SKU</th>
            <th>{{ __('commodities.barcode') }}</th>
            <th>{{ __('数量') }}</th>
            <th>{{ __('新条码') }}</th>
        </tr>
        </thead>
        <tbody class="ant-table-tbody">
        @foreach($delivery->items as $item)
            <tr>
                <td>{{ $item->commodity->SKU }}</td>
                <td> {{ $item->commodity->barCode }}</td>
                <td>{{ $item->count }}</td>
                <td>{{ $item->new_barcode }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endcomponent