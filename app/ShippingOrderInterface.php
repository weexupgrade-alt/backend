<?php

namespace App;

interface ShippingOrderInterface
{
    public function shipFromAddress();

    public function shipToAddress();

    public function shipItems();

    public function references();

    // 实重
    public function weightG();

    // 产品重
    public function itemsWeight();

    public function calcVolume();

    // 渠道
    public function getShippingChannel();

    // 渠道参数
    public function getShippingChannelMeta();

    public function getWarehouseId();

    public function getBillThirdParty();

    public function getOrderType();

    public function getOrderId();

    // 需要签名签收，收签名费
    public function isSigcon();

    public function getWeight();

    public function getLength();

    public function getWidth();

    public function getHeight();

    public function getActualWeight();

    public function totalVolume();
}
