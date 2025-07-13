<?php

// @codingStandardsIgnoreStart
return [
    'insufficient_balance' => [
        'zh_CN' => '您当前账户余额已不足，为不影响您发货，请安排充值。',
        'en_US' => 'Your account balance is insufficient. To avoid affecting your shipments, please arrange for a recharge.',
        // 固定结构，信息中的对应参数名字 写到数组的 value 字段内
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],
    'binding_box_tracking_success' => [
        'zh_CN' => '您的入库单：:order_no 对应箱子 :box （:tracking_no）已签收。',
        'en' => 'Your inbound order :order_no corresponds to box :box (:tracking_no) has been received.',
        'params' => [
            'order_no' => 'order_no',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => 'tracking_no',
        ],
        'group' => 'inbound',
    ],
    'insufficient_balance_delivery' => [
        'zh_CN' => '您当前账户余额不足（:amount元），:orderId订单无法发货，订单金额:orderamount，请安排充值。',
        'en_US' => 'Your account balance is insufficient (:amount). Order :orderId cannot be shipped (order amount: :orderamount). Please arrange for a recharge.',
        'params' => [
            'order_no' => 'orderId',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],
    'setting_insufficient_balance' => [
        'zh_CN' => '您当前账户余额已低于:balance，为不影响您发货，请安排充值。',
        'en_US' => 'Your account balance is below :balance. To avoid affecting your shipments, please arrange for a recharge.',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],
    'sku_insufficient' => [
        'zh_CN' => '您的:sku已缺货，请安排补货。',
        'en_US' => 'Your :sku is out of stock. Please arrange for replenishment.',
        'params' => [
            'order_no' => null,
            'SKU' => 'sku',
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inventory_reminder',
    ],
    'setting_sku_insufficient' => [
        'zh_CN' => '您的:sku的库存已经低于预设的:count，请安排补货。',
        'en_US' => 'Your inventory of :sku is below the preset threshold of :count. Please arrange for replenishment.',
        'params' => [
            'order_no' => null,
            'SKU' => 'sku',
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inventory_reminder',
    ],
    'new_support_ticket_reply' => [
        'zh_CN' => '客户：:user_id, 您的工单有新回复，请查看',
        'en_US' => 'Customer :user_id, your support ticket has a new reply. Please check.',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'support',
    ],
    'new_transfer_log' => [
        'zh_CN' => '库存转移：条码 :bar_code 转移:count到流通区货架',
        'en_US' => 'Inventory transfer: Barcode :bar_code transferred :count items to circulation area shelves',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'bar_code',
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],
    'transfer_log' => [
        'zh_CN' => '库存转移：条码 :bar_code 转移:count到:position',
        'en_US' => 'Inventory transfer: Barcode :bar_code transferred :count items to :position',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'bar_code',
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],
    'entry_received' => [
        'zh_CN' => '您的头程 :entry_id 已收货并上架。',
        'en_US' => 'Your entry of :entry_id has been received and processed.',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'return_plan_processed' => [
        'zh_CN' => '您的退仓单 :plan_id 已经扫描处理完成。',
        'en_US' => 'Your return order of :plan_id has been processed.',
        'params' => [
            'order_no' => 'plan_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'bulk_order_sub_box_processed' => [
        'zh_CN' => '您的大宗货订单:order_id 已经装箱完成，请上传相关文件。',
        'en_US' => 'Your bulk order of :order_id has finishing packing, would please update related paperwork',
        'params' => [
            'order_no' => 'order_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'outbound',
    ],
    'bulk_order_shipped' => [
        'zh_CN' => '您的大宗货订单 :order_id 已发货。',
        'en_US' => 'Your bulk order of :order_id has been sent out.',
        'params' => [
            'order_no' => 'order_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'outbound',
    ],
    'user_create_entry' => [
        'zh_CN' => '客户 :user_id 创建头程入仓计划 :entry_id。',
        'en_US' => 'Customer :user_id has created an Entry of :entry_id.',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'user_create_bulk_entry' => [
        'zh_CN' => '客户 :user_id 创建大宗入仓计划 :entry_id。',
        'en_US' => 'Customer :user_id has created a Bulk Entry of :entry_id.',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'user_create_return_plan' => [
        'zh_CN' => '客户 :user_id 创建退仓计划 :plan_id。',
        'en_US' => 'Customer :user_id has created return plan :plan_id.',
        'params' => [
            'order_no' => 'plan_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'bulk_to_common' => [
        'zh_CN' => ':origin_barcode的大宗货产品转为:barcode后上架，:source_position。',
        'en_US' => 'Customer has converted :origin_sku and :origin_barcode to :barcode, :source_position.',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'barcode',
            'original_barcode' => 'origin_barcode',
            'tracking_no' => null,
        ],
        'group' => 'bulk_to_common'
    ],
    'commodity_to_bulk' => [
        'zh_CN' => ':origin_barcode的小包产品转为:barcode后上架，数量: :count, 目标储位: :target_position, 源储存位置: :source_position(:warehouse_id)',
        'en_US' => 'Customer has converted :origin_sku and :origin_barcode to :barcode, count: :count, target positon: :target_position, source position: :source_position(:warehouse_id)',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'barcode',
            'original_barcode' => 'origin_barcode',
            'tracking_no' => null,
        ],
        'group' => 'commodity_to_bulk'
    ],
    'user_bulk_discard' => [
        'zh_CN' => '客户 :user_id 请求对:bar_code进行弃置处理，数量:count。',
        'en_US' => 'Customer :user_id has requested to discard bulk item :bar_code, quantity: :count',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'bar_code',
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],
    'user_commodity_discard' => [
        'zh_CN' => '客户 :user_id 请求对小包商品:bar_code进行弃置处理，数量:count。',
        'en_US' => 'Customer :user_id has requested to discard commodity :bar_code, quantity: :count',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => 'bar_code',
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],

    'return_plan_logged_entry_created' => [
        'zh_CN' => '客户:user_id创建了退仓计划:entry_id，包含了:tracking，请处理。',
        'en_US' => 'Customer :user_id created return plan :entry_id with tracking :tracking. Please process.',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => 'tracking',
        ],
        'group' => 'inbound',
    ],
    'return_plan_error_created' => [
        'zh_CN' => ':entry_id有不能正常处理的产品，需要选择处理方式',
        'en_US' => 'Return plan :entry_id has items that cannot be processed normally. Please select handling method.',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],

    'user_create_count_request' => [
        'zh_CN' => '客户:user_id 的:entry_id大宗头程申请清点',
        'en_US' => 'Customer :user_id has requested counting for bulk entry :entry_id',
        'params' => [
            'order_no' => 'entry_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],

    'user_create_return_plan_commodity' => [
        'zh_CN' => '客户 :user_id的退仓计划:plan_id重新进行扫描, WS位置:index',
        'en_US' => 'Customer :user_id is rescanning return plan :plan_id, WS position: :index',
        'params' => [
            'order_no' => 'plan_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],
    'user_claim_return_plan' => [
        'zh_CN' => '客户 :user_id的退仓计划:plan_id已认领，WS位置 :index, 上架储位 :position',
        'en_US' => 'Customer :user_id has claimed return plan :plan_id, WS position: :index, storage location: :position',
        'params' => [
            'order_no' => 'plan_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'inbound',
    ],

    'shipping_channel_changed' => [
        'zh_CN' => '您好，您的出库单 :order_id 根据仓库实际操作，跟踪号已改为 :tracking，请核对',
        'en_US' => 'Your outbound order :order_id tracking number has been updated to :tracking based on warehouse operations. Please verify.',
        'params' => [
            'order_no' => 'order_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => 'tracking',
        ],
        'group' => 'change_notification',
    ],

    'container_expire' => [
        'zh_CN' => '截至今日， Tracking：:plan_id，于:date扫入， 储位仓租已三个月没有交纳(储位：:position)，当前欠费金额:amount，需要进行销毁处理',
        'en_US' => 'As of today, tracking :plan_id scanned in on :date (storage location: :position) has unpaid storage fees for 3 months (current arrears: :amount). Disposal is required.',
        'params' => [
            'order_no' => 'plan_id',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],

    'bulk_order_reay_to_shipping' => [
        'zh_CN' => '您好，你创建的大宗订单:orderId已经准备发货，总金额为:orderAmount，当前账户余额为:userAmount，为不影响正常发货，请根据情况安排充值，谢谢',
        'en_US' => 'Your bulk order :orderId is ready for shipping. Total amount: :orderAmount, current account balance: :userAmount. To avoid shipment delays, please arrange for recharge as needed. Thank you.',
        'params' => [
            'order_no' => 'orderId',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],

    'bulk_order_wait_to_shipping' => [
        'zh_CN' => '您好，你创建的大宗订单:orderId余额不足未能发货， 逾期:day天，收取滞纳金:orderAmount，为不影响正常发货，请根据情况安排充值，谢谢',
        'en_US' => 'Your bulk order :orderId cannot be shipped due to insufficient balance. Overdue for :day days with late fee: :orderAmount. To resume normal shipping, please arrange for recharge as needed. Thank you.',
        'params' => [
            'order_no' => 'orderId',
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'balance_reminder',
    ],

    'arrearage_notice' => [
        'zh_CN' => '您有未付账单，请及时续费！',
        'en_US' => 'There are unpaid bills, please pay attention to the renewal!',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
    ],

    'send_reward' => [
        'zh_CN' => '感谢使用至美通海外仓的服务，同时为了感谢您的支持，已向您的账户中发送$50的奖励，谢谢',
        'en_US' => 'Thank you for using Zipto Overseas Warehouse services. To show our appreciation for your support, we have credited $50 to your account. Thank you!',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
    ],

    'support_notice' => [
        'zh_CN' => '您好，我们已收到您所提交的工单，正在努力为您解决问题，请耐心等候。任何情况我们会第一时间与您联系。感谢选择使用至美通海外仓！',
        'en_US' => 'Hello, we have received your service ticket and are working hard to resolve the issue. Please wait patiently. We will contact you immediately with any updates. Thank you for choosing Zipto Overseas Warehouse!',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'support',
    ],
    'truck_delivery_change' => [
        'zh_CN' => '您的卡车送货单:delivery_sn费用发生变更，费用名目:charge_names，总费用:charge_total',
        'en_US' => 'Your truck delivery note :delivery_sn has been updated. Charge items :charge_names , Total amount :charge_total',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
    ],

    'client_commodity_change_type' => [
        'zh_CN' => '您提交的:type任务:status，仓库 :warehouse, SKU :sku ,  条码 :barCode , 转移数量 :count .',
        'en_US' => 'The :type task :status you submitted, Warehouse: :warehouse, SKU: :sku, Barcode: :barCode, Transfer quantity: :count.',
        'params' => [
            'order_no' => null,
            'SKU' => 'sku',
            'barcode' => 'barCode',
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],
    'host_commodity_change_type' => [
        'zh_CN' => '客户 :user_id 创建了:type 任务，请及时处理。',
        'en_US' => 'Customer :user_id created :type task, please handle it in time.',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'change_notification',
    ],
    'tk_shop_auth_expiration_reminder' => [
        'zh_CN' => '您的店铺授权已经到期，请及时处理。tiktok店铺id :shop_id, 店铺名称 :shop_name, 授权到期时间 :refresh_token_expire_in',
        'en_US' => 'Your shop authorization has expired, please handle it in time. tiktok shop id :shop_id, shop name :shop_name, authorization expiration time :refresh_token_expire_in',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'tiktok_shop',
    ],
    'tk_shop_before_auth_expiration_reminder' => [
        'zh_CN' => '您的店铺授权即将到期，请及时处理。tiktok店铺id :shop_id, 店铺名称 :shop_name, 授权到期时间 :refresh_token_expire_in',
        'en_US' => 'Your shop authorization is about to expire, please handle it in time. tiktok shop id :shop_id, shop name :shop_name, authorization expiration time :refresh_token_expire_in',
        'params' => [
            'order_no' => null,
            'SKU' => null,
            'barcode' => null,
            'original_barcode' => null,
            'tracking_no' => null,
        ],
        'group' => 'tiktok_shop',
    ]
];
// @codingStandardsIgnoreEnd
