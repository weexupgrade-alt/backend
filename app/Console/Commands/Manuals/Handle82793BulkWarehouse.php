<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;
use App\Exceptions\LogicException;
use Exception;

class Handle82793BulkWarehouse extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'handle:82793:bulk-warehouse';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动给82793创建头程';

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
        ini_set('memory_limit', '8G');
        /*
        [
            [
                "tracking" => "BSIU9977065",
                "seal" => "EMCMVP4632",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "EMCU1539709",
                "seal" => "EMCMVP4672",
                "sku" => "FC2-66",
                "qty" => 63
            ]
        ]
        */
        $rawdata = [
            // dispatched asc, MBL# asc, container asc
            // ID000002945/006, 2022/12/6, MEDUZX564194, TXGU5376350, FJ17154758, 100012585, 498
            [
                "tracking" => "container",
                "seal" => "seal",
                "sku" => "item ref",
                "qty" => "pieces"
            ]
        ];
        /*
        [
            "tracking" => "EGHU8297599",
            "seal" => "SEAL_EXAMPLE",
            "boxes" => [
                [
                    "qty" => 1000,
                    "sku" => "E1AA24N-G"
                ],
                [
                    "qty" => 700,
                    "sku" => "E1AA32N-G"
                ]
            ]
        ]
        */
        $entries = [];
        foreach ($rawdata as $item) {
            $seal = $item["seal"];
            if (!isset($entries[$seal])) {
                $tracking = $item["tracking"];
                if (!$tracking) {
                    foreach ($rawdata as $tmp) {
                        if ($tmp['seal'] == $seal && $tmp['tracking']) {
                            $tracking = $tmp['tracking'];
                        }
                    }
                    if (!$tracking) {
                        $this->error("cant match tracking for " . json_encode($item));
                        return;
                    }
                }
                $entries[$seal] = [
                    "tracking" => $tracking,
                    "seal" => $seal,
                    "boxes" => [
                        [
                            "sku" => $item["sku"],
                            "qty" => $item["qty"],
                        ]
                    ],
                ];
            } else {
                $entries[$seal]["boxes"][] = [
                    "sku" => $item["sku"],
                    "qty" => $item["qty"],
                ];
            }
        }
        $entries = array_values($entries);
        $this->line(json_encode($entries));
        foreach ($entries as $entry) {
            try {
                $this->line('====> ' . json_encode($entry));
                $tracking = $entry["tracking"];
                $boxes = $entry["boxes"];

                $entry = \App\BulkWarehouseEntry::where('trackingNumber', $tracking)->first();

                if ($entry) {
                    $this->line($entry->entryId . ' / ' . $tracking . ' 已存在，跳过创建...');
                    continue;
                }

                $skuNotfound = false;
                foreach ($boxes as $box) {
                    $count = \App\BulkCommodity::where("SKU", $box["sku"])->count();
                    if ($count != 1) {
                        $this->line($box["sku"] . ' 不存在的SKU，跳过创建...');
                        $skuNotfound = true;
                        break;
                    }
                }
                if ($skuNotfound) continue;

                \DB::transaction(function () use ($tracking, $boxes) {
                    $warehouseEntry = new \App\BulkWarehouseEntry([
                        "user_id" => 82793,
                        "is_official_shipper" => false,
                        "is_transport" => false,
                        "entry_type" => \App\BulkWarehouseEntry::TYPE_PARTLY,
                        "trackingNumber" => $tracking,
                        "warehouse_id" => 2,
                    ]);
                    $warehouseEntry->save();

                    foreach ($boxes as $index => $box) {
                        $entryBox = new \App\BulkWarehouseEntryBox(['boxId' => $index + 1]);
                        $entryBox->entry_id = $warehouseEntry->id;
                        $entryBox->save();

                        $commodity = \App\BulkCommodity::where("user_id", 82793)
                            ->where("SKU", $box["sku"])
                            ->first();
                        $boxItem = new \App\BulkWarehouseEntryBoxItem([
                            'commodity_id' => $commodity->id,
                            'count' => $box['qty']
                        ]);
                        $entryBox->items()->save($boxItem);

                        $warehouseEntry->boxes()->save($entryBox);
                    }

                    $warehouseEntry->runEvent("confirm_shipping");
                    $this->line($warehouseEntry->entryId . " Confirmed...");
                });
            } catch (\Exception $exception) {
                $this->error($exception->getTraceAsString());
            }
        }
    }
}
