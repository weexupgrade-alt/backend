@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX))
    <a class="ivu-btn ivu-btn-success ivu-btn-small" href="{{ route('admin.bulk-delivery-boxes.create', ['order_id' => $item->id ]) }}">{{ __('分箱') }}</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_TRACKING))
    <a class="ivu-btn ivu-btn-success ivu-btn-small" href="{{ route('admin.bulk-outbound-orders.edit-tracking', ['id' => $item->id]) }}">{{ __('发货') }}</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_WAITING_FOR_SHIP))
    <a class="ivu-btn ivu-btn-success ivu-btn-small" href="{{ route('admin.bulk-outbound-orders.edit-tracking', ['id' => $item->id]) }}">{{ __('发货') }}</a>
@endif

@if($item->isState(\App\BulkOutboundOrder::STATE_UNCHARGED))
    <a href="{{ route('admin.bulk-outbound-orders.change-state', ['id' => $item->id, 'event' => 'confirm-ship']) }}" data-method="patch" data-disable-with="请等待..." class="ivu-btn ivu-btn-success ivu-btn-small">{{ __('扣费') }}</a>
@endif


@if(!$item->isState(\App\BulkOutboundOrder::STATE_FINISHED))
    <a href="{{ route('admin.bulk-outbound-orders.destroy', $item) }}" data-method="delete" data-confirm="确认作废订单?" class="ivu-btn ivu-btn-error ivu-btn-small">{{ __('actions.void') }}</a>
@endif
<a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route('admin.bulk-outbound-orders.show', ['id' => $item->id]) }}">{{ __('actions.show') }}</a>
