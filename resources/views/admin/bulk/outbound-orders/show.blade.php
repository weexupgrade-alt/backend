@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => $order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING) ? __('确认Tracking') : __('发货')])
        @component('components.box')
            <div class="ant-card" style="height: 100%;">
                <div class="ant-card-body" style="padding: 15px;">
                    @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING))
                        <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.bulk-outbound-orders.get-label', $order) }}" data-method="POST" data-disable-with="请等待...">{{  __('自动获取Tracking') }}</a>
                    @endif
                    @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP) || $order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING)   )
                        <button class="ivu-btn ivu-btn-primary ivu-btn-small pop-form" data-href="{{ route('admin.bulk-outbound-orders.edit', $order) }}">{{ __('设置托盘数量') }}</button>
                    @endif
                    <div style="margin-top: 20px"></div>

                    @include('bulk.outbound-orders.partials.order', ['order' => $order])

                    <a href="{{ route('admin.bulk-outbound-orders.get-labels', $order) }}" target="_blank" class="ivu-btn ivu-btn-primary" style="margin-bottom: 20px">打印Label</a>

                    @if ($order->canPrintBatch())
                    <a href="{{ route('admin.bulk-outbound-orders.print-pick-list', $order) }}" target="_blank" class="ivu-btn ivu-btn-primary" style="margin-bottom: 20px">打印拣货单</a>
                    @endif
                    @if ($order->canPrintSubBox())
                    <a href="{{ route('admin.bulk-outbound-orders.print-subbox-list', $order) }}" target="_blank" class="ivu-btn ivu-btn-primary" style="margin-bottom: 20px">打印分箱单</a>
                    @endif

                    @foreach($order->deliveries as $index => $delivery)
                        @component('components.panel', ['title' => __('发货信息') . ($index + 1), 'type' => 'success'])
                            @include('bulk.outbound-orders.partials.delivery', [
                                'delivery' => $delivery
                            ])

                            @include('bulk.outbound-orders.partials.items', [
                                'delivery' => $delivery
                            ])

                            @component('components.panel', ['title' => __('分箱结果')])
                                @if ($delivery->boxes->isEmpty())
                                    <div>暂无分箱</div>
                                @else
                                    <button class="ivu-btn ivu-btn-primary ivu-btn-small edit-box-tracking pop-form" data-href="{{ route('admin.bulk-outbound-order-deliveries.batch-edit-tracking', ['id' => $delivery->id]) }}">
                                        {{ __('快速填写Tracking') }}
                                    </button>
                                    <div class="row">
                                        @foreach($delivery->boxes()->orderBy('id','asc')->get() as $index => $box)
                                            <div class="el-card col" style="width: 500px; height:300px; overflow-y: auto; float: left; margin: 10px 0 0 10px;">
                                                <div class="el-card__header">
                                                    <div style="padding-bottom:10px;">{{ __('箱子')}} {{ $index + 1 }}</div>

                                                    <button class="ivu-btn ivu-btn-primary ivu-btn-small edit-box-tracking pop-form" style="margin: 10px 0;" data-href="{{ route('admin.bulk-outbound-order-delivery-boxes.edit-tracking', ['id' => $box->id]) }}">
                                                        {{ __('上传箱子Tracking') }}
                                                    </button>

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
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            @endcomponent
                        @endcomponent
                        <div style="margin-top: 10px"></div>
                    @endforeach

                    @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP))
                        <button class="ivu-btn ivu-btn-primary ivu-btn-small create-addtion-price pop-form" data-href="{{ route('admin.bulk-outbound-orders.create-addtion-price', ['id' => $order->id]) }}">添加费用</button>
                        <div style="margin-top: 20px"></div>
                    @endif

                    @include('components.addtion-price-table', ['priceTable' => $order->addtion_price_table])

                    @include('components.price-table', ['priceTable' => $order->price_table])

                    @if($order->remark)
                        @component('components.panel', ['title' => __('备注信息')])
                            <div>{{$order->remark}}</div>
                        @endcomponent
                    @endif

                    @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING))
                        <a href="{{ route('admin.bulk-outbound-orders.change-state', ['id' => $order->id, 'event' => 'confirm-tracking']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info">确认Tracking</a>
                    @endif

                    @if ($order->isState(App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP))
                        @if (!$order->user->hasEnoughAmount($order->price_table['sum']))
                            <button class="btn btn-info" disabled>确认发货</button>
                        @else
                            <a href="{{ route('admin.bulk-outbound-orders.change-state', ['id' => $order->id, 'event' => 'confirm-ship']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info" >确认发货</a>
                        @endif
                    @endif
                </div>
            </div>
        @endcomponent
    @endcomponent
@endsection

@section('css')
<style>
    .el-card__header {
        padding: 10px !important;
    }
</style>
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
