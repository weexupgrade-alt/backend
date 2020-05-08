@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')))
    <i-button type="primary" size="small" @click="showWarehouseEntry({{ $item->id }})">查看</i-button>
@endif

@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')) && ( $item->state == 'shipping' || $item->state == 'on_shelves' ) && !$item->deleted_at)
    <a target="_blank" href="{{ route($routeNameSpace . '.print', $item) }}" class="ivu-btn ivu-btn-primary ivu-btn-small"> {{ __('app.print') }}</a>
@endif


@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')) && $item->state == 'on_shelves'  && !$item->deleted_at)

    @if ($modelName == 'App\BulkWarehouseEntry')
        @if ($item->count_status == 0)
            <a href="{{ route($routeNameSpace . '.request.count', $item)}}" class="ivu-btn  ivu-btn-primary ivu-btn-small btn-request-count" > {{ __('app.request-count') }}</a>
        @endif

        @if ($item->count_status == 1)
            <a target="_blank" href="javascript:void(0)" class="ivu-btn  ivu-btn-primary ivu-btn-small btn-request-count" disabled="disabled">{{ __('app.wait-count') }}</a>
        @endif
        @if ($item->count_status == 2)
            <a target="_blank" href="javascript:void(0)" class="ivu-btn  ivu-btn-primary ivu-btn-small btn-request-count" disabled="disabled">{{ __('app.count-finish') }}</a>
        @endif

        <a target="_blank" href="{{ route($routeNameSpace . '.count.detail', $item) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">入库详情</a>

    @endif
@endif

@if(app('permission_guard')->can($modelName::permissionNameOfAction('destroy')) && $item->state =='shipping' && !$item->deleted_at)
    <a href="{{ route($routeNameSpace . '.destroy', $item) }}"
            data-method="DELETE"
            data-confirm="{{ __('app.confirm-delete') }}"
            type="error"
            size="small"
            class="ivu-btn ivu-btn-error ivu-btn-small"
            >{{ __('app.delete') }}</a>
@endif