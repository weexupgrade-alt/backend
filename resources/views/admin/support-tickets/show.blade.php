@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            工单详情
        @endslot
        @component('components.box')
            <ul class="timeline timeline-inverse">
                @foreach($ticket as $item)
                    <li>
                        @if($item->receiver_id == 'system')
                            <i class="fa fa-user bg-blue"></i>
                        @else
                            <i class="fa fa-check bg-aqua"></i>
                        @endif
                        <div class="timeline-item">
                            <span class="time"><i class="fa fa-clock-o"></i> {{ $item->created_at }}</span>

                            @if($item->catgory)
                                <h3 class="timeline-header">{{ $item->catgory }}  {{ $item->subcatgory }}</h3>
                            @endif
                            @if($item->order_number)
                                <div class="timeline-body">
                                    订单号：{{ $item->order_number }}
                                </div>
                                <div class="timeline-body">
                                    订单金额：{{ $item->orderAmount() }}
                                </div>
                            @endif

                            @if($item->tracking_number)
                                <div class="timeline-body">
                                    追踪号：{{ $item->tracking_number }}
                                </div>
                            @endif

                            @if($item->serial_number)
                                <div class="timeline-body">
                                    流水号：{{ $item->serial_number }}
                                </div>

                                <div class="timeline-body">
                                    流水金额：{{ $item->statementAmount() }}
                                </div>

                            @endif


                            <div class="timeline-body">
                                {{ $item->content }}
                            </div>
                            @if($item->images)
                                <div class="timeline-body">
                                    @foreach($item->images as $image)
                                        <a href="{{ $image }}">
                                            <img src="{{ $image }}?x-oss-process=image/resize,w_150,limit_0" alt="" class="margin">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach



                @if($last_ticket->compensate_status == 1)
                    <li>
                        <i class="fa fa-ban bg-red"></i>
                        <div class="timeline-item">
                            <span class="time"><i class="fa fa-clock-o"></i> {{ $item->compensate_time }}</span>
                            <h3 class="timeline-header">工单已赔付</h3>
                        </div>
                    </li>
                @endif

                @if($item->status == \App\SupportTicket::TICKET_CLOSED)
                    <li>
                        <i class="fa fa-ban bg-red"></i>
                        <div class="timeline-item">
                            <span class="time"><i class="fa fa-clock-o"></i> {{ $item->updated_at }}</span>
                            <h3 class="timeline-header">工单已关闭</h3>
                        </div>
                    </li>
                @endif
            </ul>
            @if($item->status != \App\SupportTicket::TICKET_CLOSED)
            <form role="form" action="{{ route('admin.support-tickets.reply') }}" enctype="multipart/form-data" method="POST">
                {{ csrf_field() }}
                <input type="hidden" name="ticket_id" value="{{ $item->ticket_id }}">
                <div class="form-group">
                    <label>回复工单：</label>
                    <textarea class="form-control" rows="3" name="content" placeholder="输入回复内容..."></textarea>
                </div>
                <div class="form-group">
                    <label>{{ trans('support-tickets.support-ticket-file') }}</label>
                    <div>
                        <div class="row" style="margin-top: 10px;">
                            <div class="col-sm-8">
                                <input type="file" accept="image/x-png,image/gif,image/jpeg" class="form-control" name="images[]">
                            </div>
                            <div class="col-sm-4">
                                <a class="btn btn-default add-file">{{ trans('support-tickets.support-ticket-add-file') }}</a>
                            </div>
                        </div>
                        <div class="file-row"></div>
                    </div>
                </div>
                <div class="form-group">
                    <button type="submit" class="ivu-btn ivu-btn-primary submit-button">提交</button>
                    @if (($last_ticket->catgory == '物流异常' || $last_ticket->catgory == '错发、破损' ||$last_ticket->catgory == '库存盘查' ||$last_ticket->catgory == '财务问题') && $last_ticket->compensate_status == 0)
                        @if(app('admin_permission_guard')->can('admin.support-tickets.compensate'))
                            <a class="view-button ivu-btn ivu-btn-primary pop-form"   data-href="{{ route('admin.support-tickets.compensate', ['id' => $item->id]) }}">
                                赔付
                            </a>
                        @endif
                    @endif
                    <a class="btn btn-danger" data-method="post" data-confirm="确定关闭工单？" href="{{ route('admin.support-tickets.close', ['id' => $item->id]) }}">
                        关闭工单
                    </a>
                </div>
            </form>
            @endif
        @endcomponent
    @endcomponent
@endsection
@section('js')
    <script>
        $(function() {
            $(".add-file").click(function () {
                var html = '' +
                    '<div class="row" style="margin-top: 10px;">' +
                    '<div class="col-sm-8">' +
                    '<input type="file" accept="image/x-png,image/gif,image/jpeg" class="form-control" name="images[]">' +
                    '</div>' +
                    '<div class="col-sm-4">' +
                    '<a class="btn btn-default remove-file">{{ trans('support-tickets.support-ticket-remove-file') }}</a>' +
                    '</div>' +
                    '</div>';
                $(html).appendTo($('.file-row'));
                $(".remove-file").click(function(){
                    $(this).parent().parent().remove();
                });
            });

            $(".remove-file").click(function(){
                $(this).parent().parent().remove();
            });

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
        });
    </script>
@endsection