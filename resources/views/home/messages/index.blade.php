@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => trans('menu.message')])
        @component('components.box')
            <button class="ivu-btn ivu-btn-primary" style="margin-bottom:20px;" id="submit">
                {{ __('support-tickets.read-all') }}
            </button>

            @component('partials.resource-list-table', [
                'resources' => $messages,
                'columns' => [
                    [
                        'title' => '<input type="checkbox" id="check-all">',
                        'html' => true,
                        'render' => function($item) {
                            return '<input class="message-checkbox" type="checkbox" data-message-id="'. $item['id'] .'">';
                        }
                    ],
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
                        'render' => function($item) {
                            if ($item['read_status'] == 'unread') {
                                return view('home.messages.actions', ['item' => $item]);
                            }
                        }
                    ]
                ]
            ])
            @endcomponent
            {{ $messages->setPath('/home/messages')->render() }}
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function() {
            $('#check-all').change(function(e) {
                var checked = e.target.checked;
                if(checked) {
                  $('.message-checkbox:enabled').prop('checked', true);
                }else {
                  $('.message-checkbox:enabled').prop('checked', false);
                }
            });

            $('#submit').click(function() {
                var ids = $.map($('.message-checkbox:checked'), function(checkbox){
                    return $(checkbox).data('message-id');
                });

                if(ids.length == 0) {
                    bootbox.alert({
                        size: "small",
                        title: "阅读失败",
                        message: "请选择需要标记已读的站内信",
                    });
                    return;
                }

                $.ajax({
                    method: 'POST',
                    url: '{{ route('home.messages.read-all') }}',
                    data: {
                        ids: ids
                    },
                    success: function() {
                        bootbox.alert({
                            size: "small",
                            title: "阅读成功",
                            message: "阅读站内信成功",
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
