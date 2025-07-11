<?php

// 系统内部访问接口
Route::group(['namespace' => 'Tiktok', 'middleware' => ['auth.guard:web', 'auth']], function () {
    // 绑定货主店铺
    Route::post('auth-shop', ['as' => 'tiktok.auth-shop', 'uses' => 'ShopController@authShop']);
    // 获取货主店铺列表
    Route::get('shop-list', ['as' => 'tiktok.shop-list', 'uses' => 'ShopController@shopList']);
    // 获取货主tk店铺商品列表
    Route::get('product-list', ['as' => 'tiktok.product-list', 'uses' => 'ProductController@productList']);
    // 绑定货主货物和商品sku
    Route::post('bind-product-sku', ['as' => 'tiktok.bind-product-sku', 'uses' => 'ProductController@bindProductSku']);
    // 获取已绑定的货主货物和商品sku列表
    Route::get('bind-list', ['as' => 'tiktok.bind-list', 'uses' => 'ProductController@bindList']);
    // 获取货主店铺仓库映射
    Route::get('warehouse-map', ['as' => 'tiktok.warehouse-map', 'uses' => 'WarehouseController@warehouseMap']);
    // 绑定货主店铺仓库映射
    Route::post('bind-warehouse', ['as' => 'tiktok.bind-warehouse', 'uses' => 'WarehouseController@bindWarehouse']);
    // 获取货主tk店铺仓库列表
    Route::get('tk-warehouse-list', ['as' => 'tiktok.tk-warehouse-list', 'uses' => 'WarehouseController@getTkWareHoseList']);
});
