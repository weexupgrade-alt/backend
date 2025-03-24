<?php

// 系统内部访问接口
Route::group(['namespace' => 'Tiktok', 'middleware' => ['auth.guard:web', 'auth']], function () {
    // 获取货主店铺列表
    Route::get('shop-list', ['as' => 'tiktok.shop-list', 'uses' => 'ShopController@shopList']);
    // 获取货主店铺商品列表
    Route::get('product-list', ['as' => 'tiktok.product-list', 'uses' => 'ProductController@productList']);
    // 绑定货主货物和商品sku
    Route::post('bind-product-sku', ['as' => 'tiktok.bind-product-sku', 'uses' => 'ProductController@bindProductSku']);
    // 绑定货主店铺
    Route::post('bind-shop-info', ['as' => 'tiktok.bind-shop-info', 'uses' => 'ShopController@bindShopInfo']);
});
