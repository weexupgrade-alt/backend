<?php

/**
 * Created by PhpStorm.
 * User: huhet
 * Date: 2017/6/14
 * Time: 1:38
 */

use App\Exceptions\LogicException;

return [

    /*
     * 创建退件单/编辑退件单
     * 表单相关
     * */

    'create-new-outbound-order' => 'Create New Outbound Order',
    'edit-outbound-order' => 'Edit Outbound Order',
    'outbound-order-information-upload' => 'Outbound Order Information Upload',
    'product-information' => 'Product Information',
    'add-product' => 'Add Product',
    'sender-information' => 'Sender Information',
    'sender' => 'Sender',
    'receiver-information' => 'Receiver Information',
    'receiver' => 'Receiver',
    'shipping-order-information' => 'Shipping Order Information',
    'export-to-excel' => 'Export To Excel',
    'total-weight' => 'Total Weight',
    'total-quantity' => 'Total Quantity',
    'total-declared-value' => 'Total Declared Value',
    'delete' => 'Delete',
    'remove' => 'Remove',
    'add' => 'Add',
    'input-number' => 'Input Number',

    /*
     * 物流渠道信息相关
     * */

    'store-name' => 'Store Name',
    'name' => 'Name',
    'country' => 'Country',
    'state' => 'State',
    'city' => 'City',
    'address' => 'Address',
    'address1' => 'Address1',
    'address2' => 'Address2',
    'address3' => 'Address3',
    'contact-info' => 'Contact Info',
    'postal-code' => 'Postal Code',
    'note' => 'Note',
    'please-input' => 'Please Input ',
    'submit' => 'Submit',

    /*
     * 箱子内相关
     * */

    'english-name' => 'English Name',
    'chinese-name' => 'Chinese Name',
    'declared-value' => 'Declared Value',
    'weight' => 'Weight(g)',
    'amount' => 'Amount',

    /*
     * 退件单列表/退件单详情
     * 查询相关
     * */

    'outbound-order-list' => 'Outbound Order List',
    'out-of-stock-order-list' => 'Out-of-Stock List',
    'outbound-order-detail' => 'Outbound Order Detail',
    'outbound-order-commodities' => 'Outbound Order Commodities',
    'quantity-required' => 'Quantity Required',
    'quantity-in-stock' => 'Quantity In Stock',
    'order-id' => 'Order Id',
    'barcode' => 'Barcode',
    'search' => 'Search',
    'draft' => 'Draft',
    'confirming' => 'Confirming',
    'confirmed' => 'Confirmed',
    'accounting-inventory' => 'Accounting Inventory',
    'waiting-for-sort' => 'Pending to Sort',
    'sorting' => 'Sorting',
    'sorted' => 'Sorted',
    'uncharged' => 'Uncharged',
    'charging' => 'Charge Processing',
    'completed' => 'Completed',
    'deleted' => 'Deleted',
    'reference-number' => 'Reference Number',
    'tracking-number' => 'Tracking Number',
    'shipping-method' => 'Shipping Method',
    'operation' => 'Operation',
    'all-order-status' => 'All Order Status',
    'operation-status' => 'Operation Status',
    'shipping-status' => 'Shipping Status',
    'delivery-time' => 'Delivery Time',
    'created-at' => 'Created At',
    'status' => 'Status',
    'scan-order-at' => 'Scan Order At',
    'is-out-in' => 'Is Out Of Stock',
    'out-of-stock' => 'Out Of Stock',
    'in-stock' => 'In Stock',
    'choose-orders' => 'Please choose orders to confirm',
    'choose-delete-orders' => 'Please choose orders to delete',
    'choose-revert-orders' => 'Please choose orders to revert',
    'in-confirmation-wait' => 'Orders in confirmation, please wait...',
    'in-revert-wait' => 'Reverting, please wait...',
    'in-delete-wait' => 'Orders is deleting, please wait...',
    'accounting_inventory' => 'Accounting Inventory',
    'waiting_for_sort' => 'Waiting for Sort',
    'waiting_for_ship' => 'Waiting for Ship',
    'waiting_for_sub_box' => 'Waiting for Sub Box',
    'waiting_for_confirm_sub_box' => 'Waiting for Confirm Sub Box',
    'waiting_for_tracking' => 'Waiting for Tracking',
    'waiting_for_packing_slip' => 'Waiting for Packing Slip',

    'ref_no' => 'Order Number',
    'warehouse_id' => 'Zipto warehouse',
    'SKU' => 'SKU',
    'count' => 'Quantity',
    'shop_name' => 'Shop Name',
    'postal_code' => 'Postal Code',
    'street1' => 'Address 1',
    'street2' => 'Address 2',
    'street3' => 'Address 3',
    'contact_name' => 'Name',
    'country-im' => 'Country/Region',
    'state-im' => 'Province/State',
    'city-im' => 'City',
    'phone' => 'Contact Phone',
    'package_type' => 'Shipping Option',
    'shipping_channel_key' => 'Packaging Material',
    'is_sigcon' => 'Whether a signature is required',

    //仓库自选包材
    'warehouse-self-selected-packaging-material' => 'Custom packaging',
    //添加塑料袋
    'add-plastic-bag' => 'Plastic bag',
    //添加气泡袋
    'add-bubble-bag' => 'Bubble wrap',
    //添加纸箱
    'add-carton' => 'Box',
    //不添加包材
    'not-add-packaging-material' => 'No packaging',

    'warehouse_id_t' => 'Zipto warehouse',
    'shiptocompany_name_t' => 'Warehouse Name',
    'warehouse_code_t' => 'Warehouse Code',
    'third_part_order_id_t' => 'Order ID',
    'shiptostreet1_t' => 'Address 1',
    'shipto|street2_t' => 'Address 2',
    'shipto|country_t' => 'Country',
    'shipto|state_t' => 'Province / State',
    'shipto|city_t' => 'City',
    'shipto|postal_code_t' => 'Zip code',
    'reference_1_t' => 'References 1#',
    'barCode_t' => 'Barcode',
    'count_t' => 'Quantity',
    'newBarCodes_t' => 'New Barcode',

    //'warehouse-not-found' => '仓库代码为「:warehouse_id」的仓库不存在, 请检查后重新上传',
    'warehouse-not-found' => 'The warehouse with code 「:warehouse_id」 does not exist. Please check and re-upload.',
    //'order-save-failed' => '订单保存失败, 请检查后重新上传',
    'order-save-failed' => 'Order save failed, please check and re-upload',
    //'sku-not-found' => 'SKU为「:sku」的产品不存在, 请检查后重新上传',
    'sku-not-found' => 'The product with SKU 「:sku」 does not exist. Please check and re-upload.',
    'package_type-required' => 'Line: :rowIndex Whether to add packaging material is required',
    //'package_type-in' => 'Line: :rowIndex 是否添加包材填写错误',
    'package_type-in' => 'Line: :rowIndex The packaging material is filled in incorrectly',
    //    'barCode-not-found' => '条码为「:barCode」的产品不存在, 请检查后重新上传',
    'barCode-not-found' => 'The product with barcode 「:barCode」 does not exist. Please check and re-upload.',
];
