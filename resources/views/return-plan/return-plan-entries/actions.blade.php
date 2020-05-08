@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')) && $item->state =='draft' && !$item->deleted_at)
    <a href="{{ route($routeNameSpace . '.confirm', $item) }}" class="ivu-btn ivu-btn-success ivu-btn-small" data-confirm="{{ trans('app.confirm-confirm-order')}}" data-disable-with="{{ trans('app.confirming-order') }}" data-method='patch'>{{ __('app.confirm-return-plan') }}</a>
@endif

@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')))
    <i-button type="primary" size="small" class="view-button" data-href="{{ route('return-plan.return-plan-entries.show', $item) }}">查看</i-button>
@endif

@if(app('permission_guard')->can($modelName::permissionNameOfAction('show')) && $item->state =='draft' && !$item->deleted_at)
    <a href="{{ route($routeNameSpace . '.edit', $item) }}" class="ivu-btn ivu-btn-primary ivu-btn-small"> {{ __('app.edit') }}</a>
@endif

@if(app('permission_guard')->can($modelName::permissionNameOfAction('destroy')) && ($item->state =='draft' || $item->state =='confirmed') && !$item->deleted_at)
    <a href="{{ route($routeNameSpace . '.destroy', $item) }}"
            data-method="DELETE"
            data-confirm="{{ __('app.confirm-delete') }}"
            type="error"
            size="small"
            class="ivu-btn ivu-btn-error ivu-btn-small"
            >{{ __('app.delete') }}</a>
@endif