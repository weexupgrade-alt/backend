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

    public function getShippingChannel();

    public function getWarehouseId();

    public function getOrderType();

    public function getOrderId();
}
