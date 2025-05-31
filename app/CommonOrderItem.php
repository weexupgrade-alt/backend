<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageCommodityBacklog;
use Illuminate\Database\Eloquent\Model;

/**
 * 订单 item 类
 *  因为大宗订单的item: devliery_item 和 小包订单的 item: order_item
 *  有很多相似的逻辑，所以这里抽象出一个父类
 *  避免需要在各自的类里面去实现，造成代码冗余
 *  也是为真正合并阶段做准备
 *
 * @property int $orderable_id
 * @property int $commodity_id
 * @property Commodity $commodity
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
        $sourceId = $this->orderable_id;
        return WarehouseStorageCommodityBacklog::where([
            'source_id' => $sourceId,
            'commodity_id' => $this->commodity_id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
        ])->get();
    }

    public static function boot()
    {
        parent::boot();

        self::saved(function (CommonOrderItem $model) {
            // 检测一下创建的订单，产品SKU barcode 字符数量是否正常
            $commodity = $model->commodity;
            $sku = $commodity->SKU;
            $barcode = $commodity->barCode;
            if (strlen($sku) < 5) {
                throw new LogicException(Helper::trans('common-order-item.boot.sku-too-short', ['sku' => $sku]));
            }
            if (strlen($barcode) < 5) {
                throw new LogicException(Helper::trans('common-order-item.boot.barcode-too-short', ['barcode' => $barcode]));
            }
        });
    }
}
