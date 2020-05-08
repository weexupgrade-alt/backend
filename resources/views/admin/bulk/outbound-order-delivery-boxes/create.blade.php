@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('大宗订单分箱')])
        @component('components.box')
            @foreach($order->deliveries as $index => $delivery)
                @component('components.panel', ['title' => __('发货信息') . ($index + 1), 'type' => 'success'])

                    @component('components.panel', ['title' => __('地址信息')])
                        @include('components.attribute-table', [
                            'resource' => $delivery,
                            'columns' => [
                                [
                                    'title' => __('仓库编码'),
                                    'key' => 'warehouse_code'
                                ]
                            ]
                        ])
                    @endcomponent

                    @component('components.panel', ['title' => __('货物信息')])
                        <table class="table table-bordered">
                            <thead>
                            <tr>
                                <th>SKU</th>
                                <th>{{ __('数量') }}</th>
                                <th>{{ __('条码') }}</th>
                                <th>{{ __('新条码') }}</th>
                                <th>{{ __('库存总数') }}</th>
                                <th>{{ __('库存信息') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($delivery->items as $item)
                                <tr>
                                    <td>{{ $item->commodity->SKU }}</td>
                                    <td>{{ $item->count }}</td>
                                    <td>{{ $item->commodity->barCode }}</td>
                                    <td>{{ $item->new_barcode }}</td>
                                    <td>{{ $item->commodity->storageCountByWarehouseId($order->warehouse_id) }}</td>
                                    <td>
                                        @foreach($item->commodity->storageItems as $storageItem)
                                            @if ($storageItem->count > 0)
                                                {{ $storageItem->box->tracking_no }} : {{ $storageItem->box->container->container_id }} : {{ $storageItem->count }}；
                                            @endif
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endcomponent

                    @component('components.panel', ['title' => __('分箱')])
                        <sub-box
                                :delivery-items='{{ $delivery->items->toJson() }}'
                                :packing-materials='{{ \App\PackingMaterial::all()->toJson() }}'
                                :init-boxes='{{ $delivery->boxes->toJson() }}'
                                save-url="{{ route('admin.bulk-delivery-boxes.store', ['delivery_id' => $delivery->id]) }}"
                                update-url="{{ route('admin.bulk-delivery-boxes.update', ['id' => '$id', 'delivery_id' => $delivery->id]) }}"
                                delete-url="{{ route('admin.bulk-outbound-order-delivery-boxes.delete-all', $delivery->id) }}"

                        ></sub-box>
                    @endcomponent
                @endcomponent
                <div style="margin-top: 10px"></div>
            @endforeach
            <a href="{{ route('admin.bulk-outbound-orders.subBox', ['id' => $order->id]) }}" data-method="POSt" data-disable-with="确认中..." class="btn btn-primary">{{ __('确认完成分箱') }}</a>
        @endcomponent
    @endcomponent
@endsection
