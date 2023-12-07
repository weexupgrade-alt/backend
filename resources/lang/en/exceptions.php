<?php

return [
    // 未开通服务
    'unactivated-inventory-transfer-service' => 'Inventory Transfer Service is not Activated',
    'unactivated-bulk-service' => 'Bulk Service is not Activated',
    'unactivated-truck-service' => 'Truck Service is not Activated',
    'unactivated-support-ticket-service' => 'Message Center is not Activated',
    'unactivated-direct-order-service' => 'ZIPTO Direct Order Service is not Activated',
    'unactivated-return-order-service' => 'Return Claim Service is not Activated',

    // 客户
    'invalid-user-id' => 'Invalid User ID',

    // 产品
    'commodity-not-found' => 'Invalid commodity :commodityId',
    'commodity-not-found-in-warehouse' => 'Unable to find product :commodityId in warehouse :warehouseId',

    // 库存
    'out-of-stock' => 'Commodity SKU :SKU Out of Stock. Order Qty :needCount, Total Qty in Stock :totalCount',
    'not-enough-inventory' => 'Not enough inventory',
    'not-enough-inventory-for' => ':key Not enough inventory',

    // 订单
    'invalid-order-id' => 'Invalid Order ID',
    'invalid-order-state' => 'Order status :state not correct, unable to review packing list.',
    'invalid-order-price' => 'Unable to calculate order cost',
    'invalid-zipcode' => 'Zipcode :zipcode is not valid',
    'create-order-failed' => 'Unable to create the order',
    'package-not-found' => 'Invalid package option. Please adjust your selection.',
    'box-required' => 'Please select at least one box for products',
    'label-required' => 'Label is required for :key',
    'item-required-for' => 'Ship item is required for :key',
    'tracking-required-for' => 'Tracking number is required for :key',
    'tracking-required' => 'Tracking number is required',
    'direct-order-required' => 'Zipto Direct Order number is required',
    'tracking-repeat' => 'Tracking number is repeated :key',

    // 费用
    'deduce-balance-failed' => 'Low Balance Alert: Unable to process your order. Remaining Balance: :beforeAmount, Credit: :credit, Order Total: :amount, Order processing: :remark',

    // 地址
    'name-required' => 'Name is required',
    'address-required' => 'Address is required',
    'city-required' => 'City is required',
    'state-required' => 'State is required',
    'zipcode-required' => 'Zipcode is required',
    'barcode-required' => 'Barcode is required',

    // 渠道
    'shipping-channel-required' => 'Shipping service option is required',
    'invalid-shipping-channel' => 'Invalid shipping service option :key',
    'invalid-shipping-price' => 'Unable to calculate new shipping cost: :price',
    'shipping-channel-errors' => "Invalid shipping service option. Your order is being restricted from this option. \n :shipping-channel-errors",

    // 发货
    'delivery-error' => 'Shipment Info :deliveryIndex : :message',
    'delivery-shipto-error' => 'Shipment info :index , address information reqiured',
    'delivery-items-error' => 'Shipment info :index , item information required',
    'country-code-error' => 'Invalid country code',

    //权限不足
    'permission_denied' => 'permission denied',
];
