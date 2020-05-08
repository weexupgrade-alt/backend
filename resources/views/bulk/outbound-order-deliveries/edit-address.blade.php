<form enctype="multipart/form-data" class="form-horizontal" action="{{ route('bulk.outbound-order-delivery.address-save', $delivery) }}" method="POST">
    {{ csrf_field() }}

    @include('components.form-item', ['name' => 'company_name', 'field' => '名称', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'state', 'field' => '州', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'city', 'field' => '城市', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'street1', 'field' => '地址', 'errors' => $errors, 'value' => ''])
    @include('components.form-item', ['name' => 'postal_code', 'field' => '邮编', 'errors' => $errors, 'value' => ''])

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
        </div>
    </div>

</form>
