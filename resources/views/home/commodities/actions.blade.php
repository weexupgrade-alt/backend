@if(app('permission_guard')->can($className::permissionNameOfAction('show')))
    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route($routeNameSpace . '.show', $item->id) }}">{{ __('app.view') }}</a>
@endif

@if(app('permission_guard')->can($className::permissionNameOfAction('edit')))
    <a class="ivu-btn ivu-btn-primary ivu-btn-small" href="{{ route( $routeNameSpace . '.edit', $item->id) }}">{{ __('app.edit') }}</a>
@endif

@if(app('permission_guard')->can($className::permissionNameOfAction('destroy')) && $item->state == 'disabled')
    <a href="{{ route($routeNameSpace . '.enable', $item->id) }}" data-method="PATCH" data-confirm="{{__('app.confirm-enable')}}?" class="ivu-btn ivu-btn-error ivu-btn-small">{{__('app.enable')}}</a>
@endif

@if(\Auth::user()->can_use_bulk_service && $className == \App\Commodity::class)
    <button class="ivu-btn ivu-btn-primary ivu-btn-small change-to-bulk-commodity" href="{{ route('home.commodities.change-type', $item->id) }}">{{__('commodities.convert-bulkcommodity')}}</button>
@endif

@if(\Auth::user()->can_use_bulk_service && $className == \App\BulkCommodity::class)
    <button class="ivu-btn ivu-btn-primary ivu-btn-small change-to-bulk-commodity" href="{{ route('bulk.commodities.change-type', $item->id) }}">{{__('commodities.convert-commodity')}}</button>
@endif

@if(\Auth::user()->can_use_bulk_service && $className == \App\BulkCommodity::class)
    <button class="ivu-btn ivu-btn-error ivu-btn-small discard-bulk-commodity" href="{{ route('bulk.commodities.discard', $item->id) }}" data-barcode="{{ $item->barCode }}" data-storage-count="{{ $item->storageCountByWarehouseId($warehouseId) }}" data-size="{{ $item->width + $item->height + $item->length }}" data-weight="{{ $item->weight }}" data-hasBattery="{{ $item->hasBattery }}">{{__('commodities.discard')}}</button>
@endif

@if(app('permission_guard')->can($className::permissionNameOfAction('destroy')) && $item->state == 'enabled' )
    <a href="{{ route($routeNameSpace . '.destroy', $item->id) }}" data-method="DELETE" data-confirm="{{__('app.confirm-disable')}}？" class="ivu-btn ivu-btn-error ivu-btn-small">{{__('app.disable')}}</a>
@endif

{{-- @if(\Auth::user()->can_use_bulk_service && $className == \App\BulkCommodity::class)
    <button class="ivu-btn ivu-btn-primary ivu-btn-small add-barcodes" href="{{ route('bulk.commodities.add-barcodes', ['id' => $item->id]) }}">{{__('commodities.add-barcode')}}</button>
@endif --}}
