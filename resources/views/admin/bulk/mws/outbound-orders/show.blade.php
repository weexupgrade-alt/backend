@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => $order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING) ? __('确认Tracking') : __('发货')])
        @component('components.box')
            @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING))
                <a class="ivu-btn ivu-btn-primary" href="{{ route('admin.mws-bulk-outbound-orders.get-label', $order) }}" data-method="POST" data-disable-with="请等待...">{{  __('自动获取Tracking') }}</a>
            @endif
            <div style="margin-top: 10px"></div>
            @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP))
                <button class="ivu-btn ivu-btn-primary pop-form" data-href="{{ route('admin.mws-bulk-outbound-orders.edit', $order) }}">{{ __('设置托盘数量') }}</button>
            @endif

            <div style="margin-top: 10px"></div>

            @include('bulk.outbound-orders.partials.order', ['order' => $order])

            <a href="{{ route('admin.bulk-outbound-orders.get-labels', $order) }}" target="_blank" class="ivu-btn ivu-btn-primary" style="margin-bottom: 5px">打印Label</a>


            @foreach($order->deliveries as $index => $delivery)
                @component('components.panel', ['title' => __('发货信息') . ($index + 1), 'type' => 'success'])
                    @if ($order->is_mws)
                        @include('bulk.outbound-orders.partials.mws-delivery', [
                            'delivery' => $delivery
                        ])
                    @else
                        @include('bulk.outbound-orders.partials.delivery', [
                            'delivery' => $delivery
                        ])
                    @endif

                    @include('bulk.outbound-orders.partials.items', [
                        'delivery' => $delivery
                    ])

                    @component('components.panel', ['title' => __('分箱结果')])
                        <div class="row">
                            @foreach($delivery->boxes as $index => $box)
                                <div class="el-card col" style="min-width: 200px; float: left; margin-left: 10px;">
                                    <div class="el-card__header">
                                        {{ __('箱子')}} {{ $index + 1 }}
                                        @include('components.attribute-table', [
                                           'resource' => $box,
                                           'columns' => [
                                               [
                                                   'title' => __('重量'),
                                                   'key' => 'weight'
                                               ],
                                               [
                                                   'title' => __('运费'),
                                                   'key' => 'base_shipping_charge'
                                               ],
                                               [
                                                   'title' => 'Tracking',
                                                   'key' => 'tracking_no'
                                               ],
                                               [
                                                    'title' => 'Label',
                                                    'render' => function($item) {
                                                        if ($item->label_image_url) {
                                                            return link_to($item->label_image_url, 'Label', ['target' => '_blank']);
                                                        }
                                                    }
                                               ]
                                           ]
                                       ])
                                        <button class="ivu-btn ivu-btn-primary edit-box-tracking pop-form" data-href="{{ route('admin.mws-bulk-outbound-order-delivery-boxes.edit-tracking', ['id' => $box->id]) }}"> {{ __('上传箱子Tracking') }}</button>

                                    </div>
                                    @include('partials.resource-list-table', [
                                        'resources' => $box->items,
                                        'columns' => [
                                            [
                                                'title' => 'SKU',
                                                'key' => 'SKU'
                                            ],
                                            [
                                                'title' => __('数量'),
                                                'key' => 'count'
                                            ]
                                        ]
                                    ])
                                </div>
                            @endforeach
                        </div>
                    @endcomponent

                @endcomponent
                <div style="margin-top: 10px"></div>
            @endforeach

            @include('components.price-table', ['priceTable' => $order->price_table])
            @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING))
                <a href="{{ route('admin.mws-bulk-outbound-orders.change-state', ['id' => $order->id, 'event' => 'confirm-tracking']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info">确认Tracking</a>
            @endif

            @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP))
                <a href="{{ route('admin.mws-bulk-outbound-orders.change-state', ['id' => $order->id, 'event' => 'confirm-ship']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info">确认发货</a>
            @endif
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".pop-form").click(function () {
                var title = $(this).text();
                $.get($(this).data('href'), function (res) {
                    bootbox.dialog({
                        size: 'large',
                        title: title,
                        message: res,
                        onEscape: true,
                    })
                });
            });
        });
    </script>
@endsection
