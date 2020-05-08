@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => "$viewTitle"])
        @slot('totalcount')
          {{ $orders->total() }}
        @endslot

        @component('components.box')
            <?php
            $buttons = [
                [
                    'value' => trans('outbound-orders.export-to-excel'),
                    'class' => 'export-button',
                ],
            ];
            if ($currentState == 'confirmed') {
                $buttons[] = [
                    'value' => trans('actions.revert-to-draft'),
                    'class' => 'revert-button',
                ];
            }

            if ($currentState == 'draft') {
                $buttons[] = [
                    'value' => trans('app.batch-confirm-order'),
                    'class' => 'confirm-button',
                ];
                $buttons[] = [
                    'value' => trans('app.batch-delete'),
                    'class' => 'ant-btn-danger delete-orders-button',
                ];
            }
            ?>
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => trans('outbound-orders.all-order-status'),
                        'key' => 'currentState',
                        'value' => $currentState,
                        'collections' => [
                            [App\OutboundOrder::STATE_DRAFT, trans('outbound-orders.draft')],
                            ['confirmed', trans('outbound-orders.confirmed')],
                            [App\OutboundOrder::STATE_SORTED, trans('outbound-orders.sorted')],
                            [App\OutboundOrder::STATE_UNCHARGED, trans('outbound-orders.uncharged')],
                            [App\OutboundOrder::STATE_FINISHED, trans('outbound-orders.completed')],
                            ['deleted', trans('outbound-orders.deleted')],
                        ]
                    ],
                    [
                        'name' => trans('outbound-orders.order-id') . '/' . trans('outbound-orders.tracking-number'),
                        'key' => 'queryOrderId',
                        'value' => $queryOrderId
                    ],
                    [
                        'name' => trans('outbound-orders.reference-number'),
                        'key' => 'queryRefNo',
                        'value' => $queryRefNo
                    ],
                    [
                        'name' => trans('outbound-orders.receiver'),
                        'key' => 'queryContactName',
                        'value' => $queryContactName
                    ],
                    [
                        'type' => 'date-range',
                        'name' => trans('outbound-orders.created-at'),
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'name' => 'SKU/' . trans('outbound-orders.barcode'),
                        'key' => 'SKU',
                        'value' => $SKU,
                    ],
                    [
                        'name' => trans('outbound-orders.store-name'),
                        'key' => 'queryShopName',
                        'value' => $queryShopName,
                    ],
                    [
                        'type' => 'select',
                        'name' => trans('outbound-orders.shipping-method'),
                        'key' => 'queryChannel',
                        'value' => $queryChannel,
                        'collections' => \App\ShippingChannel::all()->map(function(\App\ShippingChannel $channel) {
                            return [$channel->getAttribute('key'), $channel->getAttribute('chinese_name')];
                        })
                    ],
                ],
                'buttons' => $buttons,
            ])
            <p style="margin-left:10px;">Note: {{trans('app.batch-confirm-order-note')}}</p>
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
                        'title' => trans('outbound-orders.operation'),
                        'html' => true,
                        'render' => function(\App\OutboundOrder $item) use ($currentState){
                            $editUrl = route('home.outbound-orders.edit', $item);
                            $deleteUrl = route('home.outbound-orders.destroy', $item);
                            $confirmUrl = route('home.outbound-orders.confirm', $item);
                            $cancelConfirmUrl = route('home.outbound-orders.cancel-confirm', $item);
                            $editTrackingUrl = route('home.shipping-orders.edit-order-manually', ['id' => $item->id, 'orderType' => 'outbound']);

                            $shippingChannel = $item->getShippingChannel();
                            $isUSPS = $shippingChannel ? $shippingChannel->isUSPS() : false;

                            if ($item->order_type == "direct_order") {
                                $viewUrl = route('home.direct-orders.show', $item);
                            } else {
                                $viewUrl = route('home.outbound-orders.show', $item);
                            }

                            if (app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('edit'))) {
                                $editButton = "<a href='{$editUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small'>".trans('app.edit')."</a> ";
                                $confirmButton = "<a href='{$confirmUrl}' class='ivu-btn ivu-btn-success ivu-btn-small' data-confirm='".trans('app.confirm-confirm-order')."？' data-disable-with='".trans('app.confirming-order')."...' data-method='patch'>".trans('app.confirm-order')."</a> ";
                                $cancelConfirmButton = "<a href='{$cancelConfirmUrl}' class='ivu-btn ivu-btn-warning ivu-btn-small' data-confirm='".trans('app.confirm-back-to-draft')."？' data-method='patch'>".trans('app.back-to-draft')."</a>";
                                $editTrackingButton = " <button data-edit-url='{$editTrackingUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small edit-tracking-button'>".trans('app.add-shipping-info')."</button> ";
                            } else {
                                $editButton = '';
                                $confirmButton = '';
                                $cancelConfirmButton ='';
                                $editTrackingButton = '';
                            }

                            if (app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('destroy'))) {
                                $deleteButton = " <a href='{$deleteUrl}' class='ivu-btn ivu-btn-error ivu-btn-small' data-confirm='".trans('app.confirm-delete')."？' data-method='delete'>".trans('app.delete')."</a>";
                            } else {
                                $deleteButton = '';
                            }

                            if (app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('show'))) {
                                $viewButton = "<button data-order-url='{$viewUrl}' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'> ".trans('app.view')."</button> ";
                            } else {
                                $viewButton = '';
                            }

                            $res = null;

                            if($item->deleted_at) {
                                return $viewButton;
                            }

                            if($item->state ==  App\OutboundOrder::STATE_DRAFT) {
                                $res =  $editButton . $confirmButton;
                            }else if($item->isUserConfirmedState() || in_array($item->state, [App\OutboundOrder::STATE_SORTED, App\OutboundOrder::STATE_UNCHARGED])) {
                                $res = $viewButton;
                                if(!$isUSPS && $item->state ==  App\OutboundOrder::STATE_WAITING_FOR_SORT){
                                    $res .= $cancelConfirmButton;
                                }
                            }else {
                                return $viewButton;
                            }

                            if ($item->canDelete()) {
                                $res .=  $deleteButton;
                            }

                            if ($item->isUserDefinedChannelOrder()) {
                                $res .= $editTrackingButton;
                            }

                            if ($item->order_type == 'direct_order') {
                                $res .= ' ' . link_to(route('home.outbound-orders.print', ['ids' => [$item->id]]), '打印', ['class' => 'ivu-btn ivu-btn-primary ivu-btn-small', 'target' => '_blank']);
                            }
                            return $res;
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.order-id'),
                        'key' => 'orderId',
                        'width' => '180px'
                    ],
                    [
                         'title' => trans('outbound-orders.tracking-number'),
                         'key' => 'tracking_no'
                    ],
                    [
                        'title' => trans('outbound-orders.receiver'),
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
                        'title' => trans('outbound-orders.reference-number'),
                        'key' => 'ref_no'
                    ],
                    [
                        'title' => trans('outbound-orders.shipping-method'),
                        'width' => '120px',
                        'key' => 'shipping_channel_key',
                    ],
                    [
                        'title' => trans('outbound-orders.state'),
                        'render' => function($item) {
                            return $item->shipTo->state;
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => trans('outbound-orders.operation-status'),
                        'html' => true,
                        'render' => function($item) {
                            if($item->deleted_at) {
                                return '<span class="label label-danger">'.trans('outbound-orders.deleted').'</span>';
                            }

                            if($item->state == App\OutboundOrder::STATE_DRAFT) {
                                return '<span class="label label-default">'.trans('outbound-orders.draft').'</span>';
                            }else if($item->isUserConfirmedState()) {
                                return '<span class="label label-primary">'.trans('outbound-orders.confirmed').'</span>';
                            }else if($item->state == App\OutboundOrder::STATE_SORTED) {
                                return '<span class="label label-success">'.trans('outbound-orders.sorted').'</span>';
                            }else if($item->state == App\OutboundOrder::STATE_UNCHARGED) {
                                return '<span class="label label-warning">'.trans('outbound-orders.uncharged').'</span>';
                            }else if($item->state == App\OutboundOrder::STATE_FINISHED) {
                                return '<span class="label label-success">'.trans('outbound-orders.completed').'</span>';
                            }
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.shipping-status'),
                        'html' => true,
                        'width' => '150px',
                        'key' => 'delivery_info',
                    ],
                    [
                        'title' => trans('outbound-orders.delivery-time'),
                        'key' => 'delivered_time'
                    ],
                    [
                        'title' => trans('outbound-orders.is-out-in'),
                        'html' => true,
                        'show' => function() use ($currentState, $forceShowStockOut){
                            return $forceShowStockOut;
                        },
                        'render' => function($item) use ($forceShowStockOut) {
                            if($forceShowStockOut || ($item->stockOut() && !$item->hasSortingCount())) {
                                return '<span class="label label-danger">'.trans('outbound-orders.out-of-stock').'</span>';
                            }else {
                                return '<span class="label label-success">'.trans('outbound-orders.in-stock').'</span>';
                            }
                        }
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
        $(function () {
            $(".view-button").click(function () {
                $.get($(this).data('order-url'), function (res) {
                    bootbox.alert({
                        size: 'large',
                        title: '{{trans('outbound-orders.outbound-order-detail')}}',
                        message: res
                    })
                });
            });

            $(".edit-tracking-button").click(function () {
                $.get($(this).data('edit-url'), function (res) {
                    bootbox.alert({
                        size: 'large',
                        title: '{{trans('app.add-shipping-info')}}',
                        message: res
                    })
                });
            });

            $("button.revert-button").click(function () {
                var ids = $.map($('.checkbox:checked'), function (checkbox) {
                    return $(checkbox).data('outbound-order-id');
                });

                if (ids.length === 0) {
                    alert('{{trans('outbound-orders.choose-revert-orders')}}');
                    return;
                }

                $(this).attr('disabled', 'disabled');
                $(this).text('{{trans('outbound-orders.in-revert-wait')}}');
                var url = "{{ route('home.outbound-orders.batch-revert' ) }}";
                $.ajax({
                    url: url,
                    method: 'PATCH',
                    dataType: 'json',
                    data: {
                        ids: ids
                    },
                    success: function (response) {
                        alert('{{trans('app.success')}}: ' + response.success + ', {{trans('app.fail')}}' + response.fail + '.');
                    }
                }).then(function() {
                    window.location.reload();
                });
            });

            $("button.confirm-button").click(function () {
                var ids = $.map($('.checkbox:checked'), function (checkbox) {
                    return $(checkbox).data('outbound-order-id');
                });

                if (ids.length === 0) {
                    alert('{{trans('outbound-orders.choose-orders')}}');
                    return;
                }

                $(this).attr('disabled', 'disabled');
                $(this).text('{{trans('outbound-orders.in-confirmation-wait')}}');
                var url = "{{ route('home.outbound-orders.batch-confirm') }}";

                var i = 0;
                var concurrent = _.chunk(ids, 10);

                function send() {
                    var list = concurrent.shift();

                    $.each(list,function(index, value){
                        $.ajax({
                            url: url,
                            method: 'PATCH',
                            dataType: 'json',
                            data: {
                                id: value
                            },
                            success: function (response) {
                                i++;

                                if (i == ids.length) {
                                    window.location.reload();
                                }

                                if ((index + 1) == list.length) {
                                    send();
                                }
                            }
                        });
                    });
                }

                send();
            });

            $("button.delete-orders-button").click(function () {
                var ids = $.map($('.checkbox:checked'), function (checkbox) {
                    return $(checkbox).data('outbound-order-id');
                });

                if (ids.length == 0) {
                    alert('{{trans('outbound-orders.choose-delete-orders')}}');
                    return;
                }

                $(this).attr('disabled', 'disabled');
                $(this).text('{{trans('outbound-orders.in-delete-wait')}}');
                var url = "{{ route('home.outbound-orders.batch-delete' ) }}";

                $.ajax({
                    url: url,
                    method: 'DELETE',
                    dataType: 'json',
                    data: {
                        ids: ids
                    },
                    success: function (response) {
                        alert('{{trans('app.success')}}');
                        window.location.reload();
                    }
                });
            });


            $('#check-all').change(function (e) {
                var checked = e.target.checked;
                if (checked) {
                    $('.checkbox:enabled').prop('checked', true);
                } else {
                    $('.checkbox:enabled').prop('checked', false);
                }
            });

            $("button.export-button").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                var ids = $.map($('.checkbox:checked'), function (checkbox) {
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
