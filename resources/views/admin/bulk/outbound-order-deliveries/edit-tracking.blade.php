<div class="ant-card" style="height: 100%;">
    <div class="ant-card-body" style="padding: 0px;">
        <form enctype="multipart/form-data" class="form-horizontal" action="{{ route('admin.bulk-outbound-order-deliveries.batch-upload-tracking', $delivery) }}" method="POST">
            {{ method_field('PATCH') }}
            {{ csrf_field() }}

            @include('components.form-item', [
                'type' => 'textarea',
                'fullsize' => true,
                'name' => 'tracking_numbers',
                'placeholder' => '粘贴Tracking到此处，一行一个；行1为箱子1，行2为箱子2，行留空则该箱不填Tracking，以此类推',
                'field' => 'Tracking Numbers',
                'errors' => $errors,
                'value' => ''
            ])

            <div class="form-group">
                <div style="margin-left:15px;">
                    <button type="submit" class="ivu-btn ivu-btn-primary submit-button" data-disable-with="请等待..." >保存</button>
                </div>
            </div>
        </form>
    </div>
</div>