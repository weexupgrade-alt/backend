<div class="ant-card" style="height: 100%;">
    <div class="ant-card-body" style="padding: 0px;">
        <form enctype="multipart/form-data" class="form-horizontal" action="{{ route('bulk.outbound-orders.remark-save', $order) }}" method="POST">
            {{ method_field('PATCH') }}
            {{ csrf_field() }}

            @include('components.form-item', [
                'type' => 'textarea',
                'fullsize' => true,
                'name' => 'remark',
                'placeholder' => '添加备注',
                'field' => '备注',
                'errors' => $errors,
                'value' => $order->remark
            ])

            <div class="form-group">
                <div style="margin-left:15px;">
                    <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
                </div>
            </div>
        </form>
    </div>
</div>