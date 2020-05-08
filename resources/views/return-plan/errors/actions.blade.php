@if ($item->state == \App\ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS)
<a data-method="PATCH" href="{{ route('return-plan.errors.update', ['error' => $item->id, 'action' => 'discard']) }}" class="ivu-btn ivu-btn-primary ivu-btn-small" data-confirm="确认弃置？">弃置</a>
<a data-method="PATCH" href="{{ route('return-plan.errors.update', ['error' => $item->id, 'action' => 'change-barcode', 'new_barcode' => 'newBarcode']) }}" data-submitable="false" class="ivu-btn ivu-btn-primary ivu-btn-small change-barcode">换标</a>
<a data-method="PATCH" href="{{ route('return-plan.errors.update', ['error' => $item->id, 'action' => 'take-photo']) }}" class="ivu-btn ivu-btn-primary ivu-btn-small" data-confirm="确认请求拍照？">拍照</a>
@endif

@if ($item->state == \App\ReturnPlanEntryError::STATE_PHOTO_TAKEN)
    <a data-method="PATCH" href="{{ route('return-plan.errors.update', ['error' => $item->id, 'action' => 'discard']) }}" class="ivu-btn ivu-btn-primary ivu-btn-small" data-confirm="确认弃置？">弃置</a>
    <a data-method="PATCH" href="{{ route('return-plan.errors.update', ['error' => $item->id, 'action' => 'change-barcode', 'new_barcode' => 'newBarcode']) }}" data-submitable="false" class="ivu-btn ivu-btn-primary ivu-btn-small change-barcode">换标</a>
@endif

@if($item->hasImages())
    <a href="{{ route('return-plan.errors.show', $item->id) }}" class="ivu-btn ivu-btn-primary ivu-btn-small">查看照片</a>
@endif
