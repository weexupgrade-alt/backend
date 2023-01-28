@component('components.panel', ['title' => '订单信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
            <th>客户ID</th>
            <th style="min-width:80px;">订单号</th>
            <th>运输方式</th>
            <th>订单重量(g)</th>
            <th>跟踪号</th>
            <th>订单状态</th>
            @if($order->hasScanOrderAt())
                <th>扫描出库时间</th>
            @endif
            <th>Label</th>
            @if($order->getTrackUrl())
                <th>Track</th>
            @endif
            @if(!empty($order->sku_info))
                <th>SKU info</th>
            @endif
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ $order->user_id }}</td>
            <td>{{ $order->orderId }}</td>
            <td>{{ $order->shipping_channel_key }}</td>
            <td>{{ $order->weight }}</td>
            <td>{{ $order->tracking_no }}</td>
            <td>{{ $order->humanState() }}</td>
            @if($order->hasScanOrderAt())
                <td>
                    @if(is_null($order->scan_order_at))
                        {{ $order->updated_at }}
                    @else
                        {{ $order->scan_order_at }}
                    @endif
                </td>
            @endif
            <td>
                @if($order->label_image_url)
                    @if($order->isUserDefinedChannelOrder())
                        <a target="_blank" href="{{ $order->label_image_url }}">Label</a>
                    @else

                        @if(str_contains($order->label_image_url, 'label-of-pdfs'))
                            <a target="_blank" href="{{ $order->label_image_url }}">Label</a>
                        @else
                            <a target="_blank" href="{{ route('images-to-pdf', ['image-urls' => $order->printLabelImages()]) }}">Label</a>
                        @endif
                    @endif
                @endif
            </td>
            @if($order->getTrackUrl())
                <td>
                    {{ link_to($order->getTrackUrl(), 'Track', ['target' => '_blank']) }}
                </td>
            @endif
            @if(!empty($order->sku_info))
                <td>{{ $order->sku_info }}</td>
            @endif
        </tbody>
    </table>
    <?php $chargedMeta = $order->charged_meta; ?>
    @if($chargedMeta && isset($chargedMeta['weight_unit']))
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
            <th>产品重(g)</th>
            <th>体积重(g)</th>
            <th>实重(g)</th>
            <th>计费重({{$chargedMeta['weight_unit']}})</th>
            <th>计费长(cm)</th>
            <th>计费宽(cm)</th>
            <th>计费高(cm)</th>
            <th>是否过长</th>
            <th>是否过重</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ (float)$chargedMeta['items_weight'] }}</td>
            <td>{{ (float)$chargedMeta['volume_weight'] }}</td>
            <td>{{ (float)$chargedMeta['actual_weight'] }}</td>
            <td>{{ (float)$chargedMeta['weight'] }}</td>
            <td>{{ (float)$chargedMeta['length'] }}</td>
            <td>{{ (float)$chargedMeta['width'] }}</td>
            <td>{{ (float)$chargedMeta['height'] }}</td>
            <td>{{ $chargedMeta['over_long'] ? '是' : '否' }}</td>
            <td>{{ $chargedMeta['over_weight'] ? '是' : '否'}}</td>
        </tbody>
    </table>
    @endif
@endcomponent

@component('components.panel', ['title' => '收件人信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
            <tr>
            <th>国家</th>
            <th>姓名</th>
            <th>电话</th>
            <th>邮编</th>
            <th>州</th>
            <th>城市</th>
            <th>地址1</th>
            <th>地址2</th>
            <th>地址3</th>
            </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
            <td>{{ $order->shipTo->country }}</td>
            <td>{{ $order->shipTo->contact_name }}</td>
            <td>{{ $order->shipTo->phone }}</td>
            <td>{{ $order->shipTo->postal_code }}</td>
            <td>{{ $order->shipTo->state }}</td>
            <td>{{ $order->shipTo->city }}</td>
            <td>{{ $order->shipTo->street1 }}</td>
            <td>{{ $order->shipTo->street2 }}</td>
            <td>{{ $order->shipTo->street3 }}</td>
        </tbody>
    </table>
@endcomponent

@include('components.price-table', ['class' => 'wrapline', 'priceTable' => $order->price_table])

@component('components.panel', ['title' => '需求货物信息'])
    <table style="word-break:break-word;width:100%;">
        <thead class="ant-table-thead wrapline">
        <tr>
            <th>条码</th>
            <th>SKU</th>
            <th>申报中文名称</th>
            <th>申报英文名称</th>
            <th>图片</th>
            @unless(request()->input('hideInventory'))
                <th>是否缺货</th>
                <th>库存数量</th>
                <th>其它订单分拣占用数量</th>
            @endunless
            <th>需求数量</th>
        </tr>
        </thead>
        <tbody class="ant-table-tbody wrapline">
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->commodity->barCode }}</td>
                <td>{{ $item->commodity->SKU }}</td>
                <td>{{ $item->commodity->declareChineseName }}</td>
                <td>{{ $item->commodity->declareEnglishName }}</td>
                <td>
                    @if($item->imageUrl)
                        <img src="{{ $item->imageUrl }}?imageView2/2/w/100/h/80" />
                    @endif
                </td>
                @unless(request()->input('hideInventory'))
                    <td>
                        @if($order->stock_sufficiency)
                            <span class="label label-success">有货</span>
                        @else
                            <span class="label label-danger">缺货</span>
                        @endif
                    </td>
                    <td>
                        {{ $item->commodity->totalCountByWarehouse($order->warehouse_id) }}
                    </td>
                    <td>
                        {{ $item->otherSortingCount() }}
                    </td>
                @endunless
                <td>{{ $item->count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endcomponent
