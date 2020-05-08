@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.return-plan-entries_list')])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => trans('return-plan-entries.state'),
                        'key' => 'queryState',
                        'value' => $queryState,
                        'collections' => [
                            [App\ReturnPlanEntry::STATE_DRAFT, __('states.draft')],
                            [App\ReturnPlanEntry::STATE_CONFIRMED, __('states.confirmed')],
                            [App\ReturnPlanEntry::STATE_CHECKED, __('states.checked')],
                            [App\ReturnPlanEntry::STATE_CHECKING, __('states.checking')],
                            ['deleted', __('states.deleted')],
                        ]
                    ],
                    [
                        'type' => 'date-range',
                        'name' => trans('return-plan-entries.created-at'),
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ],
                    [
                        'name' => trans('return-plan-entries.tracking-number'),
                        'key' => 'queryTrackingNo',
                        'value' => $queryTrackingNo
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'queryUserId',
                        'value' => $queryUserId
                    ],
                ],
                'buttons' => [
                    [
                        'value' => __('return-plan-entries.export-to-excel'),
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
                        'render' => function ($item) {
                            return '<input class="return-plan-entry-checkbox" type="checkbox" data-entry-id="'. $item->id .'">';
                        }
                    ],
                    [
                        'title' => __('return-plan-entries.entry-id'),
                        'key' => 'entryId',
                        'width' => '130px'
                    ],
                    [
                        'title' => __('return-plan-entries.tracking-number'),
                        'html' => true,
                        'width' => '350px',
                        'fixed-width' => true,
                        'render' => function($item) {
                            return $item->trackings(true);
                        }
                    ],
                    [
                        'title' => __('return-plan-entries.sender'),
                        'key' => 'sender',
                        'width' => '130px'
                    ],
                    [
                        'title' => '是否卡车',
                        'render' => function($item) {
                            return $item->is_truck ? 'YES' : 'NO';
                        }
                    ],
                    [
                        'title' => __('outbound-orders.status'),
                        'html' => true,
                        'render' => function($item) {
                          if($item->deleted_at) {
                            return '<span class="label label-danger">'. __('states.deleted').'</span>';
                          }

                          if($item->state == App\ReturnPlanEntry::STATE_DRAFT) {
                            return '<span class="label label-default">'. __('states.draft').'</span>';
                          }elseif($item->state == App\ReturnPlanEntry::STATE_CONFIRMED) {
                            return '<span class="label label-info">' . __('states.confirmed') . '</span>';
                          }elseif($item->state == App\ReturnPlanEntry::STATE_CHECKING) {
                            return '<span class="label label-info">' . __('states.checking') . '</span>';
                          }elseif($item->state == App\ReturnPlanEntry::STATE_CHECKED) {
                            return '<span class="label label-success">' . __('states.checked') . '</span>';
                          }
                        }
                    ],
                    [
                        'title' => __('attributes.user_id'),
                        'key' => 'user_id',
                        'width' => '70px'
                    ],
                    [
                        'title' => __('return-plan-entries.created-at'),
                        'key' => 'created_at'
                    ]
                ]
            ])
                @slot('actions')
                    <a class="ivu-btn ivu-btn-primary ivu-btn-small" target="_blank" href="{{ route('admin.return-plan-entries.print-label', ['id' => '$resourceId', 'type' => 1]) }}">打印</a>
                    <a class="ivu-btn ivu-btn-error ivu-btn-small" data-method="delete" data-confirm="确认删除？" href="{{ route('admin.return-plan-entries.destroy', '$resourceId') }}">删除</a>
                @endslot
            @endcomponent

            @include('components.paginate', ['resource' => $orders])
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
    $(function() {
        $(".pop-link").click(function (e) {
            e.preventDefault();
            var href = $(e.target).attr('href');
            var trackingNumber = $(e.target).data('tracking');
            $.get(href, function(res) {
                bootbox.alert({
                    size: 'large',
                    title: 'Tracking ' + trackingNumber +' 详情',
                    message: res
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

        $('#check-all').change(function(e) {
            var checked = e.target.checked;
            if(checked) {
                $('.return-plan-entry-checkbox').prop('checked', true);
            }else {
                $('.return-plan-entry-checkbox').prop('checked', false);
            }
        });

        $("button.export-button").click(function () {
            var url = window.location.href;
            var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
            var ids = $.map($('.return-plan-entry-checkbox:checked'), function(checkbox){
                return $(checkbox).data('entry-id');
            });
            newUrl = updateQueryStringParameter(newUrl, 'ids', ids);
            window.open(newUrl);
        });
    });
</script>

@endsection
