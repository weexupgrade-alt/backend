<form enctype="multipart/form-data" class="form-horizontal"
      action="{{ route('bulk.outbound-order-deliveries.update-slip', ['id' => $delivery->id]) }}" method="POST">
    {{ method_field('PATCH') }}
    {{ csrf_field() }}

    @if($delivery->order()->first()->type == \App\BulkOutboundOrder::TYPE_FBA && $delivery->order->user->isMws())
        <div class="form-group">
            <label for="label" class="col-sm-2 control-label">亚马逊承运</label>
            <div class="col-sm-10">
                <div class="row">
                    <div class="col-sm-8">
                        <input type="checkbox" id="is_partnered" name="is_partnered" @if($delivery->is_partnered) checked @endif style="margin-top:10px" >
                    </div>
                </div>
            </div>
        </div>

        @include('components.form-item', [
            'name' => 'shipment_type',
            'field' => '货件类型',
            'value' => $delivery->shipment_type,
            'collections' => [
                ['SP', 'SP'],
                ['LTL', 'LTL'],
            ]
        ])
    @endif

    @if (empty($unfitBarcodes))
    @php $customChannel = ['custom_channel', '自提发货']; @endphp
    @else
    @php $customChannel = ['custom_channel', '自提发货', '该计划中包含条码'.implode(', ', $unfitBarcodes).'，入仓时间不满30天且没有换条码，无法选择自提渠道发货']; @endphp
    @endif

    @include('components.form-item', [
        'id' => 'shipping_channel_key_div',
        'name' => 'shipping_channel_key',
        'field' => '发货渠道',
        'value' => $delivery->shipping_channel_key,
        'collections' => [
            ['ups', 'UPS'], ['fedex', 'Fedex'], ['truck', '卡车'], $customChannel
        ]
    ])
    <div class="form-group">
        <label for="label" class="col-sm-2 control-label">箱唛</label>
        <div class="col-sm-10">
            <div class="row">
                <div class="col-sm-8">
                    <input type="file" accept="image/x-png,image/gif,image/jpeg,application/pdf" class="form-control"
                           id="packing-slip" name="packing_slip">
                </div>
            </div>

            @if ($delivery->packing_slip_url)
                <div class="row">
                    <div class="col-sm-8" style="margin-top: 10px">
                        <a href="{{ $delivery->packing_slip_url }}" target="_blank">查看箱唛</a>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="form-group bill-of-landing-container"
         @if($delivery->shipping_channel_key != 'truck') style="display: none" @endif>
        <label for="label" class="col-sm-2 control-label">提货单</label>
        <div class="col-sm-10">
            <div class="row">
                <div class="col-sm-8">
                    <input type="file" accept="image/x-png,image/gif,image/jpeg,application/pdf" class="form-control"
                           id="bill-of-landing" name="bill_of_landing">
                </div>
            </div>

            @if ($delivery->bill_of_landing)
                <div class="row">
                    <div class="col-sm-8" style="margin-top: 10px">
                        <a href="{{ $delivery->bill_of_landing }}" target="_blank">查看提货单</a>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-10">
            <button data-disable-with="请等待..." type="submit" class="ivu-btn ivu-btn-primary submit-button">保存</button>
        </div>
    </div>

</form>
<script>
    $(function () {

        $('#shipping_channel_key').change(function () {
            var value = $(this).val();
            if (value === 'truck') {
                $(".bill-of-landing-container").show();
            } else {
                $(".bill-of-landing-container").hide();
            }

        });

        $("#is_partnered").click(function () {
            if($(this).prop('checked') == true) {
                $('#shipping_channel_key_div').css('display', 'none');
            }else {
                $('#shipping_channel_key_div').css('display', 'block');
            }
        })

        var is_partnered = '{{ $delivery->is_partnered }}';

        if (is_partnered) {
            $('#shipping_channel_key_div').css('display', 'none');
        } else {
            $('#shipping_channel_key_div').css('display', 'block');
        }
    })
</script>