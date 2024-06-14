<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Warehouse;
use Tests\FeatureTestCase;

class ExpandBulkWarehouseStorageTest extends FeatureTestCase
{
    public static function crateContainerHasMuiltSkus(int $userId)
    {
        // 构造大宗商品
        $bulkCommodity1 = factory(BulkCommodity::class)->create([
            'user_id' => $userId
        ]);
        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $userId
        ]);
        $bulkCommodity3 = factory(BulkCommodity::class)->create([
            'user_id' => $userId
        ]);
        $bulkCommodity4 = factory(BulkCommodity::class)->create([
            'user_id' => $userId
        ]);

        // 给储位1箱子1放入商品1
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity1->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $userId,
                    'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                ]),
            ]),
            'mounted_count' => 88,
        ]);

        // 箱子1
        $box1 = $bulkStorageBoxItem->box;

        // 储位1
        $container1 = $bulkStorageBoxItem->box->container;

        // 给储位1的箱子1放入商品2
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity2->id,
            'box_id' => $box1->id,
            'mounted_count' => 88,
        ]);

        // 构造箱子2
        $box2 = factory(BulkStorageBox::class)->create([
            'container_id' => $container1->id,
        ]);

        // 给储位1箱子2放入商品3
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity3->id,
            'box_id' => $box2->id,
            'mounted_count' => 88,
        ]);

        // 给储位1箱子2放入商品3
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity4->id,
            'box_id' => $box2->id,
            'mounted_count' => 88,
        ]);

        // 构造关联表数据
        // return_plan_entry_boxes
        factory(ReturnPlanEntryBox::class)->create([
            'container_id' => $container1->id,
            'entry_id' => factory(ReturnPlanEntry::class)->create([
                'user_id' => $userId,
                'warehouse_id' => 1,
            ])->id,
        ]);

        // bulk_commodity_discard_records
        factory(BulkCommodityDiscardRecord::class)->createMany([
            [
                'container_id' => $container1->id,
                'barCode' => $bulkCommodity1->barCode,
            ],
            [
                'container_id' => $container1->id,
                'barCode' => $bulkCommodity2->barCode,
            ],
            [
                'container_id' => $container1->id,
                'barCode' => $bulkCommodity3->barCode,
            ],
            [
                'container_id' => $container1->id,
                'barCode' => $bulkCommodity4->barCode,
            ],
            // mock 储位之前存放商品的弃置记录
            [
                'container_id' => $container1->id,
                'barCode' => factory(BulkCommodity::class)->create([
                    'user_id' => $userId
                ])->barCode,
            ],
            [
                'container_id' => $container1->id,
                'barCode' => factory(BulkCommodity::class)->create([
                    'user_id' => $userId
                ])->barCode,
            ],
        ]);

        // v2_warehouse_inventory_logs
        factory(BulkWarehouseInventoryLog::class)->createMany([
            [
                'container_id' => $container1->id,
                'commodity_id' => $bulkCommodity1->id,
            ],
            [
                'container_id' => $container1->id,
                'commodity_id' => $bulkCommodity2->id,
            ],
            [
                'container_id' => $container1->id,
                'commodity_id' => $bulkCommodity3->id,
            ],
            [
                'container_id' => $container1->id,
                'commodity_id' => $bulkCommodity4->id,
            ],
            // mock 储位之前存放商品的出入库记录
            [
                'container_id' => $container1->id,
                'commodity_id' => factory(BulkCommodity::class)->create([
                    'user_id' => $userId
                ])->id,
            ],
            [
                'container_id' => $container1->id,
                'commodity_id' => factory(BulkCommodity::class)->create([
                    'user_id' => $userId
                ])->id,
            ],
        ]);

        // bulk_storage_histories
        factory(BulkStorageHistory::class)->create([
            'container_id' => $container1->id,
            'user_id' => $userId,
            'released_at' => null,
        ]);
    }
}
