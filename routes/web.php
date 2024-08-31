<?php

use App\Http\Controllers\AsyncTask\BackendTaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/home');
})->name('index');

Route::get('/set-lang/{lang}', function ($lang) {
    return redirect()->back()->withCookie(\Cookie::forever('language', $lang));
});

Route::any('mabang/mabang-call-back', 'MabangController@mabangAuthorizeCallBack')->name('mabang-authorize-call-back');
Route::get('mabang/get-order-info', 'MabangController@getOrderInfo')->name('home.mabang.get-order-info');

Route::post('sms/send-sms', 'SmsController@sendSms')->name('sms.send-sms');
//Route::get('sms/checkcode/{mobileCountryCode}/{phone}/{code}', 'SmsController@checkCode');

Auth::routes();
//用手机重置密码
Route::post('/password/reset-by-mobile', 'Auth\ResetPasswordController@resetByMobile')->name('password.reset-by-mobile');
Route::post('images-to-pdf', 'ImagesController@toPdf')->name('images-to-pdf');
Route::get('images-to-pdf', 'ImagesController@toPdf')->name('images-to-pdf');

// TODO 2020-03-30 关闭客户账号权限与子账号功能
Route::post('ram/{account_id}/login', 'Home\EmployeeLoginController@login')->name('ram-login');

Route::get('/home/online-charge/paypal', 'Home\OnlineChargeController@paypalCallback')->name('home.online-charge.paypal-callback');
Route::get('/home/online-charge/join-pay', 'Home\OnlineChargeController@joinpayCallback')->name('home.online-charge.joinpay-callback');
Route::post('/home/online-charge/join-pay-bank', 'Home\OnlineChargeController@joinpayCallbackBank')->name('home.online-charge.joinpay-callback-bank');

Route::get('/support-tickets-notice', 'SupportTicketController@index');

// 异步导出回调方法
Route::post('/async-excel-writer-callback', [BackendTaskController::class, 'asyncExcelWriterCallback']);

Route::namespace('Shopify')
    ->prefix('shopify')
    ->group(function () {
        Route::post('/auth/auto-login', 'AuthController@autoLogin');

        Route::middleware(['auth.guard:web', 'auth', 'home'])
            ->group(function () {
                Route::post('/auth/bind', 'AuthController@bind');
                Route::post('/auth/unbind', 'AuthController@unbind');

                Route::post('/token/index', 'AuthController@tokenList');
                Route::post('/product/index', 'ProductController@index');
                Route::post('/product/sync', 'ProductController@sync');

                Route::post('/order/index', 'OrderController@index');
                Route::post('/order/sync', 'OrderController@sync');
            });
    });

// 微信相关接口
Route::namespace('WeChat')->group(function () {
    //响应微信请求
    Route::any('/weixin/serve', 'IndexController@serve')->name('weixin.serve');

    Route::get('/weixin/index', 'IndexController@index');
    Route::get('/weixin/get-access-token', 'IndexController@getAccessToken');
    Route::get('/weixin/menu', 'IndexController@menu');
    Route::get('/weixin/authorize', 'IndexController@wxAuthorize');
    Route::get('/weixin/bind', 'IndexController@bind')->name('weixin.bind');
    Route::get('/weixin/bindform', 'IndexController@bindform')->name('weixin.bindform');
    Route::post('/weixin/check', 'IndexController@check');

    Route::any('/weixin/auto-login', 'IndexController@autoLogin');
    Route::any('/weixin/redirect', 'IndexController@redirect');

    Route::get('/weixin/search-index', 'SearchController@index')->name('weixin.search.index');
    Route::get('/weixin/warehouse-commodities', 'SearchController@warehouseCommodities')->name('weixin.warehouse.commodities');
    Route::get('/weixin/warehouse-entries', 'SearchController@warehouseEntries')->name('weixin.warehouse-entries');
    Route::get('/weixin/outbound-orders', 'SearchController@outboundOrders')->name('weixin.outbound-orders');

    Route::get('/weixin/bulk-commodities', 'SearchController@bulkCommodities')->name('weixin.bulk.commodities');
    Route::get('/weixin/bulk-warehouse-entries', 'SearchController@bulkWarehouseEntries')->name('weixin.bulk-warehouse-entries');
    Route::get('/weixin/bulk-outbound-orders', 'SearchController@bulkOutboundOrders')->name('weixin.bulk-outbound-orders');
    Route::get('/weixin/return-plan', 'SearchController@returnPlan')->name('weixin.return-plan');

    Route::get('/weixin/send-tpl', 'IndexController@sendTpl')->name('weixin.send-tpl');
    Route::get('/weixin/accounts', 'IndexController@accounts')->name('weixin.accounts');
    Route::get('/weixin/bind-qr-code', 'IndexController@bindQrCode')->name('weixin.bind-qr-code');
    Route::get('/weixin/account/delete/{id}', 'IndexController@deleteAccounts')->name('weixin.account.delete');
});

Route::get('verify-email/{token}', 'HomeController@verifyEmail')->name('home.verify-email');
Route::get('warehouses', 'HomeController@warehouses')->name('warehouses');

Route::post('/login', 'Auth\LoginController@login')->name('login');

Route::group(['prefix' => 'home', 'middleware' => ['auth.guard:web', 'auth', 'home', 'feature_filter']], function () {
    Route::get('me', 'Auth\LoginController@me')->name('home.me');
    Route::get('ram/me', 'Home\EmployeeLoginController@me')->name('home.ram.me');
    Route::delete('ram/logout', 'Home\EmployeeLoginController@logout')->name('home.ram.logout');
    Route::post('ram/refresh', 'Home\EmployeeLoginController@refresh')->name('home.ram.refresh');
    Route::get('bar', 'HomeController@bar')->name('home.bar');

    Route::get('personal-tokens', 'HomeController@personalTokens')->name('home.account.personal-tokens');
    Route::post('/confirm-clause', 'HomeController@confirmClause')->name('home.account.confirmed-clause');

    Route::get('/', 'HomeController@index')->name('user.dashboard');

    Route::namespace('Home')->group(function () {
        Route::get('/shipping-charge-calculator', 'ShippingChargeCalculateController@index')->name('user.shipping-charge-calculator.index');
        Route::post('/shipping-charge-calculator', 'ShippingChargeCalculateController@store')->name('user.shipping-charge-calculator.store');

        Route::get('/online-charge', 'OnlineChargeController@index')->name('home.online-charge.index');
        Route::get('/online-charge/search', 'OnlineChargeController@search')->name('home.online-charge.search');
        Route::post('/online-charge', 'OnlineChargeController@create')->name('home.online-charge.create');

        // Excel 模版
        Route::post('commodities/batch-create', 'CommoditiesController@batchStore')->name('home.commodities.batch-store');

        Route::patch('commodities/{id}/enable', 'CommoditiesController@enable')->name('home.commodities.enable');
        Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('home.commodities.change-type');
        Route::get('commodities/print', 'CommoditiesController@print')->name('home.commodities.print');
        Route::resource('commodities', 'CommoditiesController', ['as' => 'home']);

        // 入库单
        Route::delete('warehouse-entries/spread-batch-delete', 'WarehouseEntriesController@spreadBatchDelete')->name('home.warehouse-entries.spread-batch-delete');
        Route::post('warehouse-entries/batch-create', 'WarehouseEntriesController@batchStore')->name('home.warehouse-entries.batch-store');
        Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('home.warehouse-entries.print');
        Route::patch('warehouse-entries/{id}/change-state', 'WarehouseEntriesController@changeState')->name('home.warehouse-entries.change-state');
        Route::resource('warehouse-entries', 'WarehouseEntriesController', ['as' => 'home']);
        Route::get('warehouse-entries/{id}/detail', 'WarehouseEntriesController@entryDetail')->name('home.warehouse-entries.detail');
        Route::patch('warehouse-entries/{id}/update-before-shipping', 'WarehouseEntriesController@updateBeforeShipping')->name('home.warehouse-entries.update-before-shipping');

        Route::resource('direct-warehouse-entries', 'DirectWarehouseEntriesController', ['as' => 'home']);

        // 手动修改订单信息
        Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('home.shipping-orders.edit-order-manually');
        Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('home.shipping-orders.update-order-manually');

        // 出库单
        Route::get('outbound-orders/stock-out-index', 'OutboundOrdersController@index')->name('home.outbound-orders.stock-out-index');
        Route::get('outbound-orders/print', 'OutboundOrdersController@print')->name('home.outbound-orders.print');
        Route::patch('outbound-orders/batch-revert', 'OutboundOrdersController@batchRevert')->name('home.outbound-orders.batch-revert');
        Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('home.outbound-orders.batch-store');
        Route::patch('outbound-orders/batch-confirm', 'OutboundOrdersController@batchConfirm')->name('home.outbound-orders.batch-confirm');
        Route::delete('outbound-orders/batch-delete', 'OutboundOrdersController@batchDelete')->name('home.outbound-orders.batch-delete');
        Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('home.outbound-orders.spread-batch-confirm');
        Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('home.outbound-orders.spread-batch-delete');
        Route::patch('outbound-orders/{id}/duplicate', 'OutboundOrdersController@duplicate')->name('home.outbound-orders.duplicate');
        Route::patch('outbound-orders/{id}/confirm', 'OutboundOrdersController@confirm')->name('home.outbound-orders.confirm');
        Route::patch('outbound-orders/{id}/cancel-confirm', 'OutboundOrdersController@cancelConfirm')->name('home.outbound-orders.cancel-confirm');
        Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'home']);
        Route::resource('direct-orders', 'DirectOrdersController', ['as' => 'home']);

        // 退件单
        Route::post('return-orders/batch-create', 'ReturnOrdersController@batchStore')->name('home.return-orders.batch-store');
        Route::patch('return-orders/{id}/confirm', 'ReturnOrdersController@confirm')->name('home.return-orders.confirm');
        Route::resource('return-orders', 'ReturnOrdersController', ['as' => 'home']);

        // 库存
        Route::resource('warehouse-commodities', 'WarehouseCommoditiesController', ['as' => 'home', 'only' => 'index']);
        Route::get('warehouse-commodities/{id}/batch', 'WarehouseCommoditiesController@batch')->name('home.warehouse-commodities.batch');

        // 认证信息
        Route::get('certificate', 'CertificateController@index')->name('home.certificate.index');
        Route::patch('certificate', 'CertificateController@update')->name('home.certificate.update');

        // 渠道列表
        Route::get('shipping-channels', 'ShippingChannelsController@all')->name('home.shipping-channels.all');
        Route::post('shipping-channels', 'ShippingChannelsController@index')->name('home.shipping-channels.index');

        // 流水
        Route::resource('user-statements', 'UserStatementsController', ['as' => 'home']);

        // 已出账单
        Route::get('user-statements/bills/list', 'UserStatementsController@bill')->name('home.user-statements.bill');
        Route::post('invoices/{bill_uuid}/export', 'UserStatementsController@invoicesExportByUuid')->name('home.user-statements.bill.export');

        // 修改密码
        Route::patch('change-password', 'AccountController@changePassword')->name('home.account.change-password');
        // 我已完成邮箱验证
        Route::get('account/check-email-verify', 'AccountController@checkEmailVerify')->name('home.account.check-email-verify');
        // 重新发送邮箱验证链接
        Route::post('account/send-email-verify', 'AccountController@sendEmailVerify')->name('home.account.send-email-verify');
        // 发送邮件验证码
        Route::post('account/send-email-code', 'AccountController@sendEmailCode')->name('home.account.send-email-code');
        // 修改邮箱
        Route::patch('account/change-email', 'AccountController@changeEmail')->name('home.account.change-email');
        // 修改手机
        Route::patch('account/change-mobile', 'AccountController@changeMobile')->name('home.account.change-mobile');


        Route::get('inventory-logs', 'InventoryLogsController@index')->name('home.inventory-logs.index');

        // 企业用户组管理
        Route::resource('user-employee-roles', 'UserEmployeeRolesController', ['as' => 'home']);
        Route::resource('user-employees', 'UserEmployeesController', ['as' => 'home']);

        Route::resource('support-tickets', 'SupportTicketsController', ['as' => 'home']);
        Route::post('support-tickets/reply', 'SupportTicketsController@reply')->name('home.support-tickets.reply');
        Route::post('support-tickets/close', 'SupportTicketsController@close')->name('home.support-tickets.close');
        Route::post('support-tickets/reopen', 'SupportTicketsController@reopen')->name('home.support-tickets.reopen');
        Route::get('support-tickets/choose-category/{category}', 'SupportTicketsController@chooseCategory')->name('home.support-tickets.choose-category');

        Route::resource('settings', 'SettingsController', ['as' => 'home']);
        Route::post('mabang/mabang-authorize', 'MaBangController@mabangAuthorize')->name('home.mabang.mabang-authorize');
        Route::get('mabang/mabang-account', 'MaBangController@mabangAccount')->name('home.mabang.mabang-account');
        Route::get('mabang/product-info', 'MaBangController@getProductionInfo')->name('home.mabang.get-product-info');
        Route::get('mabang/send-hwc-product', 'MaBangController@sendHwcProduct')->name('home.mabang.send-hwc-product');
        Route::get('mabang/translation-order-info', 'MaBangController@translationOrderInfo')->name('home.mabang.translation-order-info');

        Route::post('api-token', 'AccountController@createApiToken')->name('home.account.create-token');

        Route::post('messages/mark-all-as-read', 'MessagesController@markAllAsRead')->name('home.messages.mark-all-as-read');
        Route::post('messages/read-all-batch', 'MessagesController@readAllBatch')->name('home.messages.read-all-batch');
        Route::post('messages/mark-as-read-by-ids', 'MessagesController@readall')->name('home.messages.read-all-new');
        Route::post('messages/read-all', 'MessagesController@readall')->name('home.messages.read-all');
        Route::resource('messages', 'MessagesController', ['as' => 'home']);

        Route::get('backend-task/active-num', 'BackendTaskController@activeNum')->name('home.backend-task.active-num');
        Route::get('backend-task/{id}/details', 'BackendTaskController@details')->name('home.backend-task.details');
        Route::resource('backend-task', 'BackendTaskController', ['as' => 'home', 'except' => ['show']]);
        Route::get('backend-task/select-excel-read', [\App\Http\Controllers\Home\BackendTaskController::class,'selectExcelIsRead'])->name('home.backend-task.select-excel-read');


        Route::resource('warehouse-address', 'WarehouseAddressController', ['as' => 'home']);
        Route::patch('warehouse-address/set-default/{id}', 'WarehouseAddressController@setDefaultAddress')->name('home.warehouse-address.set-default');
        Route::get('task/list', 'WarehouseStorageTaskController@index')->name('home.storage-task.list');

        // 一件代发弃置
        Route::get('commodity-discard', 'CommodityDiscardController@index')->name('home.commodity-discard.index');
        Route::post('commodity-discard', 'CommodityDiscardController@create')->name('home.commodity-discard.create');
        Route::put('commodity-discard/confirm/{id}', 'CommodityDiscardController@confirm')->name('home.commodity-discard.confirm');
        Route::patch('commodity-discard/{id}', 'CommodityDiscardController@update')->name('home.commodity-discard.update');
        Route::delete('commodity-discard/{id}', 'CommodityDiscardController@cancel')->name('home.commodity-discard.cancel');
        Route::put('commodity-discard-batch-confirm', 'CommodityDiscardController@batchConfirm')->name('home.commodity-discard.batch-confirm');
        Route::delete('commodity-discard-batch-cancel', 'CommodityDiscardController@batchCancel')->name('home.commodity-discard.batch-cancel');

        // 产品合并预处理
        // Route::get('commodity-merge-preprocess/pending-commodities', 'CommodityMergePreprocessController@pendingCommodities')->name('home.commodities-merge-preprocess.pending-commodities');
        // Route::get('commodity-plans', 'CommodityMergePreprocessController@commodityPlans')->name('home.commodities-merge-preprocess.commodity-plans');
        // Route::post('commodity-plans', 'CommodityMergePreprocessController@storeCommodityPlan')->name('home.commodities-merge-preprocess.commodity-plans.store');
        // Route::patch('commodity-plans/confirm/{id}', 'CommodityMergePreprocessController@confirmCommodityPlan')->name('home.commodities-merge-preprocess.commodity-plans.confirm');
        // 批量确认
        // Route::patch('commodity-plans/batch-confirm', "CommodityMergePreprocessController@batchConfirmCommodityPlan")->name('home.commodities-merge-preprocess.commodity-plans.batch-confirm');
        // Route::patch('commodity-plans/cancel/{id}', 'CommodityMergePreprocessController@cancelCommodityPlan')->name('home.commodities-merge-preprocess.commodity-plans.cancel');
    });
});

Route::post('admin/login', 'Admin\Auth\LoginController@login')->name('admin.login');

Route::group(['namespace' => 'Admin', 'prefix' => 'admin', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    // 提醒分拣通用接口
    Route::get('reminder-sorting', 'ReminderSortingController@index')->name('admin.reminder-sorting.index');
    Route::resource('import-tasks', 'ImportTasksController', ['only' => ['store', 'show']]);
    Route::post('/import-osm-tracking', 'HomeController@importOsmTracking')->name('admin.import-osm-tracking');
    Route::post('/submit-dhl-manifest', 'HomeController@submitDhlManifest')->name('admin.submit-dhl-manifest');

    // 82793 出库入库数据处理
    Route::post('/import-bulk-warehouse-entries-for-82793', 'Special\U82793\ImportController@importBulkWarehouseEntries')->name('admin.import-82793-bulk-warehouse-entries');
    Route::post('/import-bulk-outbound-orders-for-82793', 'Special\U82793\ImportController@importBulkOutboundOrders')->name('admin.import-82793-bulk-outbound-orders');

    Route::delete('logout', 'Auth\LoginController@logout')->name('admin.logout');
    Route::get('users/{id}/login', 'Auth\LoginController@loginAsUser')->name('admin.users.login');
    Route::get('me', 'Auth\LoginController@me')->name('admin.me');

    // Route::get('/qiniu-token', 'HomeController@qiniuToken')->name('admin.qiniu-token');
    Route::get('/', 'HomeController@index')->name('admin.dashboard');

    Route::get('/revisionable', 'HomeController@revisionable')->name('admin.dashboard.revisionable');

    // statistics 统计数据
    Route::get('statistics/outbound-orders', 'StatisticalDataController@outboundOrders')->name('admin.statistical-data.outbound-orders');
    Route::get('statistics/bulk-outbound-orders', 'StatisticalDataController@bulkoutboundOrders')->name('admin.statistical-data.bulk-outbound-orders');
    Route::get('statistics/return-plan-entries', 'StatisticalDataController@returnPlanEntries')->name('admin.statistical-data.return-plan-entries');
    Route::get('statistics/user-bills', 'StatisticalDataController@userBills')->name('admin.statistical-data.user-bills');

    Route::get('statistics/sales-performances', 'StatisticalDataController@salesPerformances')->name('admin.statistical-data.sales-performances');
    Route::get('statistics/profit-statements', 'StatisticalDataController@profitStatements')->name('admin.statistical-data.profit-statements');
    Route::post('statistics/profit-cashed-out', 'StatisticalDataController@profitCashedOut')->name('admin.statistical-data.profit-cashed-out');
    Route::get('statistics/profit-details', 'StatisticalDataController@profitDetails')->name('admin.statistical-data.profit-details');

    // users
    Route::get('users/{id}/change-state', 'UsersController@showChangeState')->name('admin.users.show-change-state');
    Route::patch('users/{id}/change-state', 'UsersController@changeState')->name('admin.users.change-state');
    Route::get('users/{id}/discounts', 'UsersController@showDiscounts')->name('admin.users.showDiscounts');
    Route::get('users/{id}/review-discounts', 'UsersController@reviewDiscounts')->name('admin.users.reviewDiscounts');
    Route::patch('users/{id}/review-discounts', 'UsersController@submitReviewDiscounts')->name('admin.users.reviewDiscounts');
    Route::patch('users/{id}/discounts', 'UsersController@saveDiscounts')->name('admin.users.saveDiscounts');

    /**
     * 仓库绑定渠道后端操作接口
     */
    Route::get('warehouse-bind-channels', 'WarehouseBindChannelController@index')->name('admin.warehouse-bind-channels.index');
    Route::post('warehouse-bind-channels/save', 'WarehouseBindChannelController@save')->name('admin.warehouse-bind-channels.save');

    /**
     * 转发前端请求调用用户面板数据
     * --Start
     */
    // 用户面板-获取or处理用户的折扣数据
    Route::get('user-panel/discounts/u/{id}', 'UserPanelController@takeDiscountsTransfer')->name('admin.user-panel.take-discounts-transfer');
    Route::post('user-panel/discounts/u/{id}/save', 'UserPanelController@saveDiscountsTransfer')->name('admin.user-panel.save-discounts-transfer');
    Route::post('user-panel/discounts/confirm', 'UserPanelController@confirmDiscountsTransfer')->name('admin.user-panel.confirm-discounts-transfer');
    Route::delete('user-panel/discounts/reset', 'UserPanelController@resetDiscountsTransfer')->name('admin.user-panel.reset-discounts-transfer');

    // 用户面板-获取渠道配置相关
    Route::get('user-panel/vendors/u/{id}', 'UserPanelController@takeVendorsTransfer')->name('admin.user-panel.take-vendors-transfer');
    Route::post('user-panel/vendors/u/{id}/save', 'UserPanelController@saveVendorsTransfer')->name('admin.user-panel.save-vendors-transfer');

    // 用户面板-产品配置相关
    Route::get('user-panel/products/u/{id}', 'UserPanelController@takeProductsTransfer')->name('admin.user-panel.take-products-transfer');
    Route::post('user-panel/products/u/{id}/save', 'UserPanelController@saveProductsTransfer')->name('admin.user-panel.save-products-transfer');

    // 用户面板-考核参数相关
    Route::get('user-panel/discount_tests/u/{id}', 'UserPanelController@takeDiscountTestsTransfer')->name('admin.user-panel.take-discount-tests-transfer');
    Route::post('user-panel/discount_tests/confirm', 'UserPanelController@confirmDiscountTestsTransfer')->name('admin.user-panel.confirm-discount-tests-transfer');
    Route::post('user-panel/discount_tests/u/{id}/save', 'UserPanelController@saveDiscountTestsTransfer')->name('admin.user-panel.save-discount-tests-transfer');

    // 用户面板-账期相关
    Route::get('user-panel/users/{id}', 'UserPanelController@getUsersTransfer')->name('admin.user-panel.get-users-transfer');
    Route::post('user-panel/users/{id}/save', 'UserPanelController@saveUsersTransfer')->name('admin.user-panel.save-users-transfer');

    // 用户面板-账单相关
    Route::post('user-panel/invoices/{bill_uuid}/export', 'UserPanelController@exportInvoicesTransfer')->name('admin.user-panel.export-invoices-transfer');
    Route::get('user-panel/invoices/to_bills', 'UserPanelController@takeInvoicesToBillsTransfer')->name('admin.user-panel.take-invoices-to-bills-transfer');

    // 用户面板-流水相关
    Route::get('user-panel/statements', 'UserPanelController@takeStatementsTransfer')->name('admin.user-panel.take-statements-transfer');
    Route::post('user-panel/statements/export', 'UserPanelController@exportStatementsTransfer')->name('admin.user-panel.export-statements-transfer');

    // 用户面板-动态显示模板
    Route::get('user-panel/vendors/{vendorType}/{name}', 'UserPanelController@takeVendorsTemplateTransfer')->name('admin.user-panel.take-vendors-template-transfer');

    // 用户面板-卡车收费项相关
    Route::get('user-panel/truck_charges/u/{id}', 'UserPanelController@takeTruckChargesTransfer')->name('admin.user-panel.take-truck-charges-transfer');
    Route::post('user-panel/truck_charges/u/{id}/save', 'UserPanelController@saveTruckChargesTransfer')->name('admin.user-panel.save-truck-charges-transfer');
    /**
     * 转发前端请求调用用户面板数据
     * --End
     */

    Route::resource('users', 'UsersController', ['as' => 'admin']);

    // 商品
    Route::resource('commodities', 'CommoditiesController', ['as' => 'admin']);

    // 手动修改订单信息
    Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('admin.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('admin.shipping-orders.update-order-manually');

    // 出库订单
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('admin.outbound-orders.spread-batch-delete');
    Route::get('outbound-orders/search', 'OutboundOrdersController@search')->name('admin.outbound-orders.search');
    Route::get('outbound-orders/change-shipping-channel', 'OutboundOrdersController@changeShippingChannel')->name('admin.outbound-orders.change-shipping-channel');

    Route::patch('outbound-orders/{id}/change-shipping-channel', 'OutboundOrdersController@changeOrderShippingChannel')->name('admin.outbound-orders.change-order-shipping-channel');
    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'admin']);
    Route::resource('direct-orders', 'DirectOrdersController', ['as' => 'admin']);
    Route::patch('outbound-orders/{id}/finish-sort', 'OutboundOrdersController@finishSort')->name('admin.outbound-orders.finishSort');

    // 小包出库单 包裹照、尺寸照片、尺寸数据存档
    Route::post('outbound-orders/{id}/parcel-img-archive', 'OutboundOrdersController@parcelImgArchive')->name('admin.outbound-orders.parcel-img-archive');

    // 退件订单
    Route::get('return-orders/put-away', 'ReturnOrdersController@putAway')->name('admin.return-orders.put-away');
    Route::get('return-orders/get-claim', 'ReturnOrdersController@getClaim')->name('admin.return-orders.claim');
    Route::post('return-orders/claim', 'ReturnOrdersController@claim');

    Route::resource('return-orders', 'ReturnOrdersController', ['as' => 'admin']);

    // 仓库管理
    //Route::patch('order-items/{id}/put-away', 'OrderItemsController@putAway')->name('admin.order-items.put-away');
    Route::patch('order-items/{id}/put-away-shelves', 'OrderItemsController@putAwayShelves')->name('admin.order-items.put-away-shelves');
    Route::resource('order-items', 'OrderItemsController', ['as' => 'admin']);

    /**
     * 储位3.0新增接口
     */
    // 获取推荐储位
    Route::get('warehouse-entries/recommend', 'WarehouseEntriesController@shelvesStorageInfo')->name('admin.warehouse-entries.recommend');
    // 大宗推荐储位
    Route::get('bulk-warehouse-entries/recommend', 'BulkWarehouseEntriesController@shelvesStorageInfo')->name('admin.bulk-warehouse-entries.recommend');
//    Route::get('warehouse-entries/put-away-storage', 'WarehouseEntriesController@doPutAwayStorage')->name('admin.warehouse-entries.put-away-storage');
    // 零星上架
    Route::post('scattered-shelves', 'ScatteredPutAwayController@shelves')->name('admin.scattered-put-away.shelves');
    // 获取储位信息
    Route::get('warehouse-storage/container', 'WarehouseStorageController@container')->name('admin.warehouse-storage.container');
    // 提交清点商品数据
    Route::post('warehouse-storage/stock-take', 'WarehouseStorageController@stockTake')->name('admin.warehouse-storage.stock-take');
    // 获取对应订单商品清点数据
    Route::get('warehouse-storage/get-stock-take', 'WarehouseStorageController@getStockTake')->name('admin.warehouse-storage.get-stock-take');
    // 修改清点单打印
    Route::patch('warehouse-storage/stock-take-print', 'WarehouseStorageController@stockTakePrint')->name('admin.warehouse-storage.stock-take-print');
    // 大宗零星上架
    Route::post('bulk-scattered-shelves', 'BulkScatteredPutAwayController@shelves')->name('admin.bulk-scattered-put-away.shelves');
    // 大宗退仓上架
    Route::post('return-plan-entries/put-away-shelves', 'ReturnPlanEntriesController@putAwayShelves')->name('admin.return-plan-entries.put-away-shelves');
    // 大宗退仓批量上架
    Route::post('return-plan-entries/put-away-batch-shelves', 'ReturnPlanEntriesController@putAwayBatchShelves')->name('admin.return-plan-entries.put-away-batch-shelves');
    //大宗异常货物换标上架
    Route::post('return-plan-entry-errors/change-barcode-put-away', 'ReturnPlanEntryErrorsController@changeBarcodePutAway')->name('admin.return-plan-entry-errors.charge-barcode-put-away');
    //大宗异常货物认领
    Route::post('return-plan-entry-errors/claim-barcode-put-away', 'ReturnPlanEntryErrorsController@claimBarcodePutAway')->name('admin.return-plan-entry-errors.claim-barcode-put-away');
    // 删除清点单
    Route::delete('warehouse-storage/delete/{id}', 'WarehouseStorageController@deleteStockTake')->name('admin.warehouse-storage.delete');
    /**
     * 储位3.0新增接口 结束
     */

    // 入库单
    Route::delete('warehouse-entries/spread-batch-delete', 'WarehouseEntriesController@spreadBatchDelete')->name('admin.warehouse-entries.spread-batch-delete');
    Route::get('warehouse-entries/search', 'WarehouseEntriesController@search')->name('admin.warehouse-entries.search');
    Route::post('warehouse-entries/put-away', 'WarehouseEntriesController@doPutAway')->name('admin.warehouse-entries.do-put-away');
    Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('admin.warehouse-entries.print');
    Route::get('warehouse-entries/{id}/detail', 'WarehouseEntriesController@entryDetail')->name('admin.warehouse-entries.detail');
    Route::patch('warehouse-entries/{id}/change-state', 'WarehouseEntriesController@changeState')->name('admin.warehouse-entries.change-state');
    Route::resource('warehouse-entries', 'WarehouseEntriesController', ['as' => 'admin']);


    // 批次
    Route::get('batch-outbound-orders/bulk_wait_sort', 'BatchOutboundOrdersController@bulkWaitSort', ['as' => 'admin'])->name('admin.batch-outbound-orders.wait-sort'); //大宗待分拣
    Route::post('batch-outbound-orders/bulk_store', 'BatchOutboundOrdersController@bulkStore', ['as' => 'admin'])->name('admin.batch-outbound-orders.bulk-store'); //大宗创建分拣
    Route::get('batch-outbound-orders/bulk-print-state', 'BatchOutboundOrdersController@bulkPrintState')->name('admin.batch-outbound-orders.bulk-print-state');// 大宗打印状态查询
    Route::get('batch-outbound-orders/print-labels', 'BatchOutboundOrdersController@printLabels')->name('admin.batch-outbound-orders.print-labels');
    Route::get('batch-outbound-orders/bulk-print-labels', 'BatchOutboundOrdersController@bulkPrintLabels')->name('admin.batch-outbound-orders.bulk-print-labels');
    Route::patch('batch-outbound-orders/{id}/finish', 'BatchOutboundOrdersController@finish')->name('admin.batch-outbound-orders.finish');
    Route::patch('batch-outbound-orders/{id}/cancel', 'BatchOutboundOrdersController@cancel')->name('admin.batch-outbound-orders.cancel');
    Route::get('batch-outbound-orders/{id}/print-pick-list', 'BatchOutboundOrdersController@printPickList')->name('admin.batch-outbound-orders.print-pick-list');
    Route::resource('batch-outbound-orders', 'BatchOutboundOrdersController', ['as' => 'admin']);

    // 使用机器人对小包批次进行拣货
    Route::post('batch-outbound-orders/{id}/sort-with-robot', 'BatchOutboundOrdersController@sortWithRobot')->name('admin.batch-outbound-orders.sort-with-robot');
    Route::patch('batch-outbound-orders/{id}/hold-robot-sort', 'BatchOutboundOrdersController@holdRobotSort')->name('admin.batch-outbound-orders.hold-robot-sort');
    Route::patch('batch-outbound-orders/{id}/held-robot-sort-release', 'BatchOutboundOrdersController@heldRobotSortRelease')->name('admin.batch-outbound-orders.held-robot-sort-release');
    Route::patch('batch-outbound-orders/{id}/cancel-robot-sort', 'BatchOutboundOrdersController@cancelRobotSort')->name('admin.batch-outbound-orders.cancel-robot-sort');
    Route::patch('batch-outbound-orders/{id}/update-robot-sort', 'BatchOutboundOrdersController@updateRobotSort')->name('admin.batch-outbound-orders.update-robot-sort');
    Route::get('batch-outbound-orders/{id}/get-robot-sort-status', 'BatchOutboundOrdersController@getRobotSortStatus')->name('admin.batch-outbound-orders.get-robot-sort-status');
    Route::post('batch-outbound-orders/batch-sort-with-robot', 'BatchOutboundOrdersController@batchSortWithRobot')->name('admin.batch-outbound-orders.batch-sort-with-robot');
    Route::patch('batch-outbound-orders/{id}/resend-robot-sort', 'BatchOutboundOrdersController@resendRobotSort')->name('admin.batch-outbound-orders.resend-robot-sort');
    Route::patch('batch-outbound-orders/{id}/remove-order-from-robot-sort', 'BatchOutboundOrdersController@removeOrderFromRobotSort')->name('admin.batch-outbound-orders.remove-order-from-robot-sort');

    // 下架任务相关
    Route::get('task/list', 'WarehouseStorageTaskController@index')->name('admin.storage-task.list');
    Route::post('task/create-order-transfer', 'WarehouseStorageTaskController@createOutboundTransfer')->name('admin.storage-task.create-outbound-transfer');
    Route::post('task/finish', 'WarehouseStorageTaskController@finish')->name('admin.storage-task.finish');
    Route::post('task/finish-bulk-commodity/{id}', 'WarehouseStorageTaskController@finishBulkCommodity')->name('admin.storage-task.finish-bulk-commodity');
    Route::post('task/finish-commodity/{id}', 'WarehouseStorageTaskController@finishCommodity')->name('admin.storage-task.finish-commodity');
    Route::get('task/show/{id}', 'WarehouseStorageTaskController@show')->name('admin.storage-task.show');
    Route::post('task/cancel/{id}', 'WarehouseStorageTaskController@cancel')->name('admin.storage-task.cancel');
    Route::post('task/start/{id}', 'WarehouseStorageTaskController@start')->name('admin.storage-task.start');
//    Route::post('task/reject/{id}', 'WarehouseStorageTaskController@reject')->name('admin.storage-task.reject');
    Route::get('task/can-transfer-list', 'WarehouseStorageTaskController@canTransferList')->name('admin.storage-task.can-transfer-list');
    Route::post('task/create-transfer', 'WarehouseStorageTaskController@createTransfer')->name('admin.storage-task.create-transfer');
    Route::post('task/create-scattered-deduce', 'WarehouseStorageTaskController@createScatterdDeduce')->name('admin.storage-task.create-scatterd-deduce');
    Route::get('task/commodity-transfer-search', 'WarehouseStorageTaskController@transferSearch')->name('admin.storage-task.commodity-transfer-search');
    Route::post('task/commodity-transfer-create', 'WarehouseStorageTaskController@createCommodityTransfer')->name('admin.storage-task.commodity-transfer-create');
    Route::post('task/commodity-transfer-finish', 'WarehouseStorageTaskController@finishTransfer')->name('admin.storage-task.commodity-transfer-finish');
//    Route::post('task/change-order-area', 'WarehouseStorageTaskController@updateOutboundArea')->name('admin.storage-task.change-order-area');

    // 大宗库内转移
    Route::get('bulk-task/commodity-transfer-search', 'WarehouseStorageTaskController@transferSearch')->name('admin.bulk-storage-task.commodity-transfer-search');
    Route::post('bulk-task/commodity-transfer-create', 'WarehouseStorageTaskController@createCommodityTransfer')->name('admin.bulk-storage-task.commodity-transfer-create');
    Route::post('bulk-task/commodity-transfer-finish', 'WarehouseStorageTaskController@finishTransfer')->name('admin.bulk-storage-task.commodity-transfer-finish');
    // 大宗补货
    Route::get('bulk-task/can-transfer-list', 'WarehouseStorageTaskController@canTransferList')->name('admin.bulk-storage-task.can-transfer-list');
    Route::post('bulk-task/create-transfer', 'WarehouseStorageTaskController@createTransfer')->name('admin.bulk-storage-task.create-transfer');
    Route::post('bulk-task/create-order-transfer', 'WarehouseStorageTaskController@createOutboundTransfer')->name('admin.bulk-storage-task.create-outbound-transfer');

    // 上架
    // Route::patch('warehouse-entry-box-items/{id}', 'WarehouseEntryBoxItemsController@putAway')->name('admin.warehouse-entry-box-items.put-away');
    Route::resource('warehouse-entry-box-items', 'WarehouseEntryBoxItemsController', ['as' => 'admin', 'only' => 'show']);

    // 零星上下架
    Route::get('scattered-put-away', 'ScatteredPutAwayController@index')->name('admin.scattered-put-away.index');
//    零星上下架接口禁用
//    Route::patch('scattered-put-away/{id}', 'ScatteredPutAwayController@update')->name('admin.scattered-put-away.update');

    // 大宗零星上下架
    Route::get('bulk-scattered-query', 'BulkScatteredPutAwayController@query')->name('admin.bulk-scattered.query');
    Route::post('bulk-scattered-change', 'BulkScatteredPutAwayController@change')->name('admin.bulk-scattered.change');

    // 库存
    Route::resource('warehouse-commodities', 'WarehouseCommoditiesController', ['as' => 'admin', 'only' => 'index']);
    Route::get('warehouse-commodities/containers', 'WarehouseCommoditiesController@containers')->name('admin.warehouse-commodities.containers');
    Route::post('warehouse-commodities/update-container/{id}', 'WarehouseCommoditiesController@updateContainer')->name('admin.warehouse-commodities.update-container');
    Route::get('warehouse-commodities/{id}/batch', 'WarehouseCommoditiesController@batch')->name('admin.warehouse-commodities.batch');

    // 库存日志
    Route::get('inventory-logs', 'InventoryLogsController@index')->name('admin.inventory-logs.index');

    // 扫描出库
    Route::get('scan-order/uncharged', 'ScanOrderController@unchargedOrders')->name('admin.scan-order.uncharged');
    Route::patch('scan-order/batch-charge', 'ScanOrderController@batchCharge')->name('admin.scan-order.batch-charge');
    Route::patch('scan-order/{id}', 'ScanOrderController@update')->name('admin.scan-order.update');
    Route::patch('scan-order/{id}/charge', 'ScanOrderController@charge')->name('admin.scan-order.charge');
    Route::patch('scan-order/{id}/revert', 'ScanOrderController@revert')->name('admin.scan-order.revert');
    Route::patch('scan-order/{id}/apply-packing-material', 'ScanOrderController@applyPackingMaterial')->name('admin.scan-order.apply-packing-material');
    Route::get('scan-order', 'ScanOrderController@index')->name('admin.scan-order.index');

    // 财务管理
    Route::get('user-statements/{id}/get-user-id-from-order-id', 'UserStatementsController@getUserIdFromOrderId')->name('admin.user-statements.get-user-id-from-order-id');
    Route::resource('user-statements', 'UserStatementsController', ['as' => 'admin']);

    Route::get('user-statements/bills/list', 'UserStatementsController@bill')->name('admin.user-statements.bill');
    Route::get('user-statements/bills/{id}/edit', 'UserStatementsController@editBill')->name('admin.user-statements.bill-edit');
    Route::post('user-statements/bill/update/{id}', 'UserStatementsController@updateBill')->name('admin.user-statements.bill-update');

    Route::get('setting/{key}', 'SettingController@index')->name('admin.setting.index');
    Route::post('setting/{key}', 'SettingController@store')->name('admin.setting.store');

    Route::resource('warehouse-address', 'WarehouseAddressController', ['as' => 'admin']);
    Route::patch('warehouse-address/set-default/{id}', 'WarehouseAddressController@setDefaultAddress')->name('admin.warehouse-address.set-default');

    // 渠道设置
    Route::get('shipping-channels/batch-query-warehouse-channels', 'ShippingChannelsController@batchQueryWarehouseChannels')->name('admin.shipping-channels.batch-query-warehouse-channels');
    Route::resource('shipping-channels', 'ShippingChannelsController', ['as' => 'admin']);
    Route::get('shipping-channels', 'ShippingChannelsController@all')->name('admin.shipping-channels.all');

    // 出口易授权
    Route::get('chukouyi-oauth2', 'ChukouyiOAuth2Controller@index')->name('admin.chukouyi.oauth2');
    Route::get('fedex-oauth2/start', 'ChukouyiOAuth2Controller@fedexStart')->name('admin.fedex.oauth2.start');
    Route::get('fedex-oauth2/token', 'ChukouyiOAuth2Controller@fedexToken')->name('admin.fedex.oauth2.token');

    // 包材管理
    Route::resource('packing-materials', 'PackingMaterialsController', ['as' => 'admin']);

    // 管理员管理
    Route::get('admin-users/user-manager', 'AdminUsersController@userManager')->name('admin.admin-users.user-manager');
    Route::get('admin-users/assigned-users/{id}', 'AdminUsersController@assignedUsers')->name('admin.admin-users.assigned-users');
    Route::match(['get', 'put'], 'admin-users/assign-user/{id}', 'AdminUsersController@assignUser')->name('admin.admin-users.assign-user');

    Route::resource('admin-users', 'AdminUsersController', ['as' => 'admin']);
    Route::patch('admin-users/{id}/sync-permissions', 'AdminUsersController@syncPermissions')->name('admin.admin-users.sync-permissions');

    // 用户组管理
    Route::resource('admin-roles', 'AdminRolesController', ['as' => 'admin']);

    // Manifest
    Route::resource('manifests', 'ManifestsController', ['as' => 'admin']);
    Route::resource('daily-orders', 'DailyOrdersController', ['as' => 'admin', 'only' => 'index']);

    // 大宗订单
    Route::post('bulk-outbound-orders/{id}/get-label', 'BulkOutboundOrdersController@getLabel')->name('admin.bulk-outbound-orders.get-label');
    Route::post('bulk-outbound-orders/{id}/sub-box', 'BulkOutboundOrdersController@subBox')->name('admin.bulk-outbound-orders.subBox');
    Route::get('bulk-outbound-orders/{id}/edit-tracking', 'BulkOutboundOrdersController@editTracking')->name('admin.bulk-outbound-orders.edit-tracking');
    Route::patch('bulk-outbound-orders/{id}/change-state', 'BulkOutboundOrdersController@changeState')->name('admin.bulk-outbound-orders.change-state');
    Route::patch('bulk-outbound-orders/{id}/charge', 'BulkOutboundOrdersController@charge')->name('admin.bulk-outbound-orders.charge');
    Route::delete('bulk-outbound-orders/spread-batch-delete', 'BulkOutboundOrdersController@spreadBatchDelete')->name('admin.bulk-outbound-orders.spread-batch-delete');

    Route::get('bulk-outbound-orders/{id}/get-labels', 'BulkOutboundOrdersController@getLabels')->name('admin.bulk-outbound-orders.get-labels');
    Route::get('bulk-outbound-orders/{id}/print-pick-list', 'BulkOutboundOrdersController@printPickList')->name('admin.bulk-outbound-orders.print-pick-list');
    Route::get('bulk-outbound-orders/{id}/print-subbox-list', 'BulkOutboundOrdersController@printSubBoxList')->name('admin.bulk-outbound-orders.print-subbox-list');
    // 分页拿取大宗订单箱子数据
    Route::get('bulk-outbound-orders/{id}/get-box-page-data', 'BulkOutboundOrdersController@getBoxPageData')->name('admin.bulk-outbound-orders.get-box-page-data');

    // 大宗订单 扫描出库
    Route::get('bulk-scan-order/search', 'BulkScanOrderController@search')->name('admin.bulk-scan-order.search');
    Route::patch('bulk-scan-order/batch-charge', 'BulkScanOrderController@batchCharge')->name('admin.bulk-scan-order.batch-charge');
    Route::patch('bulk-scan-order/{id}', 'BulkScanOrderController@update')->name('admin.bulk-scan-order.update');
    Route::patch('bulk-scan-order/{id}/charge', 'BulkScanOrderController@charge')->name('admin.bulk-scan-order.charge');
    Route::patch('bulk-scan-order/{id}/revert', 'BulkScanOrderController@revert')->name('admin.bulk-scan-order.revert');

    // 大宗订单 特殊费用
    Route::get('bulk-outbound-orders/{id}/create-addtion-price', 'BulkOutboundOrdersController@createAddtionPrice')->name('admin.bulk-outbound-orders.create-addtion-price');
    Route::patch('bulk-outbound-orders/{id}/store-addtion-price', 'BulkOutboundOrdersController@storeAddtionPrice')->name('admin.bulk-outbound-orders.store-addtion-price');
    Route::patch('bulk-outbound-orders/{id}/destroy-addtion-price', 'BulkOutboundOrdersController@destroyAddtionPrice')->name('admin.bulk-outbound-orders.destroy-addtion-price');

    Route::get('bulk-outbound-orders/check-inventories', 'BulkOutboundOrdersController@checkInventories')->name('admin.bulk-outbound-orders.check-inventories');
    Route::get('bulk-outbound-orders/print-labels', 'BulkOutboundOrdersController@printLabels')->name('admin.bulk-outbound-orders.print-labels');
    Route::get('bulk-outbound-orders/last-printed-at', 'BulkOutboundOrdersController@getLastPrintedAt')->name('admin.bulk-outbound-orders.last-printed-at');
    Route::resource('bulk-outbound-orders', 'BulkOutboundOrdersController', ['as' => 'admin']);

    // 大宗订单 包裹照、尺寸照片、尺寸数据存档
    Route::post('bulk-outbound-orders/{id}/parcel-img-archive', 'BulkOutboundOrdersController@parcelImgArchive')->name('admin.bulk-outbound-orders.parcel-img-archive');


    Route::get('bulk-outbound-order-deliveries/{id}/address-edit', 'BulkOutboundOrderDeliveriesController@addressEdit')->name('admin.bulk-outbound-order-deliveries.address-edit');
    Route::post('bulk-outbound-order-deliveries/{id}/address-save', 'BulkOutboundOrderDeliveriesController@addressSave')->name('admin.bulk-outbound-order-deliveries.address-save');
    Route::get('bulk-outbound-order-deliveries/{id}/batch-edit-tracking', 'BulkOutboundOrderDeliveriesController@batchEditTracking')->name('admin.bulk-outbound-order-deliveries.batch-edit-tracking');
    Route::patch('bulk-outbound-order-deliveries/{id}/batch-upload-tracking', 'BulkOutboundOrderDeliveriesController@batchUploadTracking')->name('admin.bulk-outbound-order-deliveries.batch-upload-tracking');

    Route::get('bulk-outbound-order-delivery-boxes/{id}/edit-tracking', 'BulkOutboundOrderDeliveryBoxesController@editTracking')->name('admin.bulk-outbound-order-delivery-boxes.edit-tracking');
    Route::patch('bulk-outbound-order-delivery-boxes/{id}/upload-tracking', 'BulkOutboundOrderDeliveryBoxesController@uploadTracking')->name('admin.bulk-outbound-order-delivery-boxes.upload-tracking');
    Route::post('bulk-outbound-order-delivery-boxes/{id}/get-label', 'BulkOutboundOrderDeliveryBoxesController@getLabel')->name('admin.bulk-outbound-order-delivery-boxes.get-label');

    Route::resource('bulk-delivery-boxes', 'BulkOutboundOrderDeliveryBoxesController', ['as' => 'admin']);
    Route::delete('bulk-delivery-boxes/{id}/delete-all', 'BulkOutboundOrderDeliveryBoxesController@deleteAllBox')->name('admin.bulk-outbound-order-delivery-boxes.delete-all');

    Route::resource('bulk-packing-materials', 'BulkPackingMaterialsController', ['as' => 'admin']);

    // 大宗入库单
    Route::delete('bulk-warehouse-entries/spread-batch-delete', 'BulkWarehouseEntriesController@spreadBatchDelete')->name('admin.bulk-warehouse-entries.spread-batch-delete');
    Route::get('bulk-warehouse-entries/search', 'BulkWarehouseEntriesController@search')->name('admin.bulk-warehouse-entries.search');
    Route::get('bulk-warehouse-entries/{id}/print', 'BulkWarehouseEntriesController@print')->name('admin.bulk-warehouse-entries.print');
    Route::get('bulk-warehouse-entries/{id}/count-tail', 'BulkWarehouseEntriesController@countDetail')->name('admin.bulk-warehouse-entries.count-tail');
    Route::patch('bulk-warehouse-entries/{id}/change-state', 'BulkWarehouseEntriesController@changeState')->name('admin.bulk-warehouse-entries.change-state');
    Route::resource('bulk-warehouse-entries', 'BulkWarehouseEntriesController', ['as' => 'admin']);
    Route::post('bulk-warehouse-entries/put-away', 'BulkWarehouseEntriesController@doPutAway')->name('admin.bulk-warehouse-entries.do-put-away');
    Route::any('bulk-warehouse-entries/{id}/items-check', 'BulkWarehouseEntriesController@itemsCheck')->name('admin.bulk-warehouse-entries.items-check');
    Route::any('bulk-warehouse-entries/{id}/items-check', 'BulkWarehouseEntriesController@itemsCheck')->name('admin.bulk-warehouse-entries.items-check');

    // 上架
    // Route::patch('bulk-warehouse-entry-box-items/{id}', 'BulkWarehouseEntryBoxItemsController@putAway')->name('admin.bulk-warehouse-entry-box-items.put-away');
    Route::resource('bulk-warehouse-entry-box-items', 'BulkWarehouseEntryBoxItemsController', ['as' => 'admin', 'only' => 'show']);

    // 大宗库存
    Route::get('bulk-commodities-stock', 'BulkWarehouseEntriesController@warehouseCommodities')->name('admin.bulk-warehouse-commodities');
    Route::get('bulk-commodities/{id}/batch', 'BulkWarehouseEntriesController@batch')->name('admin.bulk-warehouse-commodities.batch');

    // 大宗商品
    Route::resource('bulk-commodities', 'BulkCommoditiesController', ['as' => 'admin']);
    Route::get('bulk-commodities/storage/records', 'BulkCommoditiesController@storageRecords')->name('admin.bulk-commodities.storage-records');
    Route::get('bulk-commodities/discard/records', 'BulkCommoditiesController@discardRecords')->name('admin.bulk-commodities.discard-records');

    Route::get('bulk-commodity-discard', 'BulkCommodityDiscardController@index')->name('admin.bulk-commodity-discard.index');
    Route::put('bulk-commodity-discard/finish/{id}', 'BulkCommodityDiscardController@finish')->name('admin.bulk-commodity-discard.finish');
    Route::delete('bulk-commodity-discard/{id}', 'BulkCommodityDiscardController@cancel')->name('admin.bulk-commodity-discard.cancel');
    Route::delete('bulk-commodity-discard-batch-cancel', 'BulkCommodityDiscardController@batchCancel')->name('admin.bulk-commodity-discard.batch-cancel');
    Route::put('bulk-commodity-discard-batch-finish', 'BulkCommodityDiscardController@batchFinish')->name('admin.bulk-commodity-discard.batch-finish');

    // 一件代发弃置
    Route::get('commodity-discard', 'CommodityDiscardController@index')->name('admin.commodity-discard.index');
    Route::put('commodity-discard/finish/{id}', 'CommodityDiscardController@finish')->name('admin.commodity-discard.finish');
    Route::delete('commodity-discard/{id}', 'CommodityDiscardController@cancel')->name('admin.commodity-discard.cancel');
    Route::delete('commodity-discard-batch-cancel', 'CommodityDiscardController@batchCancel')->name('admin.commodity-discard.batch-cancel');
    Route::put('commodity-discard-batch-finish', 'CommodityDiscardController@batchFinish')->name('admin.commodity-discard.batch-finish');
    Route::get('commodities/discard/records', 'CommoditiesController@discardRecords')->name('admin.commodities.discard-records');

    Route::get('return-plan-entries/box/{id}', 'ReturnPlanEntriesController@showBox')->name('admin.return-plan-entries.show-box');
    Route::get('return-plan-entries/search', 'ReturnPlanEntriesController@search')->name('admin.return-plan-entries.search');
    Route::get('return-plan-entries/list', 'ReturnPlanEntriesController@list')->name('admin.return-plan-entries.list');
    Route::patch('return-plan-entries/warehouse', 'ReturnPlanEntriesController@warehousePlan')->name('admin.return-plan-entries.warehouse');
    Route::get('return-plan-entries/print-label/{id}/{type}', 'ReturnPlanEntriesController@printLabel')->name('admin.return-plan-entries.print-label');
    Route::resource('return-plan-entries', 'ReturnPlanEntriesController', ['as' => 'admin']);

    Route::get('return-plan-entry-storage', 'ReturnPlanEntryStoragesController@index')->name('admin.return-plan-entry-storage');

    Route::get('warehousestorage', 'ReturnPlanEntryStoragesController@warehouseStorage')->name('admin.return-plan-entry.tracking');
    Route::get('warehousestorage/retun-plan-delete', 'ReturnPlanEntryStoragesController@deletePlan')->name('admin.return-plan-entry-tracking.delete');

    Route::resource('support-tickets', 'SupportTicketsController', ['as' => 'admin']);
    Route::post('support-tickets/reply', 'SupportTicketsController@reply')->name('admin.support-tickets.reply');
    Route::post('support-tickets/close', 'SupportTicketsController@close')->name('admin.support-tickets.close');
    Route::post('support-tickets/change-status', 'SupportTicketsController@changeStatus')->name('admin.support-tickets.change-status');
    Route::get('support-tickets/compensate/{id}', 'SupportTicketsController@compensate')->name('admin.support-tickets.compensate');
    Route::post('support-tickets/compensate/{id}', 'SupportTicketsController@compensate')->name('admin.support-tickets.compensate');

    // 修改密码
    Route::patch('change-password', 'AccountController@changePassword')->name('admin.account.change-password');

    Route::post('messages/read-all-batch', 'MessagesController@readAllBatch')->name('admin.messages.read-all-batch');
    Route::resource('messages', 'MessagesController', ['as' => 'admin']);
    Route::delete('messages/destroy-storage/{type}/{planid}/{id}', 'MessagesController@destroyStorage')->name('admin.message.destroy-storage');

    Route::get('backend-task/active-num', 'BackendTaskController@activeNum')->name('admin.backend-task.active-num');
    Route::get('backend-task/{id}/details', 'BackendTaskController@details')->name('admin.backend-task.details');

    Route::get('backend-task/select-excel-read', [\App\Http\Controllers\Admin\BackendTaskController::class,'selectExcelIsRead'])->name('admin.backend-task.select-excel-read');
    Route::post('backend-task/put-excel-read', [\App\Http\Controllers\Admin\BackendTaskController::class,'putExcelIsRead']);

    Route::resource('backend-task', 'BackendTaskController', ['as' => 'admin', 'except' => ['show']]);

    Route::resource('return-plan-entry-errors', 'ReturnPlanEntryErrorsController', ['as' => 'admin']);

    Route::resource('reservations', 'ReservationController', ['as' => 'admin']);

    Route::get('get-filters', 'FiltersController@index')->name('admin.get-filters.index');


    // 产品合并预处理
    // Route::get('commodity-merge-preprocess/pending-commodities', 'CommodityMergePreprocessController@pendingCommodities')->name('admin.commodities-merge-preprocess.pending-commodities');
    // Route::get('commodity-plans', 'CommodityMergePreprocessController@commodityPlans')->name('admin.commodities-merge-preprocess.commodity-plans');
    // Route::post('commodity-plans', 'CommodityMergePreprocessController@storeCommodityPlan')->name('admin.commodities-merge-preprocess.commodity-plans.store');
    // Route::patch('commodity-plans/confirm/{id}', 'CommodityMergePreprocessController@confirmCommodityPlan')->name('admin.commodities-merge-preprocess.commodity-plans.confirm');
    // 批量确认
    // Route::patch('commodity-plans/batch-confirm', "CommodityMergePreprocessController@batchConfirmCommodityPlan")->name('admin.commodities-merge-preprocess.commodity-plans.batch-confirm');
    // Route::patch('commodity-plans/cancel/{id}', 'CommodityMergePreprocessController@cancelCommodityPlan')->name('admin.commodities-merge-preprocess.commodity-plans.cancel');
});
