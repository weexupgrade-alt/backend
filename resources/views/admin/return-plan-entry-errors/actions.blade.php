@if ($item->state == \App\ReturnPlanEntryError::STATE_WAITING_FOR_TAKE_PHOTO)
    <a class="btn btn-xs btn-primary" href="{{ route('admin.return-plan-entry-errors.edit', $item) }}">拍照上传</a>
@endif

@if ($item->hasImages())
    <a class="btn btn-xs btn-primary" href="{{ route('admin.return-plan-entry-errors.show', $item) }}">查看照片</a>
@endif