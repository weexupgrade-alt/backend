
<form enctype="multipart/form-data" class="form-horizontal" action="{{ route('home.shipping-orders.update-order-manually', $order) }}" method="POST">
    {{ method_field('PATCH') }}
    {{ csrf_field() }}

    <input name="orderType" value="{{ request()->input('orderType') }}" type="hidden" />

    @include('components.form-item', ['name' => 'tracking_number', 'field' => 'Tracking Number', 'errors' => $errors, 'value' => $order->tracking_no])

    <div class="form-group">
        <label for="label" class="col-sm-2 control-label">Label</label>
        <div class="col-sm-10">
            <div class="row">
                <div class="col-sm-8">
                    <input type="file" accept="image/x-png,image/gif,image/jpeg,application/pdf" class="form-control" id="label" name="label" >
                </div>
            </div>
            @if ($order->raw_label_image_url)
                <div class="row">
                    <div class="col-sm-8" style="margin-top: 10px">
                        <a href="{{ $order->raw_label_image_url }}" target="_blank">查看Label</a>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button type="submit" class="ivu-btn ivu-btn-primary submit-button">保存</button>
        </div>
    </div>

</form>
