<?php

namespace App\Services\ExcelReader;

use App\DirectOrder;

class DirectOrderReader extends OutboundOrderReader
{
    public function newOrder()
    {
        return DirectOrder::class;
    }

    public function commodityQuery()
    {
        return null;
    }

    protected function hasItems()
    {
        return false;
    }
}
