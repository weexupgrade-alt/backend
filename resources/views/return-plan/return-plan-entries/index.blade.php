@extends('layouts.home')

@section('css')
<style>
.ant-tabs-tab a {
    color:rgba(0, 0, 0, 0.65);
}
.ant-tabs-tab-active a {
    color: #1890ff;
}
</style>
@endsection

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ trans('return-plan-entries.my-return-plan-orders') }}
        @endslot

        @slot('headerfooter')
        <div class="ant-tabs ant-tabs-top ant-pro-page-header-wrap-tabs ant-tabs-line">
            <div role="tablist" class="ant-tabs-bar ant-tabs-top-bar">
                <div class="ant-tabs-nav-container">
                    <div class="ant-tabs-nav-wrap">
                        <div class="ant-tabs-nav-scroll">
                            <div class="ant-tabs-nav ant-tabs-nav-animated">
                                <div>
                                    <div class="ant-tabs-tab @if($state == 'draft') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'draft', 'entryId' => $entryId]) }}">{{ trans('return-plan-entries.draft') }} ({{ $draftCount }})</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'confirmed') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'confirmed', 'entryId' => $entryId]) }}">{{ trans('return-plan-entries.confirmed') }} ({{ $confirmedCount }})</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'checking') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'checking', 'entryId' => $entryId]) }}">{{ trans('return-plan-entries.checking') }} ({{ $checkingCount }})</a>
                                    </div>
                                    <div class="ant-tabs-tab @if($state == 'checked') ant-tabs-tab-active @endif">
                                        <a href="{{ route($routeNameSpace . '.index', ['state' => 'checked', 'entryId' => $entryId]) }}">{{ trans('return-plan-entries.checked') }} ({{ $checkedCount }})</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endslot

        @component('components.box')
            @include('components.search-form', [
              'fields' => [
                [
                   'name' => '退仓订单号/跟踪号',
                   'key' => 'entryId',
                   'value' => $entryId
                ],
                [
                    'type' => 'hidden',
                    'key' => 'state',
                    'value' => $state,
                ]
                ],
                'buttons' => [
                    [
                        'value' => __('批量确认'),
                        'class' => 'batch-confirm-button',
                        'enable' => ($state == 'draft')
                    ],
                    [
                        'value' => __('批量导出'),
                        'class' => 'export-excel',
                    ]
                ],
            ])

            @component('partials.resource-list-table', [
              'resources' => $resources,
              'columns' => [
                    [
                        'title' => '<input type="checkbox" id="check-all">',
                        'html' => true,
                        'render' => function($item) {
                            return '<input class="checkbox" type="checkbox" data-id="'. $item->id .'">';
                        }
                    ],
                    [
                        'title' => '退仓订单号',
                        'key' => 'entryId'
                    ],
                    [
                        'title' => trans('return-plan-entries.quantity'),
                        'key' => 'totalItemsCount'
                    ],
                    [
                        'title' => trans('return-plan-entries.note'),
                        'width' => '300px',
                        'render' => function($item) {
                            return str_limit($item->remark, 75);
                        }
                    ],
                    [
                        'title' => trans('app.operation'),
                        'html' => true,
                        'render' => function($item) {
                          return view('return-plan.return-plan-entries.actions', ['item' => $item]);
                        }
                    ]
                ]
             ])
            @endcomponent
            @include('components.paginate', ['resource' => $resources])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function () {
            $(".export-excel").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'exportExcel', 'true');
                window.location.href = newUrl;
            });

            $('#check-all').change(function (e) {
                var checked = e.target.checked;
                if (checked) {
                    $('.checkbox:enabled').prop('checked', true);
                } else {
                    $('.checkbox:enabled').prop('checked', false);
                }
            });

            $(".view-button").click(function () {
                $.get($(this).data('href'), function (res) {
                    bootbox.alert({
                        size: 'large',
                        title: '{{  __('退仓计划详情') }}',
                        message: res
                    })
                });
            });

            $("button.batch-confirm-button").click(function () {
                var ids = $.map($('.checkbox:checked'), function (checkbox) {
                    return $(checkbox).data('id');
                });

                if (ids.length === 0) {
                    alert('{{ __('请选择退仓计划') }}');
                    return;
                }

                $(this).attr('disabled', 'disabled');
                $(this).text('{{ __('批量确认中') }}');

                var url = "{{ route('return-plan.return-plan-entries.batch-confirm' ) }}";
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
        })

    </script>
@endsection
