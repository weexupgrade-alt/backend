@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.uncharged order')])
        @slot('totalcount')
          {{ $orders->total() }}
        @endslot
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
                    ]
                ],
                'buttons' => [
                    [
                        'value' => __('批量扣费'),
                        'class' => 'batch-charge-button'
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
                        'title' => __('outbound-orders.order-id'),
                        'key' => 'orderId'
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
                        'title' => __('warehouse-entries.shipping-method'),
                        'key' => 'shipping_channel_key'
                    ],
                ]
            ])
                @slot('actions')
                    <button data-order-url='{{ route('admin.outbound-orders.show', '$resourceId') }}' class='ivu-btn ivu-btn-primary ivu-btn-small view-button'> {{ __('actions.show') }}</button>
                    <button data-charge-url="{{ route('admin.scan-order.charge', '$resourceId') }}" class='ivu-btn ivu-btn-primary ivu-btn-small charge-button'>{{ __('扣费') }}</button>
                    <a href="{{ route('admin.scan-order.revert', '$resourceId') }}" data-method="patch" data-confirm="确定撤销订单？" class='ivu-btn ivu-btn-error ivu-btn-small'>{{ __('撤销') }}</a>
                @endslot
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

            $("button.batch-charge-button").click(function () {
                var ids = $.map($('.checkbox:checked'), function(checkbox){
                    return $(checkbox).data('outbound-order-id');
                });

                if(ids.length == 0) {
                    alert('请选择要扣费的订单');
                    return;
                }

                $(this).attr('disabled', 'disabled');
                $(this).text('订单扣费中，请耐心等待。。。');
                var url = "{{ route('admin.scan-order.batch-charge' ) }}";

                $.ajax({
                    url: url,
                    method: 'PATCH',
                    dataType: 'json',
                    data: JSON.stringify({
                        ids: ids
                    }),
                    success: function (response) {
                        alert('添加待扣费队列：成功' + response.success + '件订单，失败' + response.fail + '件订单。');
                        window.location.reload();
                    }
                });
            });

            $("button.charge-button").click(function() {
                $.ajax({
                    method: 'PATCH',
                    url: $(this).data('charge-url'),
                    success: function() {
                        bootbox.alert('添加待扣费队列成功', function() {
                            window.location.reload();
                        });
                    },
                    error: function(error) {
                        bootbox.alert(error.responseJSON.message);
                    }
                })
            });

            $("button.view-button").click(function() {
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
