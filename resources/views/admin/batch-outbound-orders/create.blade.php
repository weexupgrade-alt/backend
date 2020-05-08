@component('admin.batch-outbound-orders.layout', ['type' => 'create'])
    @slot('content')
        @component('components.box')
        @include('components.search-form', [
            'fields' => [
                [
                    'name' => __('outbound-orders.order-id'),
                    'key' => 'queryOrderId',
                    'value' => $queryOrderId
                ],
                [
                    'name' => __('attributes.user_id'),
                    'key' => 'queryUserId',
                    'value' => $queryUserId
                ],
                [
                    'type' => 'select',
                    'name' => __('outbound-orders.shipping-method'),
                    'key' => 'queryShippingChannel',
                    'value' => $queryShippingChannel,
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
                    'type' => 'select',
                    'name' => __('attributes.has-package'),
                    'key' => 'queryHasPackage',
                    'value' => $queryHasPackage,
                    'collections' => [
                        ['true', 'Yes'], ['false', 'No']
                    ]
                ],
            ],
            'buttons' => [
                [
                    'value' => __('actions.create') . __('models.batch-outbound-order'),
                    'class' => 'submit'
                ]
            ],
            'lockWarehouses' => true,
        ])
        @component('partials.resource-list-table', [
           'resources' => $confirmedOrders,
           'columns' => [
                [
                  'title' => '<input type="checkbox" id="check-all">',
                  'html' => true,
                  'render' => function($item) {
                      if($item->sufficiency) {
                          return '<input class="order-checkbox" type="checkbox" data-order-id="'. $item->id .'">';
                      } else {
                          return '<input disabled class="order-checkbox" type="checkbox" data-order-id="'. $item->id .'">';
                      }
                  }
                ],
                [
                  'title' => __('outbound-orders.order-id'),
                  'key' => 'orderId',
                ],
                [
                    'title' => __('attributes.channel'),
                    'key' => 'shipping_channel_key'
                ],
                [
                  'title' => __('attributes.user_id'),
                  'key' => 'user_id'
                ],
                [
                    'title' => trans('outbound-orders.is-out-in'),
                    'html' => true,
                    'render' => function($item) {
                        if($item->sufficiency) {
                            return '<span class="label label-success">'. __('outbound-orders.in-stock').'</span>';
                        }else {
                            return '<span class="label label-danger">'. __('outbound-orders.out-of-stock').'</span>';
                        }
                    }
                ],
            ]
        ])
            @slot('actions')
                <button data-order-url='{{ route('admin.outbound-orders.show', '$resourceId') }}' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'> {{ __('actions.show') }}</button>
            @endslot
        @endcomponent
        @include('components.paginate', ['resource' => $confirmedOrders])
        @endcomponent
    @endslot

    @slot('js')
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

                $('#check-all').change(function(e) {
                    var checked = e.target.checked;
                    if(checked) {
                        $('.order-checkbox:enabled').prop('checked', true);
                    }else {
                        $('.order-checkbox:enabled').prop('checked', false);
                    }
                });

                $('button.submit').click(function() {
                    var ids = $.map($('.order-checkbox:checked'), function(checkbox){
                        return $(checkbox).data('order-id');
                    });

                    if(ids.length == 0) {
                        bootbox.alert({
                            size: "small",
                            title: "创建失败",
                            message: "请选择订单来创建批次",
                        });
                        return;
                    }

                    $.ajax({
                        method: 'POST',
                        url: '{{ route('admin.batch-outbound-orders.store') }}',
                        data: {
                            ids: ids
                        },
                        success: function() {
                            bootbox.alert({
                                size: "small",
                                title: "创建成功",
                                message: "创建批次成功",
                                callback: function() {
                                    window.location.reload();
                                }
                            });
                        },
                        error: function(response) {
                            var error = response.responseJSON.message;
                            bootbox.alert({
                                size: "small",
                                title: "创建失败",
                                message: error
                            });
                        }
                    })
                });
            });
        </script>
    @endslot
@endcomponent
