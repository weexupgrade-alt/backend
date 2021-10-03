@foreach($order->deliveries as $index => $delivery)
    @component('components.panel', ['title' => '发货信息' . ($index + 1), 'type' => 'success'])
        @include('bulk.outbound-orders.partials.delivery', [
            'delivery' => $delivery
        ])

        @include('bulk.outbound-orders.partials.items', [
            'delivery' => $delivery
        ])

        @include('components.price-table', ['priceTable' => $order->price_table, 'hideDiscount' => true])

        @include('bulk.outbound-orders.partials.boxes', [
            'delivery' => $delivery
        ])
    @endcomponent
    <div style="margin-top: 10px"></div>
@endforeach