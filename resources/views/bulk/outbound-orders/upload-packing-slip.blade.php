@extends('layouts.bulk')

@section('content')
    @component('components.content-page', ['title' => '上传箱唛'])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 15px;">
            {{ csrf_field() }}
            @foreach($order->deliveries as $index => $delivery)
                @component('components.panel', ['title' => '发货信息' . ($index + 1), 'type' => 'success'])
                    @if ($order->type == \App\BulkOutboundOrder::TYPE_FBA && \Auth::user()->isMws())
                        <a class="view-button ivu-btn ivu-btn-primary" href="{{ route('bulk.outbound-orders.get-packing-slip', ['id' => $delivery->id]) }}">获取箱唛</a>
                    @endif
                    <a class="view-button ivu-btn ivu-btn-primary pop-form" data-href="{{ route('bulk.outbound-order-deliveries.edit', ['id' => $delivery->id]) }}">上传箱唛</a>
                    <div style="margin-top: 10px;"></div>
                    @include('bulk.outbound-orders.partials.delivery', [
                        'delivery' => $delivery
                    ])

                    @include('bulk.outbound-orders.partials.items', [
                        'delivery' => $delivery
                    ])

                    @component('components.panel', ['title' => '分箱结果'])
                        @if ($delivery->isCustomChannel() || $delivery->is_partnered)
                            <button class="ivu-btn ivu-btn-primary ivu-btn-small edit-box-tracking pop-form" data-href="{{ route('bulk.outbound-order-deliveries.batch-edit-tracking', ['id' => $delivery->id]) }}">
                                {{ __('快速填写Tracking') }}
                            </button>
                        @endif
                        <div class="row">
                            @foreach($delivery->boxes()->orderBy('id','asc')->get() as $index => $box)
                                <div class="el-card col" style="width: 500px; height:300px; overflow-y: auto; float: left; margin: 10px 0 0 10px;">
                                    <div class="el-card__header">
                                        <div style="padding-bottom:10px;">{{ __('箱子')}} {{ $index + 1 }}</div>

                                        @if ($delivery->isCustomChannel() || $delivery->is_partnered)
                                            <button class="ivu-btn ivu-btn-primary ivu-btn-small pop-form" data-href="{{ route('bulk.outbound-order-delivery-boxes.edit', $box) }}">上传tracking</button>
                                            <div style="margin-top: 10px;"></div>
                                        @endif

                                        @include('components.attribute-table', [
                                            'resource' => $box,
                                            'columns' => [
                                                [
                                                    'title' => '重量',
                                                    'key' => 'weight'
                                                ],
                                                [
                                                    'title' => '运费',
                                                    'key' => 'base_shipping_charge'
                                                ],
                                                [
                                                    'title' => 'Tracking',
                                                    'key' => 'tracking_no'
                                                ],
                                                [
                                                        'title' => '类型',
                                                        'key' => 'type'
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

                                        <div style="margin-top: 10px;"></div>

                                        @include('partials.resource-list-table', [
                                            'resources' => $box->items,
                                            'columns' => [
                                                [
                                                    'title' => 'SKU',
                                                    'key' => 'SKU'
                                                ],
                                                [
                                                    'title' => '数量',
                                                    'key' => 'count'
                                                ]
                                            ]
                                        ])
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endcomponent
                @endcomponent
                <div style="margin-top: 10px"></div>
            @endforeach
                <a href="{{ route('bulk.outbound-orders.change-state', ['id' => $order->id, 'event' => 'confirm-packing-slip']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info">确认上传完成</a>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection

@section('css')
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
                        onEscape: true
                    });
                });
            });
        });
    </script>
@endsection