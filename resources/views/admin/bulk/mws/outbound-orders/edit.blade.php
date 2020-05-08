<form enctype="multipart/form-data" class="form-horizontal"
      action="{{ route('admin.mws-bulk-outbound-orders.update', $order) }}" method="POST">
    {{ method_field('PATCH') }}
    {{ csrf_field() }}

    @include('components.form-item', ['name' => 'tray_count', 'field' => '托盘数量', 'value' => $order->meta['tray_count'] ?? 0])
    @include('components.form-item', ['type' => 'number', 'name' => 'pallet_height', 'field' => '托盘高度','min' => 0, 'max' => '72', 'value' => $order->meta['pallet_height'] ?? 0])
    @include('components.form-item', ['type' => 'switch', 'name' => 'is_stacked', 'field' => '托盘是否叠放', 'value' => $order->meta['is_stacked'] ?? 0])

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待...">保存</button>
        </div>
    </div>

</form>
