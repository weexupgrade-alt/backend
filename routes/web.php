<?php

Route::get('/', function () {
    return redirect('/home');
});

Route::get('/docs.html', function () {
    return view('docs.index');
})->name('api-doc');


Route::get('/chukouyi-docs.html', function () {
    return view('docs.chukouyi');
})->name('chukouyi-api-doc');


Route::get('/set-lang/{lang}', function ($lang) {
    return redirect()->back()->withCookie(\Cookie::forever('language', $lang));
});

Route::any('mabang/mabang-call-back', 'MabangController@mabangAuthorizeCallBack')->name('mabang-authorize-call-back');
Route::get('mabang/get-order-info', 'MabangController@getOrderInfo')->name('home.mabang.get-order-info');

Route::get('track/get-track-status', 'TrackApiController@getTrackStatus');

Route::get('sms/send-sms/{phone}/{country}', 'SmsController@sendSms');
Route::get('sms/checkcode/{phone}/{code}', 'SmsController@checkCode');

Auth::routes();

Route::post('images-to-pdf', 'ImagesController@toPdf')->name('images-to-pdf');
Route::get('images-to-pdf', 'ImagesController@toPdf')->name('images-to-pdf');

// TODO 2020-03-30 关闭客户账号权限与子账号功能
// Route::get('ram/{account_id}/login', 'Home\EmployeeLoginController@loginForm')->name('ram-login');
// Route::post('ram/{account_id}/login', 'Home\EmployeeLoginController@login')->name('ram-login');

Route::get('/home/online-charge/paypal', 'Home\OnlineChargeController@paypalCallback')->name('home.online-charge.paypal-callback');
Route::get('/home/online-charge/join-pay', 'Home\OnlineChargeController@joinpayCallback')->name('home.online-charge.joinpay-callback');

Route::get('/support-tickets-notice', 'SupportTicketController@index');

// 微信相关接口
Route::get('/weixin/index', 'WeChat\IndexController@index');
Route::get('/weixin/get-access-token', 'WeChat\IndexController@getAccessToken');
Route::get('/weixin/menu', 'WeChat\IndexController@menu');
Route::get('/weixin/authorize', 'WeChat\IndexController@wxAuthorize');
Route::get('/weixin/bind', 'WeChat\IndexController@bind')->name('weixin.bind');
Route::get('/weixin/bindform', 'WeChat\IndexController@bindform')->name('weixin.bindform');
Route::post('/weixin/check', 'WeChat\IndexController@check');

Route::get('/weixin/search-index', 'WeChat\SearchController@index')->name('weixin.search.index');
Route::get('/weixin/warehouse-commodities', 'WeChat\SearchController@warehouseCommodities')->name('weixin.warehouse.commodities');
Route::get('/weixin/warehouse-entries', 'WeChat\SearchController@warehouseEntries')->name('weixin.warehouse-entries');
Route::get('/weixin/outbound-orders', 'WeChat\SearchController@outboundOrders')->name('weixin.outbound-orders');

Route::get('/weixin/bulk-commodities', 'WeChat\SearchController@bulkCommodities')->name('weixin.bulk.commodities');
Route::get('/weixin/bulk-warehouse-entries', 'WeChat\SearchController@bulkWarehouseEntries')->name('weixin.bulk-warehouse-entries');
Route::get('/weixin/bulk-outbound-orders', 'WeChat\SearchController@bulkOutboundOrders')->name('weixin.bulk-outbound-orders');
Route::get('/weixin/return-plan', 'WeChat\SearchController@returnPlan')->name('weixin.return-plan');

Route::get('/weixin/send-tpl', 'WeChat\IndexController@sendTpl')->name('weixin.send-tpl');
Route::get('/weixin/accounts', 'WeChat\IndexController@accounts')->name('weixin.accounts');
Route::get('/weixin/account/delete/{id}', 'WeChat\IndexController@deleteAccounts')->name('weixin.account.delete');

// 邮箱验证
Route::get('verify-email/{token}', 'HomeController@verifyEmail')->name('home.verify-email');

Route::post('/home/messages/read-all', 'Home\MessagesController@readall')->name('home.messages.read-all');
Route::resource('/home/messages', 'Home\MessagesController', ['as' => 'home', 'middleware' => ['auth']]);

Route::group(['prefix' => 'home', 'middleware' => ['auth', 'check.user.bill']], function () {
    Route::get('/qiniu-token', function () {
        return \Storage::disk('qiniu')->getDriver()->uploadToken();
    });

    Route::get('/', 'HomeController@index')->name('user.dashboard');
    Route::get('/shipping-charge-calculator', 'Home\ShippingChargeCalculateController@index')->name('user.shipping-charge-calculator.index');
    Route::post('/shipping-charge-calculator', 'Home\ShippingChargeCalculateController@store')->name('user.shipping-charge-calculator.index');

    Route::get('/online-charge', 'Home\OnlineChargeController@index')->name('home.online-charge.index');
    Route::get('/online-charge/search', 'Home\OnlineChargeController@search')->name('home.online-charge.search');
    Route::post('/online-charge', 'Home\OnlineChargeController@create')->name('home.online-charge.create');

    Route::delete('/logout', 'HomeController@logout')->name('home.logout');

    // Excel 模版
    Route::post('commodities/batch-create', 'Home\CommoditiesController@batchStore')->name('home.commodities.batch-store');

    Route::patch('commodities/{id}/enable', 'Home\CommoditiesController@enable')->name('home.commodities.enable');
    Route::patch('commodities/{id}/change-type', 'Home\CommoditiesController@changeType')->name('home.commodities.change-type');
    Route::get('commodities/print', 'Home\CommoditiesController@print')->name('home.commodities.print');
    Route::patch('commodities/confirm-caluse', 'Home\CommoditiesController@confirmClause')->name('home.commodities.confirm-caluse');
    Route::resource('commodities', 'Home\CommoditiesController', ['as' => 'home']);

    // 入库单
    Route::post('warehouse-entries/batch-create', 'Home\WarehouseEntriesController@batchStore')->name('home.warehouse-entries.batch-store');
    Route::get('warehouse-entries/{id}/print', 'Home\WarehouseEntriesController@print')->name('home.warehouse-entries.print');
    Route::resource('warehouse-entries', 'Home\WarehouseEntriesController', ['as' => 'home']);
    Route::get('warehouse-entries/{id}/detail', 'Home\WarehouseEntriesController@entryDetail')->name('home.warehouse-entries.detail');

    Route::resource('direct-warehouse-entries', 'Home\DirectWarehouseEntriesController', ['as' => 'home']);

    // 手动修改订单信息
    Route::get('shipping-orders/{id}/edit', 'Home\ShippingOrdersController@editOrderManually')->name('home.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'Home\ShippingOrdersController@updateOrderManually')->name('home.shipping-orders.update-order-manually');

    // 出库单
    Route::get('outbound-orders/stock-out-index', 'Home\OutboundOrdersController@index')->name('home.outbound-orders.stock-out-index');
    Route::get('outbound-orders/print', 'Home\OutboundOrdersController@print')->name('home.outbound-orders.print');
    Route::patch('outbound-orders/batch-revert', 'Home\OutboundOrdersController@batchRevert')->name('home.outbound-orders.batch-revert');
    Route::post('outbound-orders/batch-create', 'Home\OutboundOrdersController@batchStore')->name('home.outbound-orders.batch-store');
    Route::patch('outbound-orders/batch-confirm', 'Home\OutboundOrdersController@batchConfirm')->name('home.outbound-orders.batch-confirm');
    Route::delete('outbound-orders/batch-delete', 'Home\OutboundOrdersController@batchDelete')->name('home.outbound-orders.batch-delete');
    Route::patch('outbound-orders/{id}/confirm', 'Home\OutboundOrdersController@confirm')->name('home.outbound-orders.confirm');
    Route::patch('outbound-orders/{id}/cancel-confirm', 'Home\OutboundOrdersController@cancelConfirm')->name('home.outbound-orders.cancel-confirm');
    Route::resource('outbound-orders', 'Home\OutboundOrdersController', ['as' => 'home']);
    Route::resource('direct-orders', 'Home\DirectOrdersController', ['as' => 'home']);

    // 退件单
    Route::post('return-orders/batch-create', 'Home\ReturnOrdersController@batchStore')->name('home.return-orders.batch-store');
    Route::patch('return-orders/{id}/confirm', 'Home\ReturnOrdersController@confirm')->name('home.return-orders.confirm');
    Route::resource('return-orders', 'Home\ReturnOrdersController', ['as' => 'home']);

    // 库存
    Route::resource('warehouse-commodities', 'Home\WarehouseCommoditiesController', ['as' => 'home', 'only' => 'index']);

    // 认证信息
    Route::get('certificate', 'Home\CertificateController@index')->name('home.certificate.index');
    Route::patch('certificate', 'Home\CertificateController@update');

    // 渠道列表
    Route::post('shipping-channels', 'Home\ShippingChannelsController@index')->name('home.shipping-channels.index');

    // 流水
    Route::resource('user-statements', 'Home\UserStatementsController', ['as' => 'home']);
    Route::get('user-statements/bills/list', 'Home\UserStatementsController@bill')->name('home.user-statements.bill');

    // 修改密码
    Route::get('change-password', 'Home\AccountController@getChangePassword')->name('home.account.change-password');
    Route::patch('change-password', 'Home\AccountController@changePassword')->name('home.account.change-password');

    Route::get('inventory-logs', 'Home\InventoryLogsController@index')->name('home.inventory-logs.index');

    // 企业用户组管理
    Route::resource('user-employee-roles', 'Home\UserEmployeeRolesController', ['as' => 'home']);
    Route::resource('user-employees', 'Home\UserEmployeesController', ['as' => 'home']);

    // 个人 API TOKEN
    Route::get('personal-tokens', function () {
        return view('home.account.personal_access_token');
    })->name('home.account.personal-tokens');

    Route::resource('support-tickets', 'Home\SupportTicketsController', ['as' => 'home']);
    Route::post('support-tickets/reply', 'Home\SupportTicketsController@reply')->name('home.support-tickets.reply');
    Route::post('support-tickets/close', 'Home\SupportTicketsController@close')->name('home.support-tickets.close');
    Route::post('support-tickets/reopen', 'Home\SupportTicketsController@reopen')->name('home.support-tickets.reopen');
    Route::get('support-tickets/choose-category/{category}', 'Home\SupportTicketsController@chooseCategory')->name('home.support-tickets.choose-category');

    Route::resource('settings', 'Home\SettingsController', ['as' => 'home']);
    Route::post('mabang/mabang-authorize', 'Home\MaBangController@mabangAuthorize')->name('home.mabang.mabang-authorize');
    Route::get('mabang/mabang-account', 'Home\MaBangController@mabangAccount')->name('home.mabang.mabang-account');
    Route::get('mabang/product-info', 'Home\MaBangController@getProductionInfo')->name('home.mabang.get-product-info');
    Route::get('mabang/send-hwc-product', 'Home\MaBangController@sendHwcProduct')->name('home.mabang.send-hwc-product');
    Route::get('mabang/translation-order-info', 'Home\MaBangController@translationOrderInfo')->name('home.mabang.translation-order-info');
    Route::post('api-token', 'Home\AccountController@createApiToken')->name('home.account.create-token');

    Route::get('mws-accounts', 'Home\SettingsController@mwsAccounts')->name('home.settings.mws—accounts');
    Route::get('mws-accounts/create', 'Home\SettingsController@createMwsAccounts')->name('home.settings.mws—accounts.create');
    Route::get('mws-accounts/{id}/edit', 'Home\SettingsController@editMwsAccounts')->name('home.settings.mws—accounts.edit');
    Route::get('mws-accounts/{id}/change-status', 'Home\SettingsController@changeMwsAccountStatus')->name('home.settings.mws—accounts.change-status');


    Route::post('mws-accounts/store', 'Home\SettingsController@storeMwsAccounts')->name('home.settings.mws—accounts.store');
    Route::post('mws-accounts/{id}/update', 'Home\SettingsController@updateMwsAccount')->name('home.settings.mws—accounts.update');

    Route::delete('mws-accounts/{id}/delete', 'Home\SettingsController@deleteMwsAccount')->name('home.settings.mws—accounts.delete');
    Route::post('mws-accounts/select-account', 'Home\SettingsController@selectMwsAccount')->name('home.settings.mws—accounts.select');

    Route::resource('warehouse-address', 'Home\WarehouseAddressController', ['as' => 'home']);
    Route::patch('warehouse-address/set-default/{id}', 'Home\WarehouseAddressController@setDefaultAddress')->name('home.warehouse-address.set-default');
});

Route::get('admin/login', 'Admin\Auth\LoginController@showLoginForm')->name('admin.login');
Route::post('admin/login', 'Admin\Auth\LoginController@login');
Route::get('admin/logout', 'Admin\Auth\LoginController@logout')->name('admin.logout');

Route::group(['prefix' => 'admin', 'middleware' => ['admin']], function () {
    Route::resource('import-tasks', 'Admin\ImportTasksController', ['only' => ['store', 'show']]);
    Route::any('/import-osm-tracking', 'Admin\HomeController@importOsmTracking')->name('admin.import-osm-tracking');
    Route::any('/submit-dhl-manifest', 'Admin\HomeController@submitDhlManifest')->name('admin.submit-dhl-manifest');

    Route::delete('logout', 'Admin\Auth\LoginController@logout')->name('admin.logout');

    Route::get('/', 'Admin\HomeController@index')->name('admin.dashboard');

    Route::get('/revisionable', 'Admin\HomeController@revisionable')->name('admin.dashboard.revisionable');

    // statistics 统计数据
    Route::get('statistics/outbound-orders', 'Admin\StatisticalDataController@outboundOrders')->name('admin.statistical-data.outbound-orders');
    Route::get('statistics/bulk-outbound-orders', 'Admin\StatisticalDataController@bulkoutboundOrders')->name('admin.statistical-data.bulk-outbound-orders');
    Route::get('statistics/return-plan-entries', 'Admin\StatisticalDataController@returnPlanEntries')->name('admin.statistical-data.return-plan-entries');
    Route::get('statistics/user-bills', 'Admin\StatisticalDataController@userBills')->name('admin.statistical-data.user-bills');

    Route::get('statistics/sales-performances', 'Admin\StatisticalDataController@salesPerformances')->name('admin.statistical-data.sales-performances');
    Route::get('statistics/profit-statements', 'Admin\StatisticalDataController@profitStatements')->name('admin.statistical-data.profit-statements');
    Route::post('statistics/profit-cashed-out', 'Admin\StatisticalDataController@profitCashedOut')->name('admin.statistical-data.profit-cashed-out');
    Route::get('statistics/profit-details', 'Admin\StatisticalDataController@profitDetails')->name('admin.statistical-data.profit-details');

    // users
    Route::get('users/{id}/change-state', 'Admin\UsersController@showChangeState')->name('admin.users.show-change-state');
    Route::patch('users/{id}/change-state', 'Admin\UsersController@changeState')->name('admin.users.change-state');
    Route::get('users/{id}/discounts', 'Admin\UsersController@showDiscounts')->name('admin.users.showDiscounts');
    Route::get('users/{id}/review-discounts', 'Admin\UsersController@reviewDiscounts')->name('admin.users.reviewDiscounts');
    Route::patch('users/{id}/review-discounts', 'Admin\UsersController@submitReviewDiscounts')->name('admin.users.reviewDiscounts');
    Route::patch('users/{id}/discounts', 'Admin\UsersController@saveDiscounts')->name('admin.users.saveDiscounts');

    Route::resource('users', 'Admin\UsersController', ['as' => 'admin']);
    Route::get('users/{id}/login', 'Admin\UsersController@loginAsUser')->name('admin.users.login');

    // 商品
    Route::resource('commodities', 'Admin\CommoditiesController', ['as' => 'admin']);

    // 手动修改订单信息
    Route::get('shipping-orders/{id}/edit', 'Admin\ShippingOrdersController@editOrderManually')->name('admin.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'Admin\ShippingOrdersController@updateOrderManually')->name('admin.shipping-orders.update-order-manually');

    // 出库订单
    Route::get('outbound-orders/search', 'Admin\OutboundOrdersController@search')->name('admin.outbound-orders.search');
    Route::get('outbound-orders/change-shipping-channel', 'Admin\OutboundOrdersController@changeShippingChannel')->name('admin.outbound-orders.change-shipping-channel');

    Route::patch('outbound-orders/{id}/change-shipping-channel', 'Admin\OutboundOrdersController@changeOrderShippingChannel')->name('admin.outbound-orders.change-order-shipping-channel');
    Route::resource('outbound-orders', 'Admin\OutboundOrdersController', ['as' => 'admin']);
    Route::resource('direct-orders', 'Admin\DirectOrdersController', ['as' => 'admin']);

    // 退件订单
    Route::get('return-orders/put-away', 'Admin\ReturnOrdersController@putAway')->name('admin.return-orders.put-away');
    Route::get('return-orders/get-claim', 'Admin\ReturnOrdersController@getClaim')->name('admin.return-orders.claim');
    Route::post('return-orders/claim', 'Admin\ReturnOrdersController@claim');

    Route::resource('return-orders', 'Admin\ReturnOrdersController', ['as' => 'admin']);

    // 仓库管理
    Route::patch('order-items/{id}/put-away', 'Admin\OrderItemsController@putAway')->name('admin.order-items.put-away');
    Route::resource('order-items', 'Admin\OrderItemsController', ['as' => 'admin']);

    // 入库单
    Route::get('warehouse-entries/search', 'Admin\WarehouseEntriesController@search')->name('admin.warehouse-entries.search');
    Route::get('warehouse-entries/put-away', 'Admin\WarehouseEntriesController@putAway')->name('admin.warehouse-entries.put-away');
    Route::post('warehouse-entries/put-away', 'Admin\WarehouseEntriesController@doPutAway')->name('admin.warehouse-entries.do-put-away');;
    Route::get('warehouse-entries/{id}/print', 'Admin\WarehouseEntriesController@print')->name('admin.warehouse-entries.print');
    Route::patch('warehouse-entries/{id}/change-to-on-shelves-state', 'Admin\WarehouseEntriesController@changeToOnShelvesState')->name('admin.warehouse-entries.change-to-on-shelves-state');
    Route::resource('warehouse-entries', 'Admin\WarehouseEntriesController', ['as' => 'admin']);

    // 批次
    Route::get('batch-outbound-orders/print-labels', 'Admin\BatchOutboundOrdersController@printLabels')->name('admin.batch-outbound-orders.print-labels');
    Route::patch('batch-outbound-orders/{id}/finish', 'Admin\BatchOutboundOrdersController@finish')->name('admin.batch-outbound-orders.finish');
    Route::patch('batch-outbound-orders/{id}/cancel', 'Admin\BatchOutboundOrdersController@cancel')->name('admin.batch-outbound-orders.cancel');
    Route::resource('batch-outbound-orders', 'Admin\BatchOutboundOrdersController', ['as' => 'admin']);

    // 上架
    Route::patch('warehouse-entry-box-items/{id}', 'Admin\WarehouseEntryBoxItemsController@putAway')->name('admin.warehouse-entry-box-items.put-away');
    Route::resource('warehouse-entry-box-items', 'Admin\WarehouseEntryBoxItemsController', ['as' => 'admin', 'only' => 'show']);

    // 零星上下架
    Route::get('scattered-put-away', 'Admin\ScatteredPutAwayController@index')->name('admin.scattered-put-away.index');
    Route::patch('scattered-put-away/{id}', 'Admin\ScatteredPutAwayController@update')->name('admin.scattered-put-away.update');

    // 库存
    Route::patch('/warehouse-commodities/{id}/transfer', 'Admin\WarehouseCommoditiesController@transfer')->name('admin.warehouse-commodities.transfer');
    Route::resource('warehouse-commodities', 'Admin\WarehouseCommoditiesController', ['as' => 'admin', 'only' => 'index']);
    // 盘点
    Route::resource('inventory-checks', 'Admin\InventoryChecksController', ['as' => 'admin']);

    // 库存日志
    Route::get('inventory-logs', 'Admin\InventoryLogsController@index')->name('admin.inventory-logs.index');

    // 扫描出库
    Route::get('scan-order/uncharged', 'Admin\ScanOrderController@unchargedOrders')->name('admin.scan-order.uncharged');
    Route::patch('scan-order/batch-charge', 'Admin\ScanOrderController@batchCharge')->name('admin.scan-order.batch-charge');
    Route::patch('scan-order/{id}', 'Admin\ScanOrderController@update')->name('admin.scan-order.update');
    Route::patch('scan-order/{id}/charge', 'Admin\ScanOrderController@charge')->name('admin.scan-order.charge');
    Route::patch('scan-order/{id}/revert', 'Admin\ScanOrderController@revert')->name('admin.scan-order.revert');
    Route::patch('scan-order/{id}/apply-packing-material', 'Admin\ScanOrderController@applyPackingMaterial')->name('admin.scan-order.apply-packing-material');
    Route::post('scan-order/confirm-weight/{id}', 'Admin\ScanOrderController@confirmWeight')->name('admin.scan-order.confirm-weight');
    Route::get('scan-order', 'Admin\ScanOrderController@index')->name('admin.scan-order.index');

    // 财务管理
    Route::get('user-statements/{id}/get-user-id-from-order-id', 'Admin\UserStatementsController@getUserIdFromOrderId')->name('admin.user-statements.get-user-id-from-order-id');
    Route::resource('user-statements', 'Admin\UserStatementsController', ['as' => 'admin']);

    Route::get('user-statements/bills/list', 'Admin\UserStatementsController@bill')->name('admin.user-statements.bill');
    Route::get('user-statements/bills/{id}/edit', 'Admin\UserStatementsController@editBill')->name('admin.user-statements.bill-edit');
    Route::post('user-statements/bill/update/{id}', 'Admin\UserStatementsController@updateBill')->name('admin.user-statements.bill-update');


    Route::get('setting/{key}', 'Admin\SettingController@index')->name('admin.setting.index');
    Route::post('setting/{key}', 'Admin\SettingController@store')->name('admin.setting.store');

    Route::resource('warehouse-address', 'Admin\WarehouseAddressController', ['as' => 'admin']);
    Route::patch('warehouse-address/set-default/{id}', 'Admin\WarehouseAddressController@setDefaultAddress')->name('admin.warehouse-address.set-default');

    // 渠道设置
    Route::resource('shipping-channels', 'Admin\ShippingChannelsController', ['as' => 'admin']);

    // 出口易授权
    Route::get('chukouyi-oauth2', 'Admin\ChukouyiOAuth2Controller@index', ['as' => 'admin'])->name('admin.chukouyi.oauth2');
    Route::get('fedex-oauth2/start', 'Admin\ChukouyiOAuth2Controller@fedexStart', ['as' => 'admin'])->name('admin.fedex.oauth2.start');
    Route::get('fedex-oauth2/token', 'Admin\ChukouyiOAuth2Controller@fedexToken', ['as' => 'admin'])->name('admin.fedex.oauth2.token');
    Route::get('usps-oauth2/start', 'Admin\ChukouyiOAuth2Controller@uspsStart', ['as' => 'admin'])->name('admin.usps.oauth2.start');
    Route::get('usps-oauth2/token', 'Admin\ChukouyiOAuth2Controller@uspsToken', ['as' => 'admin'])->name('admin.usps.oauth2.token');

    // 包材管理
    Route::resource('packing-materials', 'Admin\PackingMaterialsController', ['as' => 'admin']);

    // 管理员管理
    Route::get('admin-users/user-manager', 'Admin\AdminUsersController@userManager')->name('admin.admin-users.user-manager');
    Route::get('admin-users/assigned-users/{id}', 'Admin\AdminUsersController@assignedUsers')->name('admin.admin-users.assigned-users');
    Route::get('admin-users/assign-user/{id}', 'Admin\AdminUsersController@assignUser')->name('admin.admin-users.assign-user');

    Route::resource('admin-users', 'Admin\AdminUsersController', ['as' => 'admin']);

    // 用户组管理
    Route::resource('admin-roles', 'Admin\AdminRolesController', ['as' => 'admin']);

    // Manifest
    Route::resource('manifests', 'Admin\ManifestsController', ['as' => 'admin']);
    Route::resource('daily-orders', 'Admin\DailyOrdersController', ['as' => 'admin', 'only' => 'index']);

    // 大宗订单
    Route::post('bulk-outbound-orders/{id}/get-label', 'Admin\BulkOutboundOrdersController@getLabel')->name('admin.bulk-outbound-orders.get-label');
    Route::post('bulk-outbound-orders/{id}/sub-box', 'Admin\BulkOutboundOrdersController@subBox')->name('admin.bulk-outbound-orders.subBox');
    Route::get('bulk-outbound-orders/{id}/edit-tracking', 'Admin\BulkOutboundOrdersController@editTracking')->name('admin.bulk-outbound-orders.edit-tracking');
    Route::patch('bulk-outbound-orders/{id}/change-state', 'Admin\BulkOutboundOrdersController@changeState')->name('admin.bulk-outbound-orders.change-state');
    Route::patch('bulk-outbound-orders/{id}/charge', 'Admin\BulkOutboundOrdersController@charge')->name('admin.bulk-outbound-orders.charge');

    Route::get('bulk-outbound-orders/{id}/get-labels', 'Admin\BulkOutboundOrdersController@getLabels')->name('admin.bulk-outbound-orders.get-labels');
    Route::get('bulk-outbound-orders/{id}/print-pick-list', 'Admin\BulkOutboundOrdersController@printPickList')->name('admin.bulk-outbound-orders.print-pick-list');
    Route::get('bulk-outbound-orders/{id}/print-subbox-list', 'Admin\BulkOutboundOrdersController@printSubBoxList')->name('admin.bulk-outbound-orders.print-subbox-list');

    // 大宗订单 特殊费用
    Route::get('bulk-outbound-orders/{id}/create-addtion-price', 'Admin\BulkOutboundOrdersController@createAddtionPrice')->name('admin.bulk-outbound-orders.create-addtion-price');
    Route::patch('bulk-outbound-orders/{id}/store-addtion-price', 'Admin\BulkOutboundOrdersController@storeAddtionPrice')->name('admin.bulk-outbound-orders.store-addtion-price');
    Route::patch('bulk-outbound-orders/{id}/destroy-addtion-price', 'Admin\BulkOutboundOrdersController@destroyAddtionPrice')->name('admin.bulk-outbound-orders.destroy-addtion-price');

    Route::resource('bulk-outbound-orders', 'Admin\BulkOutboundOrdersController', ['as' => 'admin']);

    Route::get('bulk-outbound-order-deliveries/{id}/batch-edit-tracking', 'Admin\BulkOutboundOrderDeliveriesController@batchEditTracking')->name('admin.bulk-outbound-order-deliveries.batch-edit-tracking');
    Route::patch('bulk-outbound-order-deliveries/{id}/batch-upload-tracking', 'Admin\BulkOutboundOrderDeliveriesController@batchUploadTracking')->name('admin.bulk-outbound-order-deliveries.batch-upload-tracking');

    Route::get('bulk-outbound-order-delivery-boxes/{id}/edit-tracking', 'Admin\BulkOutboundOrderDeliveryBoxesController@editTracking')->name('admin.bulk-outbound-order-delivery-boxes.edit-tracking');
    Route::patch('bulk-outbound-order-delivery-boxes/{id}/upload-tracking', 'Admin\BulkOutboundOrderDeliveryBoxesController@uploadTracking')->name('admin.bulk-outbound-order-delivery-boxes.upload-tracking');

    Route::resource('bulk-delivery-boxes', 'Admin\BulkOutboundOrderDeliveryBoxesController', ['as' => 'admin']);
    Route::delete('bulk-delivery-boxes/{id}/delete-all', 'Admin\BulkOutboundOrderDeliveryBoxesController@deleteAllBox')->name('admin.bulk-outbound-order-delivery-boxes.delete-all');

    Route::resource('bulk-packing-materials', 'Admin\BulkPackingMaterialsController', ['as' => 'admin']);

    // MWS大宗订单
    Route::post('mws-bulk-outbound-orders/{id}/get-label', 'Admin\MwsBulkOutboundOrdersController@getLabel')->name('admin.mws-bulk-outbound-orders.get-label');
    Route::post('mws-bulk-outbound-orders/{id}/sub-box', 'Admin\MwsBulkOutboundOrdersController@subBox')->name('admin.mws-bulk-outbound-orders.subBox');
    Route::get('mws-bulk-outbound-orders/{id}/edit-tracking', 'Admin\MwsBulkOutboundOrdersController@editTracking')->name('admin.mws-bulk-outbound-orders.edit-tracking');
    Route::patch('mws-bulk-outbound-orders/{id}/change-state', 'Admin\MwsBulkOutboundOrdersController@changeState')->name('admin.mws-bulk-outbound-orders.change-state');
    Route::patch('mws-bulk-outbound-orders/{id}/charge', 'Admin\MwsBulkOutboundOrdersController@charge')->name('admin.mws-bulk-outbound-orders.charge');
    Route::get('mws-bulk-outbound-orders/{id}/get-labels', 'Admin\MwsBulkOutboundOrdersController@getLabels')->name('admin.mws-bulk-outbound-orders.get-labels');
    Route::resource('mws-bulk-outbound-orders', 'Admin\MwsBulkOutboundOrdersController', ['as' => 'admin']);
    Route::get('mws-bulk-outbound-order-delivery-boxes/{id}/edit-tracking', 'Admin\BulkOutboundOrderDeliveryBoxesController@editTracking')->name('admin.mws-bulk-outbound-order-delivery-boxes.edit-tracking');
    Route::patch('mws-bulk-outbound-order-delivery-boxes/{id}/upload-tracking', 'Admin\BulkOutboundOrderDeliveryBoxesController@uploadTracking')->name('admin.mws-bulk-outbound-order-delivery-boxes.upload-tracking');

    // 大宗入库单
    Route::get('bulk-warehouse-entries/{id}/print', 'Admin\BulkWarehouseEntriesController@print')->name('admin.bulk-warehouse-entries.print');
    Route::patch('bulk-warehouse-entries/{id}/change-to-on-shelves-state', 'Admin\BulkWarehouseEntriesController@changeToOnShelvesState')->name('admin.bulk-warehouse-entries.change-to-on-shelves-state');
    Route::resource('bulk-warehouse-entries', 'Admin\BulkWarehouseEntriesController', ['as' => 'admin']);
    Route::get('bulk-warehouse-entries/{id}/put-away', 'Admin\BulkWarehouseEntriesController@putAway')->name('admin.bulk-warehouse-entries.put-away');
    Route::post('bulk-warehouse-entries/{id}/put-away', 'Admin\BulkWarehouseEntriesController@doPutAway')->name('admin.bulk-warehouse-entries.do-put-away');
    Route::any('bulk-warehouse-entries/{id}/items-check', 'Admin\BulkWarehouseEntriesController@itemsCheck')->name('admin.bulk-warehouse-entries.items-check');

    // 上架
    Route::patch('bulk-warehouse-entry-box-items/{id}', 'Admin\BulkWarehouseEntryBoxItemsController@putAway')->name('admin.bulk-warehouse-entry-box-items.put-away');
    Route::resource('bulk-warehouse-entry-box-items', 'Admin\BulkWarehouseEntryBoxItemsController', ['as' => 'admin', 'only' => 'show']);

    // 大宗商品
    Route::resource('bulk-commodities', 'Admin\BulkCommoditiesController', ['as' => 'admin']);
    Route::get('bulk-commodities/storage/records', 'Admin\BulkCommoditiesController@storageRecords')->name('admin.bulk-commodities.storage-records');
    Route::get('bulk-commodities/discard/records', 'Admin\BulkCommoditiesController@discardRecords')->name('admin.bulk-commodities.discard-records');

    Route::get('return-plan-entries/box/{id}', 'Admin\ReturnPlanEntriesController@showBox')->name('admin.return-plan-entries.show-box');
    Route::get('return-plan-entries/search', 'Admin\ReturnPlanEntriesController@search')->name('admin.return-plan-entries.search');
    Route::get('return-plan-entries/list', 'Admin\ReturnPlanEntriesController@list')->name('admin.return-plan-entries.list');
    Route::patch('return-plan-entries/warehouse', 'Admin\ReturnPlanEntriesController@warehousePlan')->name('admin.return-plan-entries.warehouse');
    Route::get('return-plan-entries/print-label/{id}/{type}', 'Admin\ReturnPlanEntriesController@printLabel')->name('admin.return-plan-entries.print-label');
    Route::resource('return-plan-entries', 'Admin\ReturnPlanEntriesController', ['as' => 'admin']);

    Route::get('return-plan-entry-storage', 'Admin\ReturnPlanEntryStoragesController@index')->name('admin.return-plan-entry-storage');

    Route::get('warehousestorage', 'Admin\ReturnPlanEntryStoragesController@warehouseStorage')->name('admin.return-plan-entry.tracking');
    Route::get('warehousestorage/retun-plan-delete', 'Admin\ReturnPlanEntryStoragesController@deletePlan')->name('admin.return-plan-entry-tracking.delete');

    Route::resource('support-tickets', 'Admin\SupportTicketsController', ['as' => 'admin']);
    Route::post('support-tickets/reply', 'Admin\SupportTicketsController@reply')->name('admin.support-tickets.reply');
    Route::post('support-tickets/close', 'Admin\SupportTicketsController@close')->name('admin.support-tickets.close');
    Route::post('support-tickets/change-status', 'Admin\SupportTicketsController@changeStatus')->name('admin.support-tickets.change-status');
    Route::get('support-tickets/compensate/{id}', 'Admin\SupportTicketsController@compensate')->name('admin.support-tickets.compensate');
    Route::post('support-tickets/compensate/{id}', 'Admin\SupportTicketsController@compensate')->name('admin.support-tickets.compensate');

    // 修改密码
    Route::get('change-password', 'Admin\AccountController@getChangePassword')->name('admin.account.change-password');
    Route::patch('change-password', 'Admin\AccountController@changePassword')->name('admin.account.change-password');

    Route::resource('messages', 'Admin\MessagesController', ['as' => 'admin']);
    Route::delete('messages/destroy-storage/{type}/{planid}/{id}', 'Admin\MessagesController@destroyStorage')->name('admin.message.destroy-storage');

    Route::resource('return-plan-entry-errors', 'Admin\ReturnPlanEntryErrorsController', ['as' => 'admin']);
});
