@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.return orders index')])
        @slot('totalcount')
          {{ $orders->total() }}
        @endslot
        @component('components.box')
            @include('components.search-form', [
              'fields' => [
                [
                   'type' => 'select',
                   'name' => __('订单状态'),
                   'key' => 'queryState',
                   'value' => $queryState,
                   'collections' => [
                     [App\ReturnOrder::STATE_DRAFT, __('states.draft')],
                     [App\ReturnOrder::STATE_CONFIRMED, __('states.confirmed')],
                     [App\ReturnOrder::STATE_FINISHED, __('states.finished')],
                   ]
                ],
                [
                  'name' => __('outbound-orders.order-id').'/Tracking',
                  'key' => 'queryOrderId',
                  'value' => $queryOrderId
                ],
                [
                   'name' => __('attributes.user_id'),
                   'key' => 'queryUserId',
                   'value' => $queryUserId
                ]
              ]
            ])

            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => __('outbound-orders.order-id'),
                        'key' => 'orderId'
                    ],
                    [
                        'title' => 'Tracking',
                        'key' => 'tracking_no'
                    ],

                    [
                        'title' => __('outbound-orders.reference-number'),
                        'key' => 'ref_no'
                    ],
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'user_id'
                    ],
                    [
                        'title' => __('状态'),
                        'html' => true,
                        'render' => function($item) {
                          if($item->deleted_at) {
                            return '<span class="label label-danger">' .__('states.deleted'). '</span>';
                          }

                          if($item->state == App\ReturnOrder::STATE_DRAFT) {
                            return '<span class="label label-default">'.__('states.draft').'</span>';
                          }elseif($item->state == App\ReturnOrder::STATE_CONFIRMED) {
                            return '<span class="label label-info">'.__('states.confirmed').'</span>';
                          }else if($item->state == App\ReturnOrder::STATE_FINISHED) {
                            return '<span class="label label-success">'.__('states.finished').'</span>';
                          }
                        }
                    ],
                    [
                        'title' => __('outbound-orders.shipping-method'),
                        'key' => 'shipping_channel_key'
                    ],
                    [
                        'title' => __('actions.actions'),
                        'html' => true,
                        'render' => function($item) {
                            $viewUrl = route('admin.return-orders.show', $item->id);
                            $viewButton = "<button data-order-url='{$viewUrl}?hideInventory=true' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'>". __('actions.show')."</button>";

                            $putAwayUrl = route('admin.return-orders.put-away', ['queryOrderId' => $item->orderId, 'commit' => 'commit']);
                            if (app('admin_permission_guard')->can('admin.return-orders.put-away')) {
                                $goToPutAway = " <a class='ivu-btn ivu-btn-primary ivu-btn-small view-button' href='{$putAwayUrl}' >". __('actions.go-put-away')."</a>";
                            } else {
                                $goToPutAway = ' ';
                            }

                            if (!$item->allMounted() && $item->isState(\App\ReturnOrder::STATE_CONFIRMED)) {
                                return $viewButton . $goToPutAway;
                            } else {
                                return $viewButton;
                            }
                        }
                    ]
                ]
            ])
            @endcomponent
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".view-button").click(function() {
                $.getJSON($(this).data('order-url'), function(res) {
                    bootbox.alert({
                        size: 'large',
                        title: '订单详情',
                        message: res
                    })
                });
            });
        });
    </script>
@endsection
