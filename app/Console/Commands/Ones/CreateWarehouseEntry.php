<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntry;
use App\InventoryLog;

class CreateWarehouseEntry extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:create:warehouse-entry {--store=0} {--putaway=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动创建头程单；上架头程单';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        if ($this->option('store') == 1) {
            $entries = [
                [
                    'user_id' => 82294,
                    'warehouse_id' => 3,
                    'is_official_shipper' => false,
                    'is_transport' => false,
                    'entry_type' => 'full',
                    'trackingNumber' => 'FCIU9546013',
                    'commercial_invoice_url' => null,
                    'packing_list_url' => null,
                    'customs_file_url' => null,
                    'remark' => null,
                    'boxes' => [
                        [
                            'box_id' => 'box1',
                            'items' => [["count" => 111, "commodity_id" => 93470,]],
                        ],
                        [
                            'box_id' => 'box2',
                            'items' => [["count" => 100, "commodity_id" => 93471,]],
                        ],
                        [
                            'box_id' => 'box3',
                            'items' => [["count" => 50, "commodity_id" => 93472,]],
                        ],
                        [
                            'box_id' => 'box4',
                            'items' => [["count" => 50, "commodity_id" => 93473,]],
                        ],
                        [
                            'box_id' => 'box5',
                            'items' => [["count" => 7, "commodity_id" => 93474,]],
                        ],
                        [
                            'box_id' => 'box6',
                            'items' => [["count" => 50, "commodity_id" => 93475,]],
                        ],
                        [
                            'box_id' => 'box7',
                            'items' => [["count" => 98, "commodity_id" => 93476,]],
                        ],
                        [
                            'box_id' => 'box8',
                            'items' => [["count" => 130, "commodity_id" => 93477,]],
                        ],
                    ],
                ],
                [
                    'user_id' => 82294,
                    'warehouse_id' => 3,
                    'is_official_shipper' => false,
                    'is_transport' => false,
                    'entry_type' => 'full',
                    'trackingNumber' => 'CAAU5752334',
                    'commercial_invoice_url' => null,
                    'packing_list_url' => null,
                    'customs_file_url' => null,
                    'remark' => null,
                    'boxes' => [
                        [
                            'box_id' => 'box1',
                            'items' => [["count" => 60, "commodity_id" => 93470,]],
                        ],
                        [
                            'box_id' => 'box2',
                            // 42
                            'items' => [["count" => 41, "commodity_id" => 93471,]],
                        ],
                        [
                            'box_id' => 'box3',
                            // 80
                            'items' => [["count" => 77, "commodity_id" => 93472,]],
                        ],
                        [
                            'box_id' => 'box4',
                            // 80
                            'items' => [["count" => 70, "commodity_id" => 93473,]],
                        ],
                        [
                            'box_id' => 'box5',
                            // 80
                            'items' => [["count" => 79, "commodity_id" => 93474,]],
                        ],
                        [
                            'box_id' => 'box6',
                            // 84
                            'items' => [["count" => 83, "commodity_id" => 93475,]],
                        ],
                        [
                            'box_id' => 'box7',
                            'items' => [["count" => 80, "commodity_id" => 93476,]],
                        ],
                        [
                            'box_id' => 'box8',
                            // 135
                            'items' => [["count" => 126, "commodity_id" => 93477,]],
                        ],
                    ],
                ]
            ];

            \DB::transaction(function () use ($entries) {
                foreach ($entries as $data) {
                    $warehouseEntry = new BulkWarehouseEntry($data);
                    $warehouseEntry->save();

                    foreach ($data['boxes'] as $index => $value) {
                        $box = new BulkWarehouseEntryBox(['boxId' => $value['box_id']]);
                        $box->entry_id = $warehouseEntry->id;
                        $box->save();

                        foreach ($value['items'] as $item) {
                            $boxItem = new BulkWarehouseEntryBoxItem([
                                'commodity_id' => $item['commodity_id'],
                                'count' => $item['count']
                            ]);
                            $box->items()->save($boxItem);
                        }

                        $warehouseEntry->boxes()->save($box);
                    }
                }
            });
        }

        if ($this->option('putaway') == 1) {
            $entryIds = [
                9421,
                9422,
            ];

            foreach ($entryIds as $id) {
                $labels = [];
                $entry = BulkWarehouseEntry::find($id);

                $isTruck = true;
                $arrivedTruckCount = 40;
                $containerStandard = "40GP";
                $isTransport = false;
                $boxItems = [];
                foreach ($entry->items as $item) {
                    $boxItems[] = [
                        "id" => $item->id,
                        "count" => $item->count,
                        "commodity_id" => $item->commodity_id,
                        "box_id" => $item->box_id
                    ];
                }

                \DB::transaction(function ()  use (&$labels, $entry, $boxItems, $isTruck, $arrivedTruckCount, $containerStandard, $isTransport) {
                    $warehouseBoxCollect = $entry->transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport);

                    foreach ($warehouseBoxCollect as $warehouseBox) {
                        $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
                        $manager->setMeta(["entry_no" => $entry->entryId, 'entry_id' => $entry->id]);
                        $manager->doInventory();

                        $container = $manager->result;

                        if (!$isTruck) {
                            $container->sort_image_url = $entry->sortImageUrl(
                                $warehouseBox->getMeta('key'),
                                $warehouseBox->getMeta('box'),
                                $container->container_id
                            );
                        }

                        $labels[] = $container;
                    }

                    // 只更新已选择且已上架的箱子中的货物数
                    foreach ($boxItems as $boxItem) {
                        $item = BulkWarehouseEntryBoxItem::find($boxItem['id']);
                        $item->check($boxItem['count']);
                    }

                    $entry->is_truck = $isTruck;
                    $entry->container_standard = $containerStandard;
                    $entry->is_transport = $isTransport;
                    $entry->save();
                    $entry->saveStateTable();

                    // 入库单可重复上架，只有第一次上架需要执行finished
                    if ($entry->canRunEvent('finished')) {
                        $entry->runEvent('finished');
                    }
                });
            }
        }
    }
}
