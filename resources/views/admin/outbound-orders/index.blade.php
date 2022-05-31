@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.outbound_orders_index')])
        @slot('totalcount')
          {{ $orders->total() }}
        @endslot

        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => trans('outbound-orders.all-order-status'),
                        'key' => 'queryState',
                        'value' => $queryState,
                        'collections' => [
                            [App\OutboundOrder::STATE_DRAFT, __('states.draft')],
                            [App\OutboundOrder::STATE_WAITING_FOR_SORT, __('states.waiting_for_sort')],
                            [App\OutboundOrder::STATE_SORTING, __('states.sorting')],
                            [App\OutboundOrder::STATE_SORTED, __('states.sorted')],
                            [App\OutboundOrder::STATE_CHARGING, __('states.charging')],
                            [App\OutboundOrder::STATE_FINISHED, __('states.finished')],
                            ['deleted', __('states.deleted')],
                        ]
                    ],
                    [
                        'type' => 'select',
                        'name' => __('outbound-orders.shipping-method'),
                        'key' => 'queryChannel',
                        'value' => $queryChannel,
                        'collections' => \App\ShippingChannel::all()->map(function(\App\ShippingChannel $channel) {
                            return [$channel->getAttribute('key'), $channel->getAttribute('chinese_name')];
                        })
                    ],
                    [
                        'type' => 'select',
                        'name' => __('attributes.multi-items'),
                        'key' => 'queryIsMultiOrder',
                        'value' => $queryIsMultiOrder,
                        'collections' => [
                            ['true', 'Yes'], ['false', 'No']
                        ]
                    ],
                    [
                        'type' => 'date-range',
                        'name' => trans('outbound-orders.created-at'),
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'name' => trans('outbound-orders.order-id') . '/' .trans('outbound-orders.tracking-number'),
                        'key' => 'queryOrderId',
                        'value' => $queryOrderId
                    ],
                    [
                        'name' => 'SKU/' . __('commodities.barcode'),
                        'key' => 'SKU',
                        'value' => $SKU,
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'queryUserId',
                        'value' => $queryUserId
                    ],
                    [
                        'type' => 'select',
                        'name' => '物流状态',
                        'key' => 'queryTrackingStatus',
                        'value' => $queryTrackingStatus,
                        'collections' =>  [
                            ['已取件', '已取件'],
                            ['转运中', '转运中'],
                            ['已接收', '已接收'],
                            ['在途', '在途'],
                            ['外出投递', '外出投递'],
                            ['送达', '送达'],
                        ]
                    ],
                ],
                'buttons' => [
                    [
                        'value' => __('inventory-logs.export-to-excel'),
                        'class' => 'export-button',
                        'enable' => app('admin_permission_guard')->can(Route::currentRouteName().".export-excel", $warehouseId)
                    ]
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => '<input type="checkbox" id="check-all">',
                        'html' => true,
                        'render' => function($item) {
                            return '<input class="checkbox" type="checkbox" data-outbound-order-id="'. $item->id .'">';
                        }
                    ],
                    [
                        'title' => __('actions.actions'),
                        'html' => true,
                        'render' => function($item) {
                            if ($item->order_type == "direct_order") {
                                $viewUrl = route('admin.direct-orders.show', $item);
                            } else {
                                $viewUrl = route('admin.outbound-orders.show', $item);
                            }

                            $viewButton = "<button data-order-url='{$viewUrl}?hideInventory=true' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'> 查看</button>";

                            $deleteUrl = route('admin.outbound-orders.destroy', $item);
                            if (app('admin_permission_guard')->can('admin.outbound-orders.destroy')) {
                                $deleteButton = " <a data-confirm=\"确定作废订单？\" data-method=\"DELETE\" href=\"{$deleteUrl}\" class=\"ivu-btn ivu-btn-error ivu-btn-small\">作废</a>";
                            } else {
                                $deleteButton = ' ';
                            }

                            $editOrderUrl = route('admin.shipping-orders.edit-order-manually', $item);
                            $editPriceButton = " <button data-edit-url='{$editOrderUrl}?orderType=outbound&updateType=price' class='ivu-btn ivu-btn-primary ivu-btn-small edit-order-button'>补充价格信息</button>";
                            $editTrackingButton = " <button data-edit-url='{$editOrderUrl}?orderType=outbound&updateType=tracking' class='ivu-btn ivu-btn-primary ivu-btn-small edit-order-button'>补充物流信息</button>";

                            $res = null;

                            if ($item->canDelete()) {
                                $res =  $viewButton . $deleteButton;
                            } else {
                                $res =  $viewButton;
                            }

                            if ($item->canEditOrderManually()) {
                                if ($item->isUserDefinedChannelOrder()) {
                                    $res .= $editPriceButton;
                                }
                                $res .= $editTrackingButton;
                            }

                            return $res;
                        }
                    ],
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'user_id',
                        'width' => '80px'
                    ],
                    [
                        'title' => __('outbound-orders.order-id'),
                        'key' => 'orderId',
                        'width' => '180px'
                    ],
                    [
                        'title' => __('outbound-orders.tracking-number'),
                        'key' => 'tracking_no'
                    ],
                    [
                        'title' => __('outbound-orders.receiver'),
                        'render' => function($item) {
                            return $item->shipTo->contact_name;
                        }
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($item) {
                            return $item->itemsToDescription('SKU');
                        }
                    ],
                    [
                        'title' => __('outbound-orders.reference-number'),
                        'key' => 'ref_no'
                    ],
                    [
                        'title' => __('outbound-orders.shipping-method'),
                        'key' => 'shipping_channel_key'
                    ],
                    [
                        'title' => __('outbound-orders.state'),
                        'width' => '80px',
                        'render' => function($item) {
                            return $item->shipTo->state;
                        }
                    ],
                    [
                        'title' => __('outbound-orders.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => __('操作进度'),
                        'html' => true,
                        'render' => function($item) {
                            if($item->deleted_at) {
                                return '<span class="label label-danger">'. __('states.deleted').'</span>';
                            }

                            if($item->state == App\OutboundOrder::STATE_DRAFT) {
                                return '<span class="label label-default">'. __('states.draft').'</span>';
                            }elseif($item->state == App\OutboundOrder::STATE_WAITING_FOR_SORT) {
                                return '<span class="label label-info">' . __('states.waiting_for_sort') . '</span>';
                            }else if($item->state == App\OutboundOrder::STATE_SORTING) {
                                return '<span class="label label-info">' . __('states.sorting') . '</span>';
                            }else if($item->state == App\OutboundOrder::STATE_SORTED) {
                                return '<span class="label label-info">' . __('states.sorted') . '</span>';
                            }else if($item->state == App\OutboundOrder::STATE_UNCHARGED) {
                                return '<span class="label label-warning">' . __('states.uncharged') . '</span>';
                            }else if($item->state == App\OutboundOrder::STATE_CHARGING) {
                                return '<span class="label label-warning">' . __('states.charging') . '</span>';
                            }else if($item->state == App\OutboundOrder::STATE_FINISHED) {
                                return '<span class="label label-success">' . __('states.finished') . '</span>';
                            }
                        }
                    ],
                    [
                        'title' => '投递进度',
                        'html' => true,
                        'width' => '150px',
                        'render' => function($item) {
                            if ($item->delivery_info !=='送达') {
                                $today = \Carbon\Carbon::now();
                                $scanAt = \Carbon\Carbon::parse($item->scan_order_at);
                                $subDays = $today->diffInDays($scanAt);

                                if ($subDays > 3) {
                                    return "<span class='label label-danger'>$item->delivery_info</span>" ;
                                }
                                return $item->delivery_info;
                            }
                            return $item->delivery_info;
                        }
                    ],
                    [
                        'title' => '送达时间',
                        'key' => 'delivered_time'
                    ],
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $orders])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('#check-all').change(function(e) {
                var checked = e.target.checked;
                if(checked) {
                    $('.checkbox:enabled').prop('checked', true);
                }else {
                    $('.checkbox:enabled').prop('checked', false);
                }
            });

            $(".view-button").click(function(e) {
                var button = $(this);
                button.attr('disabled', 'disabled');
                button.text('loading..');

                $.get($(this).data('order-url'), function(res) {
                    button.attr('disabled', false);
                    button.text('查看');
                    bootbox.alert({
                        size: 'large',
                        title: '订单详情',
                        message: res
                    })
                });
            });

            $(".edit-order-button").click(function() {
                $.get($(this).data('edit-url'), function(res) {
                    bootbox.alert({
                        size: 'large',
                        title: '补充订单信息',
                        message: res
                    })
                });
            });

            $("button.export-button").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                var ids = $.map($('.checkbox:checked'), function(checkbox){
                    return $(checkbox).data('outbound-order-id');
                });
                newUrl = updateQueryStringParameter(newUrl, 'ids', ids);
                window.open(newUrl);
            });

            $('input[data-type="daterange"]').daterangepicker({
                locale: {
                    format: 'YYYY-MM-DD'
                },
                startDate: "{{ $startDate ? "{$startDate}" : '2017-01-01'}}",
                endDate: {!! $endDate ? "\"{$endDate}\"" : "moment().format('YYYY-MM-DD')" !!} ,
                ranges: {
                    'Today': [moment(), moment()],
                    'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                    'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                    'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                    'This Month': [moment().startOf('month'), moment().endOf('month')],
                    'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
                }
            });
        });
    </script>
@endsection
