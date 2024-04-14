<?php

return [
    'insufficient_balance' => [
        'zh_CN' => '您当前账户余额已不足，为不影响您发货，请安排充值。',
        'en' => 'Your balance is low, in case our service is holding up, would please charge at your convenience.',
    ],

    'insufficient_balance_delivery' => [
        'zh_CN' => '您当前账户余额不足（:amount元），:orderId订单无法发货，订单金额:orderamount，请安排充值。',
        'en' => 'Your balance is low, in case our service is holding up, would please charge at your convenience.',
    ],
    'setting_insufficient_balance' => [
        'zh_CN' => '您当前账户余额已低于:balance，为不影响您发货，请安排充值。',
        'en' => 'Your balance is lower than :balance, in case our service is holding up, would please charge at your convenience.'
    ],
    'sku_insufficient' => [
        'zh_CN' => '您的:sku已缺货，请安排补货。',
        'en' => 'Your :sku has ran out of inventory, would please arrange for new entry.'
    ],
    'setting_sku_insufficient' => [
        'zh_CN' => '您的:sku的库存已经低于预设的:count，请安排补货。',
        'en' => 'Your inventory of :sku is lower than :count, would please arrange for new entry'
    ],
    'new_support_ticket_reply' => [
        'zh_CN' => '客户：:user_id, 您的工单有新回复，请查看',
        'en' => 'Dear Custom :user_id, Your support ticket have new reply, please check',
    ],
    'new_transfer_log' => [
        'zh_CN' => '库存转移：条码 :bar_code 转移:count到流通区货架',
        'en' => 'Storage Transfer, BarCode :bar_code Transfer :count to Regular Inventory',
        'group' => 'transfer_log'
    ],
    'transfer_log' => [
        'zh_CN' => '库存转移：条码 :bar_code 转移:count到:position',
        'en' => 'Storage Transfer, BarCode :bar_code Transfer :count to Regular Inventory, Position :position',
        'group' => 'transfer_log'
    ],
    'entry_received' => [
        'zh_CN' => '您的头程 :entry_id 已收货并上架。',
        'en' => 'Your entry of :entry_id has been received and processed.',
    ],
    'return_plan_processed' => [
        'zh_CN' => '您的退仓单 :plan_id 已经扫描处理完成。',
        'en' => 'Your return order of :plan_id has been processed.',
    ],
    'bulk_order_sub_box_processed' => [
        'zh_CN' => '您的大宗货订单:order_id 已经装箱完成，请上传相关文件。',
        'en' => 'Your bulk order of :order_id has finishing packing, would please update related paperwork'
    ],
    'bulk_order_shipped' => [
        'zh_CN' => '您的大宗货订单 :order_id 已发货。',
        'en' => 'Your bulk order of :order_id has been sent out.'
    ],
    'user_create_entry' => [
        'zh_CN' => '客户 :user_id 创建头程入仓计划 :entry_id。',
        'en' => 'Customer :user_id has created an Entry of :entry_id.',
        'group' => 'create_entry'
    ],
    'user_create_bulk_entry' => [
        'zh_CN' => '客户 :user_id 创建大宗入仓计划 :entry_id。',
        'en' => 'Customer :user_id has created a Bulk Entry of :entry_id.'
    ],
    'user_create_return_plan' => [
        'zh_CN' => '客户 :user_id 创建退仓计划 :plan_id。',
        'en' => 'Customer :user_id has created return plan :plan_id.',
        'group' => 'return_plan'
    ],
    'bulk_to_common' => [
        'zh_CN' => ':origin_barcode的大宗货产品转为:barcode后上架，:source_position。',
        'en' => 'Customer has converted :origin_sku and :origin_barcode to :barcode, :source_position.',
        'group' => 'bulk_to_common'
    ],
    'commodity_to_bulk' => [
        'zh_CN' => ':origin_barcode的小包产品转为:barcode后上架，数量: :count, 目标储位: :target_position, 源储存位置: :source_position(:warehouse_id)',
        'en' => 'Customer has converted :origin_sku and :origin_barcode to :barcode, count: :count, target positon: :target_position, source position: :source_position(:warehouse_id)',
        'group' => 'commodity_to_bulk'
    ],
    'user_bulk_discard' => [
        'zh_CN' => '客户 :user_id 请求对:bar_code进行弃置处理，数量:count。',
        'en' => 'Customer :user_id has request to discard :bar_code, number :count'
    ],
    'user_commodity_discard' => [
        'zh_CN' => '客户 :user_id 请求对小包商品:bar_code进行弃置处理，数量:count。',
        'en' => 'Customer :user_id has request to discard commodity:bar_code, number :count'
    ],

    'return_plan_logged_entry_created' => [
        'zh_CN' => '客户:user_id创建了退仓计划:entry_id，包含了:tracking，请处理。',
        'en' => '客户:user_id创建了退仓计划:entry_id，包含了:tracking，请处理。'
    ],
    'return_plan_error_created' => [
        'zh_CN' => ':entry_id有不能正常处理的产品，需要选择处理方式',
        'en' => ':entry_id有不能正常处理的产品，需要选择处理方式',
    ],

    'user_create_count_request' => [
        'zh_CN' => '客户:user_id 的:entry_id大宗头程申请清点',
        'en' => 'Customer :user_id Entry of :entry_id create a count request',
    ],

    'user_create_return_plan_commodity' => [
        'zh_CN' => '客户 :user_id的退仓计划:plan_id重新进行扫描, WS位置:index',
        'en' => 'Customer :user_id has plan :plan_id to scan',
        'group' => 'return_plan'
    ],
    'user_claim_return_plan' => [
        'zh_CN' => '客户 :user_id的退仓计划:plan_id已认领，WS位置 :index, 上架储位 :position',
        'en' => 'Customer :user_id has claim plan :plan_id, WS :index, position :position',
        'group' => 'return_plan'
    ],

    'shipping_channel_changed' => [
        'zh_CN' => '您好，您的出库单 :order_id 根据仓库实际操作，跟踪号已改为 :tracking，请核对',
        'en' => 'OutboundOrder:order_id tracking has changed to :tracking',
    ],

    'container_expire' => [
        'zh_CN' => '截至今日， Tracking：:plan_id，于:date扫入， 储位仓租已三个月没有交纳(储位：:position)，当前欠费金额:amount，需要进行销毁处理',
        'en' => 'Tracking：:plan_id has expired, need to destroy',
        'group' => 'tracking_expire'
    ],

    'bulk_order_reay_to_shipping' => [
        'zh_CN' => '您好，你创建的大宗订单:orderId已经准备发货，总金额为:orderAmount，当前账户余额为:userAmount，为不影响正常发货，请根据情况安排充值，谢谢',
        'en' => 'BulkOrder:orderId ready to shipping , orderAount:orderAmount, userAccount:userAmount',
    ],

    'bulk_order_wait_to_shipping' => [
        'zh_CN' => '您好，你创建的大宗订单:orderId余额不足未能发货， 逾期:day天，收取滞纳金:orderAmount，为不影响正常发货，请根据情况安排充值，谢谢',
        'en' => 'BulkOrder:orderId wait to shipping , orderAount:orderAmount',
    ],

    'arrearage_notice' => [
        'zh_CN' => ':message',
        'en' => 'BulkOrder:orderId wait to shipping , orderAount:orderAmount',
    ],

    'send_reward' => [
        'zh_CN' => '感谢使用至美通海外仓的服务，同时为了感谢您的支持，已向您的账户中发送$50的奖励，谢谢',
        'en' => '感谢使用至美通海外仓的服务，同时为了感谢您的支持，已向您的账户中发送$50的奖励，谢谢',
    ],

    'support_notice' => [
        'zh_CN' => '您好，我们已收到您所提交的工单，工单号，正在努力为您解决问题，请耐心等候。任何情况我们会第一时间与您联系。感谢选择使用至美通海外仓！',
        'en' => '您好，我们已收到您所提交的工单，工单号，正在努力为您解决问题，请耐心等候。任何情况我们会第一时间与您联系。感谢选择使用至美通海外仓！',
    ],
    'truck_delivery_change' => [
        'zh_CN' => '您的卡车送货单:delivery_sn费用发生变更，费用名目:charge_names，总费用:charge_total',
        'en' => '您的卡车送货单:delivery_sn费用发生变更，费用名目:charge_names，总费用:charge_total',
    ],

    'client_commodity_change_type' => [
        'zh_CN' => '您提交的:type任务:status，仓库 :warehouse, SKU :sku ,  条码 :barCode , 转移数量 :count .',
        'en' => '您提交的:type任务:status，仓库 :warehouse, SKU :sku ,  条码 :barCode , 转移数量 :count .',
    ],
    'host_commodity_change_type' => [
        'zh_CN' => '客户 :user_id 创建了:type 任务，请及时处理。',
        'en' => '客户 :user_id 创建了:type 任务，请及时处理。',
    ]
];
