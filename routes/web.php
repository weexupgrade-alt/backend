<?php

use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\AsyncTask\BackendTaskController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/home');
})->name('index');

Route::get('/set-lang/{lang}', function ($lang) {
    return redirect()->back()->withCookie(\Cookie::forever('language', $lang));
});

Route::post('sms/send-sms', 'SmsController@sendSms')
    ->middleware('common.api.validate.source')
    ->name('sms.send-sms');
//Route::get('sms/checkcode/{mobileCountryCode}/{phone}/{code}', 'SmsController@checkCode');

Auth::routes();
Route::match(['get'], 'register', function () {
    abort(404);
});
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
Route::post('/async-excel-writer-callback', [BackendTaskController::class, 'asyncExcelWriterCallback'])->middleware('async.api');
Route::post('/async-excel-reader-task', [BackendTaskController::class, 'asyncExcelReaderTask'])->middleware('async.api');
Route::post('/async-check-data', [BackendTaskController::class, 'asyncCheckData'])->middleware('async.api');
// 异步导出-记录本次导出需要导出的所有主键 Id
Route::post('/async-excel-writer-task-data', [BackendTaskController::class, 'asyncExcelWriterTaskData'])->name('admin.async-excel-writer-task-data')->middleware('async.api');
// 异步导出-通过接口的形式获取一批导出数据
Route::get('/async-excel-writer-task-get-data', [BackendTaskController::class, 'asyncExcelWriterTaskGetData'])->name('admin.async-excel-writer-task-get-data')->middleware('async.api');

// 用户面板查询
Route::post('/shipping-channel-query', 'UserPanel\ShippingChannelsController@query')
    ->middleware('userpanel.api')
    ->name('shipping-channels.query');

Route::get('verify-email/{token}', 'HomeController@verifyEmail')->name('home.verify-email');
Route::get('warehouses', 'HomeController@warehouses')->name('warehouses');
Route::get('/amazon-warehouses', [HomeController::class, 'amazonWarehouses'])->name('amazon-warehouses');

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
    // 保存已读系统信息
    Route::post('save-system-notification-record', 'HomeController@saveSystemNotificationRecord')->name('home.save.system.notification.record');

    Route::namespace('Home')->group(function () {
        Route::get('/shipping-charge-calculator', 'ShippingChargeCalculateController@index')->name('user.shipping-charge-calculator.index');
        Route::post('/shipping-charge-calculator', 'ShippingChargeCalculateController@store')->name('user.shipping-charge-calculator.store');

        Route::get('/online-charge', 'OnlineChargeController@index')->name('home.online-charge.index');
        Route::get('/online-charge/search', 'OnlineChargeController@search')->name('home.online-charge.search');
        Route::post('/online-charge', 'OnlineChargeController@create')->name('home.online-charge.create');

        // Excel 模版
        Route::post('commodities/batch-create', 'CommoditiesController@batchStore')->name('home.commodities.batch-store');

        Route::patch('commodities/{id}/enable', 'CommoditiesController@enable')->name('home.commodities.enable');
        Route::get('commodities/print', 'CommoditiesController@print')->name('home.commodities.print');
        Route::resource('commodities', 'CommoditiesController', ['as' => 'home']);

        // 入库单
        Route::delete('warehouse-entries/spread-batch-delete', 'WarehouseEntriesController@spreadBatchDelete')->name('home.warehouse-entries.spread-batch-delete');
        Route::post('warehouse-entries/batch-create', 'WarehouseEntriesController@batchStore')->name('home.warehouse-entries.batch-store');
        Route::post('warehouse-entries/batch-create-box', 'WarehouseEntriesController@batchStoreBox')->name('home.warehouse-entries.batch-store-boxes');
        Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('home.warehouse-entries.print');
        Route::patch('warehouse-entries/{id}/change-state', 'WarehouseEntriesController@changeState')->name('home.warehouse-entries.change-state');
        Route::resource('warehouse-entries', 'WarehouseEntriesController', ['as' => 'home']);
        Route::get('warehouse-entries/{id}/detail', 'WarehouseEntriesController@entryDetail')->name('home.warehouse-entries.detail');
        Route::patch('warehouse-entries/{id}/update-before-shipping', 'WarehouseEntriesController@updateBeforeShipping')->name('home.warehouse-entries.update-before-shipping');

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

        Route::get('support-tickets/categories', 'SupportTicketsController@categories')->name('home.support-tickets.choose-category');
        Route::resource('support-tickets', 'SupportTicketsController', ['as' => 'home']);
        Route::post('support-tickets/reply', 'SupportTicketsController@reply')->name('home.support-tickets.reply');
        Route::post('support-tickets/close', 'SupportTicketsController@close')->name('home.support-tickets.close');
        Route::post('support-tickets/reopen', 'SupportTicketsController@reopen')->name('home.support-tickets.reopen');

        Route::resource('settings', 'SettingsController', ['as' => 'home']);

        Route::post('api-token', 'AccountController@createApiToken')->name('home.account.create-token');

        //        Route::post('messages/mark-all-as-read', 'MessagesController@markAllAsRead')->name('home.messages.mark-all-as-read');
        //        Route::post('messages/read-all', 'MessagesController@readall')->name('home.messages.read-all');
        Route::post('messages/read-all-batch', 'MessagesController@readAllBatch')->name('home.messages.read-all-batch');
        Route::post('messages/mark-as-read-by-ids', 'MessagesController@readall')->name('home.messages.read-all-new');
        Route::resource('messages', 'MessagesController', ['as' => 'home']);

        Route::get('backend-task/active-num', 'BackendTaskController@activeNum')->name('home.backend-task.active-num');
        Route::get('backend-task/{id}/details', 'BackendTaskController@details')->name('home.backend-task.details');
        Route::resource('backend-task', 'BackendTaskController', ['as' => 'home', 'except' => ['show']]);
        Route::get('backend-task/select-excel-read', [\App\Http\Controllers\Home\BackendTaskController::class, 'selectExcelIsRead'])->name('home.backend-task.select-excel-read');

        Route::resource('warehouse-address', 'WarehouseAddressController', ['as' => 'home']);
        Route::patch('warehouse-address/set-default/{id}', 'WarehouseAddressController@setDefaultAddress')->name('home.warehouse-address.set-default');
        Route::get('task/list', 'WarehouseStorageTaskController@index')->name('home.storage-task.list');

        // 一件代发弃置
        Route::get('commodity-discard', 'CommodityDiscardController@index')->name('home.commodity-discard.index');
        Route::post('commodity-discard', 'CommodityDiscardController@store')->name('home.commodity-discard.store');
        Route::put('commodity-discard/confirm/{id}', 'CommodityDiscardController@confirm')->name('home.commodity-discard.confirm');
        Route::patch('commodity-discard/{id}', 'CommodityDiscardController@update')->name('home.commodity-discard.update');
        Route::delete('commodity-discard/{id}', 'CommodityDiscardController@cancel')->name('home.commodity-discard.cancel');
        Route::put('commodity-discard-batch-confirm', 'CommodityDiscardController@batchConfirm')->name('home.commodity-discard.batch-confirm');
        Route::delete('commodity-discard-batch-cancel', 'CommodityDiscardController@batchCancel')->name('home.commodity-discard.batch-cancel');

        // 充值记录
        Route::get('charge-orders', 'ChargeOrdersController@index')->name('home.charge-orders.index');
        Route::get('charge-orders/{id}', 'ChargeOrdersController@show')->name('home.charge-orders.show');
        // 申请开票
        Route::post('charge-orders/{id}/apply-invoice', 'ChargeOrdersController@applyInvoice')->name('home.charge-orders.apply-invoice');
        // 线下充值
        Route::get('offline-charge/bank-accounts', 'OfflineChargeController@getBankAccounts')->name('home.offline-charge.bank-accounts');
        Route::post('offline-charge', 'OfflineChargeController@store')->name('home.offline-charge.store');
        Route::get('offline-charge/{id}/resubmit', 'OfflineChargeController@resubmit')->name('home.offline-charge.resubmit');
        // 修改
        Route::patch('offline-charge/{id}', 'OfflineChargeController@update')->name('home.offline-charge.update');
        // 确认和撤回草稿
        Route::patch('offline-charge/{id}/confirm', 'OfflineChargeController@confirm')->name('home.offline-charge.confirm');
        Route::patch('offline-charge/{id}/revert', 'OfflineChargeController@revert')->name('home.offline-charge.revert');
        // 删除
        Route::delete('offline-charge/{id}', 'OfflineChargeController@destroy')->name('home.offline-charge.destroy');
        // 发票管理
    });
});

Route::post('admin/login', 'Admin\Auth\LoginController@login')->name('admin.login');

Route::group(['namespace' => 'Admin', 'prefix' => 'admin', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    // 提醒分拣通用接口
    Route::get('reminder-sorting', 'ReminderSortingController@index')->name('admin.reminder-sorting.index');
    Route::resource('import-tasks', 'ImportTasksController', ['only' => ['store', 'show']]);
    Route::post('/import-osm-tracking', 'HomeController@importOsmTracking')->name('admin.import-osm-tracking');
    Route::post('/submit-dhl-manifest', 'HomeController@submitDhlManifest')->name('admin.submit-dhl-manifest');

    Route::delete('logout', 'Auth\LoginController@logout')->name('admin.logout');
    Route::get('users/{id}/login', 'Auth\LoginController@loginAsUser')->name('admin.users.login');
    Route::get('me', 'Auth\LoginController@me')->name('admin.me');

    Route::get('/', 'HomeController@index')->name('admin.dashboard');

    Route::get('/revisionable', 'HomeController@revisionable')->name('admin.dashboard.revisionable');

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
    Route::post('user-panel/vendors/confirm', 'UserPanelController@confirmVendorsTransfer')->name('admin.user-panel.confirm-vendors-transfer');
    Route::delete('user-panel/vendors/reset', 'UserPanelController@resetVendorsTransfer')->name('admin.user-panel.reset-vendors-transfer');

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

    // 用户面板-计费套餐相关
    Route::get('user-panel/charge_packages', 'UserPanelController@getChargePackagesTransfer')->name('admin.user-panel.get-charge-packages-transfer');
    Route::post('user-panel/charge_packages', 'UserPanelController@saveChargePackagesTransfer')->name('admin.user-panel.save-charge-packages-transfer');
    Route::get('user-panel/charge_items', 'UserPanelController@getChargeItemsTransfer')->name('admin.user-panel.get-charge-items-transfer');
    Route::post('user-panel/charge_items', 'UserPanelController@saveChargeItemsTransfer')->name('admin.user-panel.save-charge-items-transfer');
    Route::put('user-panel/charge_items', 'UserPanelController@updateChargeItemsTransfer')->name('admin.user-panel.update-charge-items-transfer');
    Route::delete('user-panel/charge_items', 'UserPanelController@deleteChargeItemsTransfer')->name('admin.user-panel.delete-charge-items-transfer');

    /**
     * 转发前端请求调用用户面板数据
     * --End
     */

    Route::resource('users', 'UsersController', ['as' => 'admin']);

    // v3-可选择的 ERP 系统名称列表
    Route::get('erpList', 'UsersController@erpList')->name('admin.v3.erp-list');

    // 商品
    Route::resource('commodities', 'CommoditiesController', ['as' => 'admin']);

    // 退件订单
    Route::get('return-orders/put-away', 'ReturnOrdersController@putAway')->name('admin.return-orders.put-away');
    Route::get('return-orders/get-claim', 'ReturnOrdersController@getClaim')->name('admin.return-orders.claim');

    Route::resource('return-orders', 'ReturnOrdersController', ['as' => 'admin']);

    // 仓库管理
    Route::patch('order-items/{id}/put-away-shelves', 'OrderItemsController@putAwayShelves')->name('admin.order-items.put-away-shelves');
    Route::resource('order-items', 'OrderItemsController', ['as' => 'admin']);

    /**
     * 储位3.0新增接口
     */
    // 获取推荐储位
    Route::get(
        'warehouse-entries/recommend',
        'WarehouseEntriesController@shelvesStorageInfo'
    )->name('admin.warehouse-entries.recommend');
    // 获取超大体积产品的推荐储位
    Route::get(
        'warehouse-entries/recommend-large-volume',
        'WarehouseEntriesController@shelvesStorageLargeVolumeInfo'
    )->name('admin.warehouse-entries.shelves-storage-large-volume');
    // 通过文件自动完成清点
    Route::post(
        'warehouse-entries/upload-file-complete-stock-take',
        'WarehouseEntriesController@uploadFileCompleteStockTake'
    )->name('admin.warehouse-entries.upload-file-complete-stock-take');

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
    // 头程箱子预处理接口
    Route::patch(
        'warehouse-entries/preprocess-inbound-box',
        'WarehouseEntriesController@preprocessInboundBox'
    )->name('admin.warehouse-entries.preprocess-inbound-box');
    // 绑定头程箱子tracking
    Route::patch(
        'warehouse-entries/bind-box-tracking',
        'WarehouseEntriesController@bindBoxTracking'
    )->name('admin.warehouse-entries.bind-box-tracking');
    // 查看近期签收箱子列表
    Route::get(
        'warehouse-entries/received-boxes',
        'WarehouseEntriesController@receivedBoxes'
    )->name('admin.warehouse-entries.received-boxes');
    // 获取产品批次信息
    Route::get(
        'warehouse-storage/get-commodity-batch',
        'WarehouseStorageController@getCommodityBatch'
    )->name('admin.warehouse-storage.get-commodity-batch');
    // 指定批次创建零星下架任务
    Route::post(
        'task/create-appoint-batch-scattered-deduce',
        'WarehouseStorageTaskController@createAppointBatchScatterdDeduce'
    )->name('admin.task.create-appoint-batch-scattered-deduce');
    // 储位允许类型储位列表
    Route::get(
        'warehouse-storage/storage-allow-type-list',
        'WarehouseStorageController@storageAllowTypeList'
    )->name('admin.warehouse-storage.storage-allow-type-list');
    // 设置储位允许类型
    Route::post(
        'warehouse-storage/set-storage-allow-type',
        'WarehouseStorageController@setStorageAllowType'
    )->name('admin.warehouse-storage.set-storage-allow-type');
    // 关于pda上架相关
    Route::get(
        'warehouse-storage/get-stock-barcode-recommend',
        'WarehouseStorageController@getStockBarcodeRecommend'
    )->name('admin.warehouse-storage.get-stock-barcode-recommend');
    Route::post(
        'warehouse-entries/pda-put-away',
        'WarehouseEntriesController@pdaPutAway'
    )->name('admin.warehouse-entries.pda-put-away');

    // 入库单
    Route::delete('warehouse-entries/spread-batch-delete', 'WarehouseEntriesController@spreadBatchDelete')->name('admin.warehouse-entries.spread-batch-delete');
    Route::get('warehouse-entries/search', 'WarehouseEntriesController@search')->name('admin.warehouse-entries.search');
    Route::post('warehouse-entries/put-away', 'WarehouseEntriesController@doPutAway')->name('admin.warehouse-entries.do-put-away');
    Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('admin.warehouse-entries.print');
    Route::get('warehouse-entries/{id}/detail', 'WarehouseEntriesController@entryDetail')->name('admin.warehouse-entries.detail');
    Route::patch('warehouse-entries/{id}/change-state', 'WarehouseEntriesController@changeState')->name('admin.warehouse-entries.change-state');
    Route::resource('warehouse-entries', 'WarehouseEntriesController', ['as' => 'admin']);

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

    // 混合拣货
    Route::patch('batch-outbound-orders/{id}/cancel-hybrid-picking', 'BatchOutboundOrdersController@cancelHybridPicking')->name('admin.batch-outbound-orders.cancel-hybrid-picking');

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
    // 查看储位转移记录
    Route::get('warehouse-storage-transfer-logs', 'AdminWarehouseStorageTransferLogsController@index')->name('admin.warehouse-storage-transfer-logs.index');

    // 上架
    // Route::patch('warehouse-entry-box-items/{id}', 'WarehouseEntryBoxItemsController@putAway')->name('admin.warehouse-entry-box-items.put-away');
    Route::resource('warehouse-entry-box-items', 'WarehouseEntryBoxItemsController', ['as' => 'admin', 'only' => 'show']);

    // 零星上下架
    Route::get('scattered-put-away', 'ScatteredPutAwayController@index')->name('admin.scattered-put-away.index');

    // 库存
    Route::resource('warehouse-commodities', 'WarehouseCommoditiesController', ['as' => 'admin', 'only' => 'index']);
    Route::get('warehouse-commodities/containers', 'WarehouseCommoditiesController@containers')->name('admin.warehouse-commodities.containers');
    Route::get('warehouse-commodities/inventoryLockDetails', 'WarehouseCommoditiesController@inventoryLockDetails')->name('admin.warehouse-commodities.inventory-lock-details');
    Route::post('warehouse-commodities/update-container/{id}', 'WarehouseCommoditiesController@updateContainer')->name('admin.warehouse-commodities.update-container');
    Route::get('warehouse-commodities/{id}/batch', 'WarehouseCommoditiesController@batch')->name('admin.warehouse-commodities.batch');

    // 库存日志
    Route::get('inventory-logs', 'InventoryLogsController@index')->name('admin.inventory-logs.index');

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
    Route::get('shipping-channels/meta-data', 'ShippingChannelsController@metadata')->name('admin.shipping-channels.metadata');
    Route::resource('shipping-channels', 'ShippingChannelsController', ['as' => 'admin']);
    Route::get('shipping-channels', 'ShippingChannelsController@all')->name('admin.shipping-channels.all');

    // 包材管理
    Route::resource('packing-materials', 'PackingMaterialsController', ['as' => 'admin']);
    // 包材库存列表
    Route::get('packing-material-stocks/index', 'PackingMaterialStocksController@index')->name('admin.packing-material-stocks.index');
    // 包材库存数量调整（仓库维度）
    Route::post('packing-material-stocks/change', 'PackingMaterialStocksController@change')->name('admin.packing-material-stocks.change');

    // 管理员管理
    Route::get('admin-users/{id}/login', 'Auth\LoginController@loginAsOtherAdmin')->name('admin.admin-users.login');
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

    // 大宗商品
    // 控制器已废弃
    // Route::resource('bulk-commodities', 'BulkCommoditiesController', ['as' => 'admin']);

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
    Route::get('return-plan-entries/print-label/{id}/{type}', 'ReturnPlanEntriesController@printLabel')->name('admin.return-plan-entries.print-label');
    Route::resource('return-plan-entries', 'ReturnPlanEntriesController', ['as' => 'admin']);

    Route::get('return-plan-entry-storage', 'ReturnPlanEntryStoragesController@index')->name('admin.return-plan-entry-storage');

    Route::get('warehousestorage', 'ReturnPlanEntryStoragesController@warehouseStorage')->name('admin.return-plan-entry.tracking');
    Route::get('warehousestorage/retun-plan-delete', 'ReturnPlanEntryStoragesController@deletePlan')->name('admin.return-plan-entry-tracking.delete');

    Route::get('support-tickets/categories', 'SupportTicketsController@categories')->name('admin.support-tickets.categories');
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
    //    Route::delete('messages/destroy-storage/{type}/{planid}/{id}', 'MessagesController@destroyStorage')->name('admin.message.destroy-storage');

    Route::get('backend-task/active-num', 'BackendTaskController@activeNum')->name('admin.backend-task.active-num');
    Route::get('backend-task/{id}/details', 'BackendTaskController@details')->name('admin.backend-task.details');

    Route::get('backend-task/select-excel-read', [\App\Http\Controllers\Admin\BackendTaskController::class, 'selectExcelIsRead'])->name('admin.backend-task.select-excel-read');
    Route::post('backend-task/put-excel-read', [\App\Http\Controllers\Admin\BackendTaskController::class, 'putExcelIsRead']);

    Route::resource('backend-task', 'BackendTaskController', ['as' => 'admin', 'except' => ['show']]);

    Route::resource('return-plan-entry-errors', 'ReturnPlanEntryErrorsController', ['as' => 'admin']);

    Route::resource('reservations', 'ReservationController', ['as' => 'admin']);

    Route::get('get-filters', 'FiltersController@index')->name('admin.get-filters.index');

    //数据罗盘用户操作记录接口
    Route::get('activity-logs/list', [\App\Http\Controllers\Admin\ActivityLogController::class, 'list'])->name('admin.data-compass.activity-logs-list');

    Route::get('helper/format-tracking', 'HelperController@formatTracking')->name('admin.helper.format-tracking');

    // 权限管理
    Route::get('permissions/tree', 'AdminPermissionsController@tree')->name('admin.permissions.tree');
    Route::post('permissions', 'AdminPermissionsController@store')->name('admin.permissions.store');
    Route::put('permissions/{permission}', 'AdminPermissionsController@update')->name('admin.permissions.update');
    Route::delete('permissions/{permission}', 'AdminPermissionsController@destroy')->name('admin.permissions.destroy');

    // 每日任务
    // 每日任务列表
    Route::get('daily-tasks', 'DailyTasksController@index')->name('admin.daily-tasks.index');
    // 每日自动出库
    Route::post('daily-tasks/auto-outbound', 'DailyTasksController@autoOutbound')->name('admin.daily-tasks.auto-outbound');
    // 每日自动出库 ON1
    Route::post('daily-tasks/auto-outbound-on1', 'DailyTasksController@autoOutboundOn1')->name('admin.daily-tasks.auto-outbound-on1');

    // 查看审核人员
    Route::get('financial-transactions/reviewer', 'FinancialTransactionsController@reviewer')->name('admin.financial-transactions.reviewer');
    // 查询费用名目
    Route::get('financial-transactions/charge-items', 'FinancialTransactionsController@chargeItems')->name('admin.financial-transactions.charge-items');
    // 财务交易
    Route::resource('financial-transactions', 'FinancialTransactionsController', ['as' => 'admin'])->except(['create','store']);
    // 创建虚拟充值
    Route::post('financial-transactions/virtual-recharges', 'FinancialTransactionsController@storeVirtualRecharge')->name('admin.financial-transactions.virtual-recharges');
    // 创建返款
    Route::post('financial-transactions/refunds', 'FinancialTransactionsController@storeRefund')->name('admin.financial-transactions.refunds');
    // 创建批量返款
    Route::post('financial-transactions/refunds/batch', 'FinancialTransactionsController@batchStoreRefunds')->name('admin.financial-transactions.refunds.batch');
    // 创建额外扣费
    Route::post('financial-transactions/surcharges', 'FinancialTransactionsController@storeSurcharge')->name('admin.financial-transactions.surcharges');
    // 创建批量额外扣费
    Route::post('financial-transactions/surcharges/batch', 'FinancialTransactionsController@batchStoreSurcharges')->name('admin.financial-transactions.surcharges.batch');
    // 确认扣费
    Route::patch('financial-transactions/{id}/confirm', 'FinancialTransactionsController@confirm')->name('admin.financial-transactions.confirm');
    // 提交审核
    Route::patch('financial-transactions/{id}/submit', 'FinancialTransactionsController@submit')->name('admin.financial-transactions.submit');
    // 审核通过
    Route::patch('financial-transactions/{id}/approve', 'FinancialTransactionsController@approve')->name('admin.financial-transactions.approve');
    // 驳回/审核不通过
    Route::patch('financial-transactions/{id}/reject', 'FinancialTransactionsController@reject')->name('admin.financial-transactions.reject');
    // 撤回草稿
    Route::patch('financial-transactions/{id}/revert', 'FinancialTransactionsController@revert')->name('admin.financial-transactions.revert');
    // 重新发起
    Route::patch('financial-transactions/{id}/duplicate', 'FinancialTransactionsController@duplicate')->name('admin.financial-transactions.duplicate');

    // 充值记录
    Route::get('charge-orders', 'ChargeOrdersController@index')->name('admin.charge-orders.index');
    Route::get('charge-orders/{id}', 'ChargeOrdersController@show')->name('admin.charge-orders.show');
    // 线下充值审核
    Route::patch('charge-orders/{id}/approve', 'ChargeOrdersController@approve')->name('admin.charge-orders.approve');
    Route::patch('charge-orders/{id}/reject', 'ChargeOrdersController@reject')->name('admin.charge-orders.reject');
    // 开发票
    Route::patch('charge-orders/{id}/invoice-approve', 'ChargeOrdersController@invoiceApprove')->name('admin.charge-orders.invoice-approve');
    Route::patch('charge-orders/{id}/invoice-reject', 'ChargeOrdersController@invoiceReject')->name('admin.charge-orders.invoice-reject');

    // 线下充值代申请
    Route::get('offline-charge/bank-accounts', 'OfflineChargeController@getBankAccounts')->name('admin.offline-charge.bank-accounts');
    Route::post('offline-charge', 'OfflineChargeController@store')->name('admin.offline-charge.store');
    Route::get('offline-charge/{id}/resubmit', 'OfflineChargeController@resubmit')->name('admin.offline-charge.resubmit');
    // 修改
    Route::patch('offline-charge/{id}', 'OfflineChargeController@update')->name('admin.offline-charge.update');
    // 确认和撤回草稿
    Route::patch('offline-charge/{id}/confirm', 'OfflineChargeController@confirm')->name('admin.offline-charge.confirm');
    Route::patch('offline-charge/{id}/revert', 'OfflineChargeController@revert')->name('admin.offline-charge.revert');
    // 删除
    Route::delete('offline-charge/{id}', 'OfflineChargeController@destroy')->name('admin.offline-charge.destroy');
});
