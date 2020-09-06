<?php

namespace App;

interface ShippingOrderInterface
{
    public function shipFromAddress();

    public function shipToAddress();

    public function shipItems();

    public function references();

    public function weightG();

    public function calcVolume();

    public function getShippingChannel();

    public function getWarehouseId();

    public function getOrderType();

    public function getOrderId();
}
