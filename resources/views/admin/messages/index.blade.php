@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => trans('menu.message')])
        @component('components.box')
            @include('components.search-form', [
                'fields' => [
                    [
                        'type' => 'select',
                        'name' => '选择消息分组',
                        'key' => 'namespace',
                        'value' => $namespace,
                        'collections' => [
                            ['return_plan', '退仓计划'],
                            ['create_entry', '头程创建'],
                            ['transfer_log', '小包商品储位转移'],
                            ['bulk_to_common', '换标上架'],
                            ['tracking_expire', 'Tracking销毁提醒'],
                            ['main', '其他'],
                        ]
                    ],
                    [
                        'name' => __('attributes.user_id'),
                        'key' => 'filter_userid',
                        'value' => $filter_userid
                    ],
                    [
                        'name' => __('attributes.bar_code'),
                        'key' => 'filter_barcode',
                        'value' => $filter_barcode
                    ],
                    [
                        'name' => __('attributes.position'),
                        'key' => 'filter_position',
                        'value' => $filter_position
                    ],
                ]
            ])

            @component('partials.resource-list-table', [
                'resources' => $messages,
                'columns' => [
                    [
                        'title' => '消息内容',
                        'render' => function($item) {
                            return \App\Helper::showMessage($item['content']);
                        }
                    ],
                    [
                        'title' => '阅读状态',
                        'render' => function($item) {
                            return __('states.' . $item['read_status']);
                        }
                    ],
                    [
                        'title' => '发布时间',
                        'render' => function($item) {
                            return $item['created_at'];
                        }
                    ],
                    [
                        'title' => '操作',
                        'html' => true,
                        'render' => function($item) use($namespace) {
                            if ($item['read_status'] == 'unread') {
                                return view('admin.messages.actions', ['item' => $item, 'namespace' => $namespace]);
                            }
                        }
                    ]
                ]
            ])
            @endcomponent

            {{ $messages->setPath('/admin/messages')->appends([
                'namespace' => $namespace,
                'filter_userid' => $filter_userid,
                'filter_position' => $filter_position,
                'filter_barcode' => $filter_barcode
            ])->render() }}
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $(".pop-form").click(function () {
                var loadingText = "<i class='fa fa-circle-o-notch fa-spin'></i>";
                var button = $(this);

                button.attr('disabled', 'disabled');
                button.html(loadingText);

                $.get($(this).data('href'), function (res) {
                    window.location.reload();
                });

            });
        });
    </script>
@endsection
