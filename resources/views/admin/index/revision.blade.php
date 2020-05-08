@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '操作记录'])
        @component('components.box')
            @include('components.search-form', [
                'lockWarehouses' => true,
                'fields' => [
                    [
                        'name' => '用户ID',
                        'key' => 'queryUserId',
                        'value' => $queryUserId,
                    ],
                    [
                        'name' => '模型ID',
                        'key' => 'queryModelId',
                        'value' => $queryModelId,
                    ],
                    [
                        'name' => '模型名称',
                        'key' => 'queryModelType',
                        'value' => $queryModelType,
                    ],
                    [
                        'name' => 'URL',
                        'key' => 'queryURL',
                        'value' => $queryURL,
                    ],
                    [
                        'type' => 'date-range',
                        'name' => '创建日期范围',
                        'key' => 'queryDateRange',
                        'value' => $queryDateRange,
                    ]
                ]
            ])

            @component('partials.resource-list-table', [
                'resources' => $revisions,
                'columns' => [
                    [
                        'title' => 'ID',
                        'key' => 'id',
                        'width' => '75px'
                    ],
                    [
                        'title' => '用户ID',
                        'key' => 'user_id'
                    ],
                    [
                        'title' => '事件',
                        'key' => 'event',
                        'width' => '75px'
                    ],
                    [
                        'title' => '模型',
                        'key' => 'auditable_type'
                    ],
                    [
                        'title' => '模型ID',
                        'key' => 'auditable_id',
                        'width' => '75px'
                    ],
                    [
                        'title' => '旧值',
                        'key' => 'old_values',
                        'width' => '500px',
                        'fixed-width' => true,
                    ],
                    [
                        'title' => '新值',
                        'key' => 'new_values',
                        'width' => '500px',
                        'fixed-width' => true,
                    ],
                    [
                        'title' => 'URL',
                        'key' => 'url',
                        'width' => '200px',
                        'fixed-width' => true,
                    ],
                    [
                        'title' => '创建时间',
                        'key' => 'created_at'
                    ],
                ]
            ])
            @endcomponent
            @include('components.paginate', ['resource' => $revisions])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function () {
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