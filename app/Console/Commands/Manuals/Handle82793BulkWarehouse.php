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
                "tracking" => "BEAU5173217",
                "sku" => 100012588,
                "qty" => 190
            ],
            [
                "tracking" => "BEAU5173217",
                "sku" => 100012580,
                "qty" => 10
            ]
        ]
        */
        $rawdata = [
            [
                "tracking" => "CAAU5481720",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9718516",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1263216",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU5810530",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TXGU5702707",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "BMOU5450194",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9351328",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1041610",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8205241",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8243175",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "FCIU7521211",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TCLU9130657",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU4473774",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU6614001",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TRHU8706142",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "TXGU5652421",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
        ];
        /*
        [
            "tracking" => "EGHU8297599",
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
            $tracking = $item["tracking"];
            if (!isset($entries[$tracking])) {
                $entries[$tracking] = [
                    "tracking" => $tracking,
                    "boxes" => [
                        [
                            "sku" => $item["sku"],
                            "qty" => $item["qty"],
                        ]
                    ],
                ];
            } else {
                $entries[$tracking]["boxes"][] = [
                    "sku" => $item["sku"],
                    "qty" => $item["qty"],
                ];
            }
        }
        $entries = array_values($entries);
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
