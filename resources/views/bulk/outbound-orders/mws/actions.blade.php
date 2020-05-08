@if($item->isState(\App\BulkOutboundOrder::STATE_DRAFT))
    <a href="{{ route('bulk.mws-outbound-orders.edit', ['id' => $item->id]) }}" class="btn btn-default btn-xs">修改订单</a>
    <a href="{{ route('bulk.mws-outbound-orders.change-state', ['id' => $item->id, 'event' => 'confirm']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info btn-xs">确认订单</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX))
    <button data-url="{{ route('bulk.outbound-orders.show', ['id' => $item->id]) }}" class="view-button ivu-btn ivu-btn-primary ivu-btn-small">查看分箱结果</button>
    <a href="{{ route('bulk.mws-outbound-orders.change-state', ['id' => $item->id, 'event' => 'confirm-sub-box']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info btn-xs">确认分箱结果</a>
    <a href="{{ route('bulk.mws-outbound-orders.change-state', ['id' => $item->id, 'event' => 'revert-sub-box']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info btn-xs">请求重新分箱</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP))
    <a href="{{ route('bulk.mws-outbound-orders.upload-packing-slip', ['id' => $item->id]) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">上传箱唛</a>
@endif

@if($item->canDelete())
    {{--<a href="{{ route('bulk.mws-outbound-orders.estimate-transport', ['id' => $item->id]) }}"  class="ivu-btn ivu-btn-primary ivu-btn-small">预计运费</a>--}}
    <a href="{{ route('bulk.mws-outbound-orders.destroy', $item) }}" data-method="delete" data-confirm="确认作废订单?" class="btn btn-danger btn-xs">{{ __('actions.void') }}</a>
@endif


<button data-url="{{ route('bulk.mws-outbound-orders.show', ['id' => $item->id]) }}" class="view-button ivu-btn ivu-btn-primary ivu-btn-small">{{ __('actions.show') }}</button>

@section('js')
<script>
    $(function() {
        $(".view-button").click(function () {
            $.get($(this).data('url'), function (res) {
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