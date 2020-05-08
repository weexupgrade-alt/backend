<div class="ant-card" style="height: 100%;">
    <div class="ant-card-body" style="padding: 0px;">
        <form enctype="multipart/form-data" class="form-horizontal" action="{{ route('admin.bulk-outbound-order-delivery-boxes.upload-tracking', $box) }}" method="POST">
            {{ method_field('PATCH') }}
            {{ csrf_field() }}

            @include('components.form-item', ['name' => 'tracking_number', 'field' => 'Tracking Number', 'errors' => $errors, 'value' => $box->tracking_no])

            <div class="form-group">
                <label for="label" class="col-sm-2 control-label">Label</label>
                <div class="col-sm-10">
                    <div class="row">
                        <div class="col-sm-8">
                            <input type="file" accept="image/x-png,image/gif,image/jpeg,application/pdf" class="form-control" id="label" name="label" >
                        </div>
                    </div>
                    @if ($box->label_image_url)
                        <div class="row">
                            <div class="col-sm-8" style="margin-top: 10px">
                                <a href="{{ $box->label_image_url }}" target="_blank">查看Label</a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            @include('components.form-item', ['name' => 'base_shipping_charge', 'field' => '运费', 'errors' => $errors, 'value' => $box->base_shipping_charge])
            @include('components.form-item', ['name' => 'weight', 'field' => '重量', 'errors' => $errors, 'value' => $box->weight])

            @include('components.form-item', ['name' => 'packing_material_id', 'field' => '包材', 'value' => $box->packing_material_id, 'collections' => \App\PackingMaterial::all()->map(function($material) {
                return [$material->id, $material->name];
            })])

            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
                </div>
            </div>
        </form>
    </div>
</div>