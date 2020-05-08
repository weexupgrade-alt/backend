@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.change shipping method')])

        @component('components.box')
            @include('components.search-form', [
                'lockWarehouses' => true,
                'fields' => [
                    [
                        'name' => __('outbound-orders.order-id') . '/Tracking',
                        'key' => 'orderId',
                        'class' => 'ant-col-xxl-8',
                        'value' => $orderId
                    ]
                ]
            ])

            @isset($order)
                @component('components.panel', ['title' => __('menu.change shipping method')])
                    <form id="change-form" class="form-inline" method="POST" action="{{ route('admin.outbound-orders.change-order-shipping-channel', $order) }}">
                        {{ csrf_field() }}
                        {{ method_field('PATCH') }}
                        <div class="form-group">
                            <label for="new-channel" class="control-label">{{__('新运输渠道')}}：</label>
                            <?php
                            $channels = \App\ShippingChannel::all()->filter(function (\App\ShippingChannel $channel) {
                                return $channel->getAttribute('disabled') != 'true';
                            });
                            ?>
                            <select name="newChannelKey" id="new-channel" class="form-control">
                                @foreach($channels as $channel))
                                    <option value="{{ $channel->getAttribute('key') }}" @if($order->shipping_channel_key == $channel->getAttribute('key')) selected @endif>{{ $channel->getAttribute('chinese_name') }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary" id="confirm-submit">{{ __('alert.confirm') }}</button>
                        </div>
                    </form>
                @endcomponent

                <div style="margin-top: 10px"></div>
                @include('admin.outbound-orders.show', ['order' => $order ])
            @endisset
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
    $(function() {
       $('#confirm-submit').click(function() {
           $(this).attr('disabled', 'disabled');
           $(this).text('提交中...');
           $('#change-form').submit();
       });
    });
</script>
@endsection