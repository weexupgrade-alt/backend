@if($item->isState(\App\BulkOutboundOrder::STATE_DRAFT))
    <a href="{{ route('bulk.outbound-orders.edit', ['id' => $item->id]) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">修改</a>
    <a href="{{ route('bulk.outbound-orders.change-state', ['id' => $item->id, 'event' => 'confirm']) }}" data-method="patch" data-disable-with="请等待..." class="ivu-btn ivu-btn-primary ivu-btn-small">确认订单</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX))
    <button data-url="{{ route('bulk.outbound-orders.show', ['id' => $item->id]) }}" class="view-button ivu-btn ivu-btn-primary ivu-btn-small">查看分箱结果</button>
    <a href="{{ route('bulk.outbound-orders.change-state', ['id' => $item->id, 'event' => 'confirm-sub-box']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info btn-xs">确认分箱结果</a>
    <a href="{{ route('bulk.outbound-orders.change-state', ['id' => $item->id, 'event' => 'revert-sub-box']) }}" data-method="patch" data-disable-with="请等待..." class="btn btn-info btn-xs">请求重新分箱</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP))
    <a href="{{ route('bulk.outbound-orders.upload-packing-slip', ['id' => $item->id]) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">上传箱唛</a>
@endif

@if($item->canExportSubox())
<a href="{{ route('bulk.outbound-orders.export-sub-boxes', ['id' => $item->id]) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">导出分箱</a>
@endif

@if($item->canDelete())
    <a href="{{ route('bulk.outbound-orders.destroy', $item) }}" data-method="delete" data-confirm="确认作废订单?" class="btn btn-danger btn-xs">{{ __('actions.void') }}</a>
@endif

<button data-url="{{ route('bulk.outbound-orders.show', ['id' => $item->id]) }}" class="view-button ivu-btn ivu-btn-primary ivu-btn-small">{{ __('actions.show') }}</button>
<button data-url="{{ route('bulk.outbound-orders.remark-edit', ['id' => $item->id]) }}" class="remark-button ivu-btn ivu-btn-primary ivu-btn-small">{{ __('添加备注') }}</button>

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
        $(".remark-button").click(function () {
            $.get($(this).data('url'), function (res) {
                bootbox.dialog({
                    size: 'large',
                    title: '添加备注',
                    message: res,
                    onEscape: true
                });
            });
        });
    });
</script>
@endsection