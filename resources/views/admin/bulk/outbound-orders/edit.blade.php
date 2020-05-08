<div class="ant-card" style="height: 100%;">
    <div class="ant-card-body" style="padding: 0px;">
        <form enctype="multipart/form-data" class="form-horizontal" action="{{ route('admin.bulk-outbound-orders.update', $order) }}" method="POST">
            {{ method_field('PATCH') }}
            {{ csrf_field() }}

            @include('components.form-item', ['name' => 'tray_count', 'field' => '托盘数量', 'value' => $order->meta['tray_count'] ?? 0])

            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
                </div>
            </div>
        </form>
    </div>
</div>