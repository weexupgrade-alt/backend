@extends('layouts.wechat-home')

@section('content')
    @component('components.content-page', ['title' => ""])
        <div style="margin-top:10px;"></div>
        @component('components.box')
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
                     ['finished', trans('outbound-orders.completed')],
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
                ]
              ]
            ])

            @component('partials.resource-list-table', [
                'resources' => $orders,
                'columns' => [
                    [
                        'title' => trans('outbound-orders.order-id'),
                        'key' => 'orderId'
                    ],
                    [
                         'title' => trans('outbound-orders.tracking-number'),
                         'key' => 'tracking_no'
                    ],
                    [
                        'title' => 'SKU',
                        'render' => function($item) {
                            return $item->itemsToDescription('SKU');
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.shipping-method'),
                        'key' => 'shipping_channel_key'
                    ],
                    [
                        'title' => trans('outbound-orders.receiver'),
                        'render' => function($item) {
                            return $item->shipTo->contact_name;
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.receiver').trans('outbound-orders.country'),
                        'render' => function($item) {
                            return $item->shipTo->country;
                        }
                    ],
                    [
                        'title' => trans('outbound-orders.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => trans('outbound-orders.status'),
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
                            return '<span class="label label-success">'.trans('outbound-orders.uncharged').'</span>';
                          }else if($item->state == App\OutboundOrder::STATE_FINISHED) {
                            return '<span class="label label-success">'.trans('outbound-orders.completed').'</span>';
                          }
                        }
                    ]
                ]
            ])
            @endcomponent

            @include('components.paginate', ['resource' => $orders])
        @endcomponent
    @endcomponent
@endsection
