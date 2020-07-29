@component('admin.batch-outbound-orders.layout', ['type' => 'index', 'queryState' => $queryState])
    @slot('content')
        @component('components.box')
            @include('components.search-form', [
                'buttons' => [
                    [
                        'value' => __('actions.print-tag'),
                        'class' => 'print-button'
                    ]
                ]
            ])
            @component('partials.resource-list-table', [
                'resources' => $batch_orders,
                'columns' => [
                    [
                        'title' => '<input type="checkbox" id="check-all">',
                        'html' => true,
                        'render' => function($item) {
                            return '<input class="batch-checkbox" type="checkbox" data-batch-id="'. $item->id .'">';
                        }
                    ],
                    [
                        'title' => __('attributes.batch-id'),
                        'key' => 'id'
                    ],
                    [
                        'title' => __('attributes.order-count'),
                        'render' => function($item) {
                            return $item->orders->reduce(function($carry, $order) {
                                return $carry + 1;
                            }, 0);
                        }
                    ],
                    [
                        'title' => __('attributes.sku-count'),
                        'render' => function($item) {
                            return $item->orders->reduce(function($carry, $order) {
                                $skuCount = $order->items->reduce(function($itemCount, $item) {
                                    return $itemCount + 1;
                                }, 0);

                                return $carry + $skuCount;
                            }, 0);
                        }
                    ],
                    [
                        'title' => __('attributes.commodity-count'),
                        'render' => function($item) {
                            return $item->orders->reduce(function($carry, $order) {
                                $commodityCount = $order->items->reduce(function($itemCount, $item) {
                                    return $itemCount + $item->count;
                                }, 0);

                                return $carry + $commodityCount;
                            }, 0);
                        }
                    ]
                ]
            ])
            @slot('actions')
                <button class="ivu-btn ivu-btn-small ivu-btn-primary view-button" data-order-url="{{ route('admin.batch-outbound-orders.show', '$resourceId') }}">{{ __('actions.show') }}</button>
                @if($queryState == 'sorting')
                <a data-confirm="确定完成批次？" data-method="PATCH" href="{{ route('admin.batch-outbound-orders.finish', '$resourceId') }}" class="ivu-btn ivu-btn-small ivu-btn-primary">{{ __('actions.finish') }}</a>
                <a data-confirm="确定撤销批次？" data-method="PATCH" href="{{ route('admin.batch-outbound-orders.cancel', '$resourceId') }}" class="ivu-btn ivu-btn-small ivu-btn-error">{{ __('actions.revert') }}</a>
                @endif
            @endslot
            @endcomponent
            @include('components.paginate', ['resource' => $batch_orders])
        @endcomponent
    @endslot

    @slot('js')
        <script>
            $(function() {
                $('#check-all').change(function(e) {
                    var checked = e.target.checked;
                    if(checked) {
                    $('.batch-checkbox:enabled').prop('checked', true);
                    }else {
                    $('.batch-checkbox:enabled').prop('checked', false);
                    }
                });

                $('button.print-button').click(function() {
                    var ids = $.map($('.batch-checkbox:checked'), function(checkbox){
                        return $(checkbox).data('batch-id');
                    });

                    if(ids.length == 0) {
                        alert('请选择要打印的批次');
                        return;
                    }
                    var params = {
                        ids: ids
                    };

                    var url = "{{ route('admin.batch-outbound-orders.print-labels') }}";
                    window.open(url + '?' + $.param(params));
                });

                $(".view-button").click(function() {
                    $.getJSON($(this).data('order-url'), function(res) {
                        bootbox.alert({
                            size: 'large',
                            title: '批次详情',
                            message: res
                        })
                    });
                });
            });
        </script>
    @endslot
@endcomponent
