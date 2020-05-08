@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('support-tickets.my-support-ticket')])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'date-range',
                        'name' => '创建时间',
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'name' => '工单号',
                        'key' => 'queryTicketId',
                        'value' => $queryTicketId,
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'queryUserId',
                        'value' => $queryUserId
                    ],
                    [
                        'type' => 'select',
                        'name' => '分类',
                        'key' => 'queryCatgory',
                        'value' => $queryCatgory,
                        'collections' => [
                            ['加急发货', '加急发货'],
                            ['错发、破损', '错发、破损'],
                            ['物流异常', '物流异常'],
                            ['库存盘查', '库存盘查'],
                            ['商品操作', '商品操作'],
                            ['产品拍照', '----产品拍照'],
                            ['更换外包装', '----更换外包装'],
                            ['产品检测', '----产品检测'],
                            ['产品维修', '----产品维修'],
                            ['财务问题', '财务问题'],
                            ['意见建议', '意见建议'],
                        ]
                    ],
                    [
                        'type' => 'select',
                        'name' => '工单状态',
                        'key' => 'queryStatus',
                        'value' => $queryStatus,
                        'collections' => [
                            [App\SupportTicket::TICKET_CREATED, '等待处理'],
                            [App\SupportTicket::TICKET_SYSTEM_REPLY, '管理员已回复'],
                            [App\SupportTicket::TICKET_CLIENT_REPLY, '用户已回复'],
                            [App\SupportTicket::TICKET_CLOSED, '已关闭'],
                        ]
                    ],
                ],
                'lockWarehouses' => true,
            ])
            @component('partials.resource-list-table', [
                'resources' => $tickets,
                'columns' => [
                    [
                        'title' => '工单ID',
                        'key' => 'ticket_id'
                    ],
                    [
                        'title' => 'Tracking',
                        'key' => 'tracking_number'
                    ],
                    [
                        'title' => trans('support-tickets.created-at'),
                        'key' => 'created_at'
                    ],
                    [
                        'title' => trans('support-tickets.updated-at'),
                        'key' => 'updated_at'
                    ],
                    [
                       'title' => trans('support-tickets.category'),
                       'render' => function($item){
                            return $item->catgory();
                        }
                    ],
                    [
                        'title' => trans('support-tickets.status'),
                        'render' => function($item){
                            return $item->humanStatus();
                        }
                    ]
                ]
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('home.support-tickets.show', ['id' => '$resourceId']) }}">
                        {{ trans('app.view') }}
                    </a>
                @endslot
            @endcomponent
            @include('components.paginate', ['resource' => $tickets])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function () {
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
