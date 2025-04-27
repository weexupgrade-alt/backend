<?php

/**
 * Created by PhpStorm.
 * User: huhet
 * Date: 2017/6/14
 * Time: 1:39
 */

use App\Exceptions\LogicException;

return [

    /*
     * 创建退件单/编辑退件单
     * 表单相关
     * */

    'create-new-outbound-order' => '创建出库单',
    'edit-outbound-order' => '修改出库单',
    'outbound-order-information-upload' => '批量创建',
    'product-information' => '产品信息',
    'add-product' => '增加订单货物',
    'sender-information' => '发件人信息',
    'sender' => '发件人',
    'receiver-information' => '收件人信息',
    'receiver' => '收件人',
    'shipping-order-information' => '订单信息',
    'export-to-excel' => '导出Excel',
    'total-weight' => '总重量',
    'total-quantity' => '总数量',
    'total-declared-value' => '合计申报价值',
    'delete' => '删除',
    'remove' => '移除',
    'add' => '添加',
    'input-number' => '输入数量',

    /*
     * 物流渠道信息相关
     * */

    'store-name' => '店铺名',
    'name' => '姓名',
    'country' => '国家',
    'state' => '省份/州',
    'city' => '城市',
    'address' => '地址',
    'address1' => '地址1',
    'address2' => '地址2',
    'address3' => '地址3',
    'contact-info' => '联系电话',
    'postal-code' => '邮编',
    'note' => '订单备注',
    'please-input' => '请输入',
    'submit' => '提交',

    /*
     * 箱子内相关
     * */

    'english-name' => '申报英文名称',
    'chinese-name' => '申报中文名称',
    'declared-value' => '申报价值',
    'weight' => '重量(g)',
    'amount' => '数量',

    /*
     * 退件单列表/退件单详情
     * 查询相关
     * */

    'outbound-order-list' => '出库订单列表',
    'out-of-stock-order-list' => '缺货订单列表',
    'outbound-order-detail' => '订单详情',
    'outbound-order-commodities' => '需求货物信息',
    'quantity-required' => '需求数量',
    'quantity-in-stock' => '库存数量',
    'order-id' => '订单号',
    'barcode' => '条码',
    'search' => '查询',
    'draft' => '草稿',
    'confirming' => '确认中',
    'confirmed' => '已确认',
    'accounting-inventory' => '核算库存中',
    'waiting-for-sort' => '等待分拣',
    'sorting' => '分拣中',
    'sorted' => '已分拣',
    'uncharged' => '未扣费',
    'charging' => '扣费中',
    'completed' => '已完成',
    'deleted' => '已删除',
    'reference-number' => '参考号',
    'tracking-number' => '跟踪号',
    'shipping-method' => '物流渠道',
    'operation' => '操作',
    'all-order-status' => '所有订单状态',
    'operation-status' => '操作进度',
    'shipping-status' => '投递进度',
    'delivery-time' => '送达时间',
    'created-at' => '创建时间',
    'status' => '状态',
    'scan-order-at' => '扫描出库时间',
    'is-out-in' => '是否缺货',
    'out-of-stock' => '缺货',
    'in-stock' => '有货',
    'choose-orders' => '请选择要确认的订单',
    'choose-delete-orders' => '请选择要作废的订单',
    'choose-revert-orders' => '请选择要撤回的订单',
    'in-confirmation-wait' => '订单确认中，请耐心等待...',
    'in-revert-wait' => '订单撤回中，请耐心等待...',
    'in-delete-wait' => '订单作废中，请耐心等待...',
    'accounting_inventory' => '核算库存中',
    'waiting_for_sort' => '等待分拣',
    'waiting_for_ship' => '等待发货',
    'waiting_for_sub_box' => '等待分箱',
    'waiting_for_confirm_sub_box' => '等待确认分箱',
    'waiting_for_tracking' => '等待tracking',
    'waiting_for_packing_slip' => '等待上传箱唛',

    'ref_no' => '订单号',
    'warehouse_id' => '仓库代码',
    'SKU' => '产品SKU',
    'count' => '数量',
    'shop_name' => '店铺名',
    'postal_code' => '收货邮编',
    'street1' => '收货地址1',
    'street2' => '收货地址2',
    'street3' => '收货地址3',
    'contact_name' => '收货人名称',
    'country-im' => '收货国家代码',
    'state-im' => '收货省州',
    'city-im' => '收货城市',
    'phone' => '联系电话',
    'package_type' => '是否添加包材',
    'shipping_channel_key' => '物流渠道',
    'is_sigcon' => '是否需要签名',
    //仓库自选包材
    'warehouse-self-selected-packaging-material' => '仓库自选包材',
    //添加塑料袋
    'add-plastic-bag' => '添加塑料袋',
    //添加气泡袋
    'add-bubble-bag' => '添加气泡袋',
    //添加纸箱
    'add-carton' => '添加纸箱',
    //不添加包材
    'not-add-packaging-material' => '不添加包材',


    'warehouse_id_t' => '至美通仓库代码',
    'shiptocompany_name_t' => '仓库名称',
    'warehouse_code_t' => '仓库编码',
    'third_part_order_id_t' => '订单号',
    'shiptostreet1_t' => '收件地址1',
    'shipto|street2_t' => '收件地址2',
    'shipto|country_t' => '收件国家',
    'shipto|state_t' => '收件州',
    'shipto|city_t' => '收件城市',
    'shipto|postal_code_t' => '收件邮编',
    'reference_1_t' => '参考号1',
    'barCode_t' => '产品条码',
    'count_t' => '数量',
    'newBarCodes_t' => '产品新条码',

    //"仓库代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传"
    'warehouse-not-found' => '仓库代码为「:warehouse_id」的仓库不存在, 请检查后重新上传',
    //订单保存失败
    'order-save-failed' => '订单保存失败, 请检查后重新上传',
    //throw new LogicException("SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
    'sku-not-found' => 'SKU为「:sku」的产品不存在, 请检查后重新上传',
    //'package_type-required' => 'Whether to add packaging material is required',
    'package_type-required' => '是否添加包材必填',
    //    'package_type-required' => 'Line: :$rowIndex Whether to add packaging material is required',
    'package_type-string' => 'Line: :rowIndex 是否添加包材必填',
    // throw new LogicException("Line: $rowIndex 是否添加包材填写错误");
    'package_type-in' => 'Line: :rowIndex 是否添加包材填写错误',
    //throw new LogicException("条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
    'barCode-not-found' => '条码为「:barCode」的产品不存在, 请检查后重新上传',
];
