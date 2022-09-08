@extends('layouts.empty')

@section('content')
    @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 0px;">
                <form action="{{ route('home.online-charge.create', ['token' => request()->input('token')]) }}"
                      method="POST" id="charge-form" class="ant-form ant-form-horizontal ant-form-hide-required-mark">
                    {{ csrf_field() }}

                    <div class="ant-row ant-form-item" style="margin-top: 20px;">
                        <div class="ant-col ant-form-item-label ant-col-xs-24 ant-col-sm-7">
                            <label for="balance" class="ant-form-item-required" title="">
                                <span>{{ __('app.charge-deposit') }}</span>
                            </label>
                        </div>
                        <div class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-sm-12 ant-col-md-10">
                            <div class="ant-form-item-control">
                            <span class="ant-form-item-children">
                                <p style="margin-bottom: 0">$ {{ \Auth::user()->balance }}</p>
                            </span>
                            </div>
                        </div>
                    </div>

                    @include('components.form-item', [
                        'name' => 'amount',
                        'id' => 'amount',
                        'field' => __('app.charge-amount'),
                        'tips' => __('app.charge-tip')
                    ])

                    @include('components.form-item', [
                        'name' => 'payment',
                        'id' => 'payment',
                        'field' => __('app.payment'),
                        'value' => 'paypal',
                        'radios' => [
                            ['paypal', __('app.paypal')],
                            ['joinpay-union', __('app.online-transfer')],
                            ['joinpay-wechat', __('app.wechat-pay')],
                        ],
                    ])

                    <div class="bank_div ant-tag-hidden">
                        @include('components.form-item', [
                        'name' => 'bank',
                        'id' => 'bank',
                        'field' => __('app.select-bank'),
                        # 读取 config('payment.joinpay.bank_list') 配置
                        'collections' => config('payments.joinpay.bank_list')
                    ])
                    </div>


                    <div class="ant-row ant-form-item">
                        <div
                            class="ant-col ant-form-item-control-wrapper ant-col-xs-24 ant-col-xs-offset-0 ant-col-sm-10 ant-col-sm-offset-7">
                            <div class="ant-form-item-control">
                                <div class="ant-form-item-children">
                                    <span id="pay-result" data-result="" style="display:none;"></span>
                                    <button type="button" id="charge-submit"
                                            class="ant-btn ant-btn-primary ant-btn-two-chinese-chars">
                                        <span>{{ __('app.submit') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endcomponent
@endsection

@section('js')
    <script>
        $(function () {
            $('input[name=payment]').change(function () {
                var target = $('#amount .help-block');
                // 如果选择的是网银支付，显示银行选择框
                if ($(this).val() === 'joinpay-union') {
                    $('.bank_div').removeClass('ant-tag-hidden');
                } else {
                    $('.bank_div').addClass('ant-tag-hidden');
                }
                if (this.value === 'paypal') {
                    target.show();
                } else {
                    target.hide();
                }
            });
            $('#charge-submit').click(function () {
                var payment = $("input[name=payment]:checked").val();
                var amount = $("input[name=amount]").val();

                $(this).attr('disabled', 'disabled');
                $(this).text('提交中...');

                if (payment == 'joinpay-wechat') {
                    $.ajax({
                        url: "{{ route('home.online-charge.create', ['token' => request()->input('token')]) }}",
                        method: 'POST',
                        dataType: 'json',
                        data: {
                            amount: amount,
                            payment: 'joinpay-wechat'
                        },
                        success: function (response) {
                            $('#pay-result').data("result", response.orderid);
                            bootbox.alert({
                                size: 'small',
                                title: '请扫描下方的二维码完成付款',
                                message: '<img style="width:270px;height:270px;margin:0px auto;" src=' + response.qrcode + ' />',
                                callback: function () {
                                    window.location.reload();
                                }
                            })
                        },
                        error: function (error) {
                            bootbox.alert(error.responseJSON.message);
                        }
                    });
                    return;
                }

                $('#charge-form').submit();
            });
            var timeoutId = setInterval(function () {
                var orderid = $('#pay-result').data("result");
                if (!orderid) {
                    return;
                }
                $.ajax({
                    url: "{{ route('home.online-charge.search', ['token' => request()->input('token')]) }}",
                    method: 'GET',
                    dataType: 'json',
                    data: {
                        paymentId: orderid,
                    },
                    success: function (response) {
                        if (response.result == 'success') {
                            bootbox.alert({
                                size: 'small',
                                message: "支付成功",
                                callback: function () {
                                    window.location.reload();
                                }
                            })
                            clearTimeout(timeoutId);
                        }
                    }
                });
            }, 3000);
        })
    </script>
@endsection
