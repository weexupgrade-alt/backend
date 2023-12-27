<?php

return [
    // 未开通服务
    'unactivated-inventory-transfer-service' => '未开通退仓服务',
    'unactivated-bulk-service' => '未开通大宗服务',
    'unactivated-truck-service' => '未开通卡车服务',
    'unactivated-support-ticket-service' => '未开通站内信服务',
    'unactivated-direct-order-service' => '未开通虚拟仓业务',
    'unactivated-return-order-service' => '未开通退件认领功能',

    // 客户
    'invalid-user-id' => '无效的客户ID',

    // 产品
    'commodity-not-found' => '产品 :commodityId 不存在',
    'commodity-not-found-in-warehouse' => '仓库 :warehouseId 未找到产品 :commodityId',

    // 库存
    'out-of-stock' => '产品 :SKU 库存数量不足，订单产品数 :needCount，库存总数 :totalCount',
    'not-enough-inventory' => '库存不足',
    'not-enough-inventory-for' => ':key 库存不足',

    // 订单
    'invalid-order-id' => '无效的订单号',
    'invalid-order-state' => '订单状态错误 :state, 无法查看分箱单.',
    'invalid-order-price' => '订单无法计算价格',
    'invalid-zipcode' => '邮编 :zipcode 不在服务区域内',
    'create-order-failed' => '订单创建失败',
    'package-not-found' => '包材不存在，请重新选择包材',
    'box-required' => '没有设置箱子',
    'label-required' => ':key Label未上传',
    'item-required-for' => ':key 货物信息不完整',
    'tracking-required-for' => ':key Tracking未填写',
    'tracking-required' => '退仓扫描追踪号tracking不可为空',
    'direct-order-required' => '没有选择虚拟仓订单',
    'tracking-repeat' => ':key Tracking重复',

    // 费用
    'deduce-balance-failed' => '客户余额和信用额度不足，无法扣减余额，客户余额为： :beforeAmount，信用额度： :credit，尝试扣款金额：:amount，扣费原因： :remark',

    // 地址
    'name-required' => '未填写名称',
    'address-required' => '未填写地址',
    'city-required' => '未填写城市',
    'state-required' => '未填写州',
    'zipcode-required' => '未填写邮编',
    'barcode-required' => '条码不能为空',

    // 渠道
    'shipping-channel-required' => '未选择物流渠道',
    'invalid-shipping-channel' => '渠道 :key 不存在',
    'invalid-shipping-price' => '无法计算新渠道价格： :price',
    'shipping-channel-errors' => "物流渠道限制：\n :shipping-channel-errors",

    // 发货
    'delivery-error' => '发货信息 :deliveryIndex 中的 :message',
    'delivery-shipto-error' => '发货信息 :index 未填写表单信息',
    'delivery-items-error' => '发货信息 :index 未填写表单信息',
    'country-code-error' => '国家代码不正确',

    //权限不足
    'permission_denied' => '无权限，操作被拒绝，请联系管理员',
];
