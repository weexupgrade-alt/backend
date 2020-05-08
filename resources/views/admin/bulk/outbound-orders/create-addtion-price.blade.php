<form enctype="multipart/form-data" class="form-horizontal" action="{{ route('admin.bulk-outbound-orders.store-addtion-price', $order) }}" method="POST">
    {{ method_field('PATCH') }}
    {{ csrf_field() }}

    <input type="hidden" name="charge_name" id="charge_name" class="form-control" value="处理费">

    @include('components.form-item', ['name' => 'name', 'field' => '附加费用名称', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'price', 'field' => '附加费用金额', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'remark', 'field' => '附加费用备注', 'errors' => $errors, 'value' => ''])

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
        </div>
    </div>
</form>
