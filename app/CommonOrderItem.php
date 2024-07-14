<?php

namespace App;

use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Inventory\StockTakeManager\StockTakeManager;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 *  订单 item 类
 *  因为大宗订单的item: devliery_item 和 小包订单的 item: order_item
 *  有很多相似的逻辑，所以这里抽象出一个父类
 *  避免需要在各自的类里面去实现，造成代码冗余
 *  也是为真正合并阶段做准备
 * @property int $orderable_id
 * @property int $commodity_id
 * @property BulkOutboundOrderDelivery|null $delivery
 */
class CommonOrderItem extends Model
{
    public function getLabelContainers()
    {
        $backlogs = $this->backlogs();
        $containers = [];
        foreach ($backlogs as $backlog) {
            $containers[$backlog['warehouses_storages_id']] = $backlog->container->storage_area . '-'
                . $backlog->container->container_id . '-' .
                $backlog->container->letter_container_id;
        }
        return implode(',', $containers);
    }

    public function backlogs()
    {
        $sourceId = $this instanceof OrderItem ? $this->orderable_id : $this->delivery->order_id;
        return WarehousesStorageCommoditiesBacklog::where([
            'source_id' => $sourceId,
            'commodity_id' => $this->commodity_id,
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
        ])->get();
    }
}
