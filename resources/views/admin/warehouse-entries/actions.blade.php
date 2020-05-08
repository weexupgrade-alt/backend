<i-button type="primary" size="small" @click="showWarehouseEntry('{{ $item->id }}')">{{ __('actions.show') }}</i-button>

@if (!$item->deleted_at)
    <a target="_blank" href="{{ route($routeNameSpace . '.print', $item) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">{{ __('actions.print') }}</a>
@endif

@if ($item->state == 'shipping' && !$item->deleted_at && $item->orders->count() == 0)
    @if($routeNameSpace == 'admin.bulk-warehouse-entries')
        <a target="_blank" href="{{ route('admin.bulk-warehouse-entries.put-away', $item) }}" class="ivu-btn ivu-btn-primary ivu-btn-small btn-request-count">{{ __('actions.go-put-away') }}</a>
    @else
        <a href="javascript:;" @click="gotoPutAway('{{ $item->entryId }}')" class="ivu-btn ivu-btn-primary ivu-btn-small btn-request-count">{{ __('actions.go-put-away') }}</a>
    @endif
@endif

@if($item->state == 'on_shelves' && !$item->deleted_at)
    @if ($item->count_status == 1)
        <a target="_blank" href="{{ route('admin.bulk-warehouse-entries.items-check', $item) }}" class="ivu-btn  ivu-btn-primary ivu-btn-small btn-request-count">清点</a>
    @endif
    @if ($item->count_status == 2)
        <a target="_blank" href="javascript:void(0)" class="ivu-btn  ivu-btn-primary ivu-btn-small" disabled="disabled">{{ __('app.count-finish') }}</a>
    @endif
@endif

@if ($item->state == 'shipping' && !$item->deleted_at && $item->orders->count() !== 0)
    <a data-method="PATCH" class="ivu-btn ivu-btn-primary ivu-btn-small" data-confirm="确认操作？" href="{{ route('admin.warehouse-entries.change-to-on-shelves-state', $item)}}">确认收件</a>
@endif

@if($item->state == 'shipping' && !$item->deleted_at && app('admin_permission_guard')->can($routeNameSpace . '.destroy'))
    <a data-method="delete" data-confirm="确定删除？" class="ivu-btn ivu-btn-error ivu-btn-small" href="{{ route($routeNameSpace . '.destroy', $item) }}">{{ __('actions.delete') }}</a>
@endif