<?php

namespace App\Services\ExcelReader;

use App\BulkOutboundOrder;

class BulkOutboundOrderOverstockReader extends BulkOutboundOrderHomedepotReader
{
    protected function orderType()
    {
        return BulkoutboundOrder::TYPE_OVERSTOCK;
    }
}
