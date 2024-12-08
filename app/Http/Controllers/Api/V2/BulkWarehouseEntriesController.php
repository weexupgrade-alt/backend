<?php

namespace App\Http\Controllers\Api\V2;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;

/**
 * @deprecated v2 接口的初衷应该不包含这个接口，是从v1直接复制过来了
 */
class BulkWarehouseEntriesController extends ApiController
{
    use Traits\WarehouseEntriesController;

    protected function getResourceModelName()
    {
        return InboundOrder::class;
    }

    protected function getWarehouseEntryBoxModelName()
    {
        return InboundOrderBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName()
    {
        return InboundOrderBoxItem::class;
    }
}
