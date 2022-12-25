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

class Handle82793BulkOrderOut extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'handle:82793:bulk-order-outbound';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动给82793创建大宗出库单';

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

        // 批量确认发货并扣费
        // $orders = \App\BulkOutboundOrder::where('user_id', 82793)
        // ->where('warehouse_id', 2)
        // ->where('state', 'waiting_for_ship')
        // ->get();

        // foreach ($orders as $order) {
        //     \App\Services\Lock\SimpleRoughLock::banByLock(\App\Services\Lock\SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);
        //     try {
        //         $order->charge();
        //     } catch (\Exception $e) {
        //         if ($order->canRunEvent('deduce_failed')) {
        //             $order->runEvent('deduce_failed');
        //         }

        //         $this->error($e->getMessage());
        //     }
        // }
        /*
        [
            {
                "Date": "14/10/2022",
                "sku": "E1AA32R-T",
                "qty": 255,
                "load_no": 29680769,
                "tracking": "0008-8962528-3808",
                "so_no": 15456
            },
            {
                "Date": "14/10/2022",
                "sku": "E4AA43R-T",
                "qty": 77,
                "load_no": 29680769,
                "tracking": "0008-8962528-3808",
                "so_no": 15456
            },
        ]
        */
        $rawdata = [
            [
                "date" => "07/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "69",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3803",
                "so_no" => "15631"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "145",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3804",
                "so_no" => "15639"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "57",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3804",
                "so_no" => "15639"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "62",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3808",
                "so_no" => "15601"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "118",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3808",
                "so_no" => "15601"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "10",
                "load_no" => "29987979",
                "tracking" => "0008-4629265-3867",
                "so_no" => "15636"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4FAA75R-G",
                "qty" => "24",
                "load_no" => "1637001",
                "tracking" => "1637001",
                "so_no" => "15757"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "42",
                "load_no" => "1637001",
                "tracking" => "1637001",
                "so_no" => "15757"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4SW7019RKU",
                "qty" => "36",
                "load_no" => "1637001",
                "tracking" => "1637001",
                "so_no" => "15757"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4FAA75R-G",
                "qty" => "12",
                "load_no" => "1636995",
                "tracking" => "1636995",
                "so_no" => "15759"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "28",
                "load_no" => "1636995",
                "tracking" => "1636995",
                "so_no" => "15759"
            ],
            [
                "date" => "07/11/2022",
                "sku" => "E4SW7019RKU",
                "qty" => "36",
                "load_no" => "1636995",
                "tracking" => "1636995",
                "so_no" => "15759"
            ],
            [
                "date" => "10/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "252",
                "load_no" => "151948433",
                "tracking" => "214162112",
                "so_no" => "15765"
            ],
            [
                "date" => "10/11/2022",
                "sku" => "100068372",
                "qty" => "621",
                "load_no" => "23632564",
                "tracking" => "677266055",
                "so_no" => "62058"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0551",
                "so_no" => "15840"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "11",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0551",
                "so_no" => "15840"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "28",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0551",
                "so_no" => "15840"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0557",
                "so_no" => "15816"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "38",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0557",
                "so_no" => "15816"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "8",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0557",
                "so_no" => "15816"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0554",
                "so_no" => "15812"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "30",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0554",
                "so_no" => "15812"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "17",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0554",
                "so_no" => "15812"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "80",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0554",
                "so_no" => "15812"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "11",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0580",
                "so_no" => "15821"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "54",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0580",
                "so_no" => "15821"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-0580",
                "so_no" => "15821"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "1",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-3865",
                "so_no" => "15836"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "24",
                "load_no" => "30025489",
                "tracking" => "0008-6212205-3865",
                "so_no" => "15836"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0553",
                "so_no" => "15806"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "47",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0553",
                "so_no" => "15806"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "30",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0553",
                "so_no" => "15806"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "18",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0553",
                "so_no" => "15806"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "27",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0555",
                "so_no" => "15838"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0555",
                "so_no" => "15838"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "65",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0555",
                "so_no" => "15838"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "49",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0555",
                "so_no" => "15838"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0593",
                "so_no" => "15814"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "57",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0593",
                "so_no" => "15814"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "22",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0593",
                "so_no" => "15814"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "9",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-0593",
                "so_no" => "15814"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-3806",
                "so_no" => "15846"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "48",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-3806",
                "so_no" => "15846"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "16",
                "load_no" => "30025490",
                "tracking" => "0008-6212205-3806",
                "so_no" => "15846"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "80",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0556",
                "so_no" => "15824"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "10",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0556",
                "so_no" => "15824"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0556",
                "so_no" => "15824"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0559",
                "so_no" => "15842"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "59",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0559",
                "so_no" => "15842"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0560",
                "so_no" => "15809"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "45",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0560",
                "so_no" => "15809"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0579",
                "so_no" => "15847"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "10",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0579",
                "so_no" => "15847"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "9",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0579",
                "so_no" => "15847"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "32",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0579",
                "so_no" => "15847"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "22",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0587",
                "so_no" => "15820"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0587",
                "so_no" => "15820"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "37",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0594",
                "so_no" => "15804"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0594",
                "so_no" => "15804"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "37",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0594",
                "so_no" => "15804"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "27",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0594",
                "so_no" => "15804"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "10",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3804",
                "so_no" => "15841"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3804",
                "so_no" => "15841"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "33",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3804",
                "so_no" => "15841"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "8",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3808",
                "so_no" => "15849"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3808",
                "so_no" => "15849"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "42",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3808",
                "so_no" => "15849"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3811",
                "so_no" => "15800"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "44",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3811",
                "so_no" => "15800"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "6",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3811",
                "so_no" => "15800"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "18",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-3857",
                "so_no" => "15834"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "70",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0589",
                "so_no" => "15826"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "50",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0589",
                "so_no" => "15826"
            ],
            [
                "date" => "11/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30025491",
                "tracking" => "0008-6212205-0589",
                "so_no" => "15826"
            ],
            [
                "date" => "14/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276642",
                "tracking" => "5304159",
                "so_no" => "15888"
            ],
            [
                "date" => "14/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276642",
                "tracking" => "5304160",
                "so_no" => "15889"
            ],
            [
                "date" => "14/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962142948",
                "tracking" => "5304215",
                "so_no" => "15923"
            ],
            [
                "date" => "14/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962146201",
                "tracking" => "5304220",
                "so_no" => "15930"
            ],
            [
                "date" => "14/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962143718",
                "tracking" => "5304216",
                "so_no" => "15925"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962144836",
                "tracking" => "5304169",
                "so_no" => "15917"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962144836",
                "tracking" => "5304225",
                "so_no" => "15951"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962145469",
                "tracking" => "5304219",
                "so_no" => "15929"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696741",
                "so_no" => "2773236220"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276751",
                "tracking" => "5304152",
                "so_no" => "15883"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "46",
                "load_no" => "HNRY900276751",
                "tracking" => "5304157",
                "so_no" => "15884"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "50",
                "load_no" => "HNRY900276751",
                "tracking" => "5304158",
                "so_no" => "15885"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696735",
                "so_no" => "1526683077"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696745",
                "so_no" => "4772776585"
            ],
            [
                "date" => "15/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696751",
                "so_no" => "5972507331"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962151876",
                "tracking" => "5304217",
                "so_no" => "15927"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962151032",
                "tracking" => "5304226",
                "so_no" => "15952"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962150271",
                "tracking" => "5304218",
                "so_no" => "15928"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276652",
                "tracking" => "5304155",
                "so_no" => "15886"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276652",
                "tracking" => "5304156",
                "so_no" => "15887"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "175",
                "load_no" => "HNRY900277553",
                "tracking" => "BM704908",
                "so_no" => "15961"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E2AA40R-G",
                "qty" => "100",
                "load_no" => "HNRY900277553",
                "tracking" => "BM704908",
                "so_no" => "15961"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277464",
                "tracking" => "5304146",
                "so_no" => "15877"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277464",
                "tracking" => "5304147",
                "so_no" => "15878"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277464",
                "tracking" => "5304148",
                "so_no" => "15879"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "50",
                "load_no" => "HNRY900277470",
                "tracking" => "5304141",
                "so_no" => "15865"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277470",
                "tracking" => "5304142",
                "so_no" => "15866"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696739",
                "so_no" => "2772117522"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696742",
                "so_no" => "3322337642"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696732",
                "so_no" => "1376703021"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4SW7019RKU",
                "qty" => "24",
                "load_no" => "28045593",
                "tracking" => "1637019",
                "so_no" => "15762"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4FAA75R-G",
                "qty" => "12",
                "load_no" => "28045593",
                "tracking" => "1637019",
                "so_no" => "15762"
            ],
            [
                "date" => "16/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "28",
                "load_no" => "28045593",
                "tracking" => "1637019",
                "so_no" => "15762"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276655",
                "tracking" => "5304144",
                "so_no" => "15875"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276655",
                "tracking" => "5304145",
                "so_no" => "15876"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276655",
                "tracking" => "5304143",
                "so_no" => "15874"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696740",
                "tracking" => "2772117526",
                "so_no" => "62184"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696748",
                "so_no" => "5676493207"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696754",
                "tracking" => "6772667127",
                "so_no" => "62147"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696752",
                "tracking" => "5972946224",
                "so_no" => "62211"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696755",
                "tracking" => "6922706800",
                "so_no" => "62242"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276748",
                "tracking" => "5304149",
                "so_no" => "15880"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276748",
                "tracking" => "5304150",
                "so_no" => "15881"
            ],
            [
                "date" => "17/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900276748",
                "tracking" => "5304151",
                "so_no" => "15882"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA24N-G",
                "qty" => "144",
                "load_no" => "152216741",
                "tracking" => "214202357",
                "so_no" => "15960"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-G",
                "qty" => "153",
                "load_no" => "152216741",
                "tracking" => "214202357",
                "so_no" => "15960"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA24N-G",
                "qty" => "160",
                "load_no" => "152216741",
                "tracking" => "214202352",
                "so_no" => "15957"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-G",
                "qty" => "63",
                "load_no" => "152216741",
                "tracking" => "214202352",
                "so_no" => "15957"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696759",
                "so_no" => "8827022306"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696756",
                "so_no" => "6972706966"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "6962320809",
                "tracking" => "5304223",
                "so_no" => "15948"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277842",
                "tracking" => "5304170",
                "so_no" => "15920"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277842",
                "tracking" => "5304171",
                "so_no" => "15921"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277842",
                "tracking" => "5304227",
                "so_no" => "15953"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696744",
                "so_no" => "4322726555"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696760",
                "so_no" => "8827022307"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "36",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0558",
                "so_no" => "15830"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "42",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0558",
                "so_no" => "15830"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0558",
                "so_no" => "15830"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0578",
                "so_no" => "15831"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "30",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0578",
                "so_no" => "15831"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "58",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0578",
                "so_no" => "15831"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "36",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0588",
                "so_no" => "15808"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0588",
                "so_no" => "15808"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "50",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0588",
                "so_no" => "15808"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "54",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0590",
                "so_no" => "15844"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0590",
                "so_no" => "15844"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "30",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-0590",
                "so_no" => "15844"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3801",
                "so_no" => "15829"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "24",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3801",
                "so_no" => "15829"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "30",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3801",
                "so_no" => "15829"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "52",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3803",
                "so_no" => "15832"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3803",
                "so_no" => "15832"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E1AA32R-T",
                "qty" => "20",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3802",
                "so_no" => "15843"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E4AA43R-T",
                "qty" => "122",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3802",
                "so_no" => "15843"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "E2AA40R-T",
                "qty" => "57",
                "load_no" => "30152295",
                "tracking" => "0008-6212205-3802",
                "so_no" => "15843"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "19",
                "load_no" => "30110628",
                "tracking" => "0008-6212205-0588",
                "so_no" => "15808"
            ],
            [
                "date" => "18/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "59",
                "load_no" => "30110628",
                "tracking" => "0008-6212205-3802",
                "so_no" => "15843"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696762",
                "so_no" => "9872657004"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23807942",
                "so_no" => "5972507449"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23807955",
                "so_no" => "7826812883"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23807963",
                "so_no" => "9422617091"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696733",
                "so_no" => "1523235935"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23807928",
                "so_no" => "4071597952"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23807915",
                "so_no" => "1526683187"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696736",
                "so_no" => "2072866351"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "100012589",
                "qty" => "1",
                "load_no" => "080",
                "tracking" => "23696738",
                "so_no" => "2222557050"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277839",
                "tracking" => "5304161",
                "so_no" => "15890"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277839",
                "tracking" => "5304221",
                "so_no" => "15931"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277836",
                "tracking" => "5304164",
                "so_no" => "15901"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277836",
                "tracking" => "5304165",
                "so_no" => "15903"
            ],
            [
                "date" => "21/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277836",
                "tracking" => "5304166",
                "so_no" => "15910"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696753",
                "tracking" => "6626563227",
                "so_no" => "62157"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807947",
                "tracking" => "6772667244",
                "so_no" => "62498"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807946",
                "tracking" => "6627132421",
                "so_no" => "62704"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807962",
                "tracking" => "9422617090",
                "so_no" => "62512"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696761",
                "tracking" => "9472617142",
                "so_no" => "62178"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696734",
                "tracking" => "1526683076",
                "so_no" => "62218"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696758",
                "tracking" => "8626373571",
                "so_no" => "62155"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807950",
                "tracking" => "6922706904",
                "so_no" => "62528"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277841",
                "tracking" => "5304162",
                "so_no" => "15893"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "8",
                "load_no" => "HNRY900277841",
                "tracking" => "5304163",
                "so_no" => "15899"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => "72",
                "load_no" => "HNRY900277841",
                "tracking" => "5304222",
                "so_no" => "15947"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "63960127",
                "tracking" => "2176383462",
                "so_no" => "62214"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807932",
                "tracking" => "4772776690",
                "so_no" => "62535"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696763",
                "tracking" => "9872657005",
                "so_no" => "62256"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "63960128",
                "tracking" => "4922067860",
                "so_no" => "62209"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696757",
                "tracking" => "8626373569",
                "so_no" => "62241"
            ],
            [
                "date" => "22/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "63960124",
                "tracking" => "5476862617",
                "so_no" => "62233"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807961",
                "tracking" => "9277651896",
                "so_no" => "62680"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807919",
                "tracking" => "2222546939",
                "so_no" => "62499"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807916",
                "tracking" => "2072866451",
                "so_no" => "62636"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807922",
                "tracking" => "2772117646",
                "so_no" => "62611"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807935",
                "tracking" => "5277212415",
                "so_no" => "62712"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "63960126",
                "tracking" => "3822956441",
                "so_no" => "62253"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23696749",
                "tracking" => "5676493208",
                "so_no" => "62208"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807945",
                "tracking" => "6627132419",
                "so_no" => "62607"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807923",
                "tracking" => "2772117647",
                "so_no" => "62509"
            ],
            [
                "date" => "23/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "63960125",
                "tracking" => "5826243756",
                "so_no" => "62266"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807941",
                "tracking" => "5972507446",
                "so_no" => "62487"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807948",
                "tracking" => "6772667246",
                "so_no" => "62709"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807960",
                "tracking" => "8827022400",
                "so_no" => "62489"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807954",
                "tracking" => "7472367760",
                "so_no" => "62657"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807953",
                "tracking" => "7472367757",
                "so_no" => "62690"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807929",
                "tracking" => "4322726655",
                "so_no" => "62687"
            ],
            [
                "date" => "25/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807930",
                "tracking" => "4322726656",
                "so_no" => "62670"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "18",
                "load_no" => "30201745",
                "tracking" => "0008-6212205-0558",
                "so_no" => "15830"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "9",
                "load_no" => "30201745",
                "tracking" => "0008-6212205-0578",
                "so_no" => "15831"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "25",
                "load_no" => "30201745",
                "tracking" => "0008-6212205-0590",
                "so_no" => "15844"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "ELEFT2416",
                "qty" => "27",
                "load_no" => "30201745",
                "tracking" => "0008-6212205-3803",
                "so_no" => "15832"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807913",
                "tracking" => "1523236028",
                "so_no" => "62695"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807966",
                "tracking" => "9872657114",
                "so_no" => "62668"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914753",
                "tracking" => "5622787176",
                "so_no" => "62748"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807938",
                "tracking" => "5676493304",
                "so_no" => "62536"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807956",
                "tracking" => "7826812884",
                "so_no" => "62640"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163269",
                "tracking" => "3822956534",
                "so_no" => "62584"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914733",
                "tracking" => "1526683257",
                "so_no" => "62755"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807959",
                "tracking" => "8827022399",
                "so_no" => "62652"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807937",
                "tracking" => "5676493302",
                "so_no" => "62635"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807951",
                "tracking" => "6972707084",
                "so_no" => "62521"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807914",
                "tracking" => "1523236029",
                "so_no" => "62573"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807927",
                "tracking" => "4071597951",
                "so_no" => "62682"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914748",
                "tracking" => "4772776757",
                "so_no" => "62758"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914742",
                "tracking" => "3272567179",
                "so_no" => "62804"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807920",
                "tracking" => "2222546940",
                "so_no" => "62518"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807912",
                "tracking" => "1376703145",
                "so_no" => "62522"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807911",
                "tracking" => "1376703144",
                "so_no" => "62605"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807925",
                "tracking" => "3322337777",
                "so_no" => "62678"
            ],
            [
                "date" => "28/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807924",
                "tracking" => "3322337776",
                "so_no" => "62590"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807921",
                "tracking" => "2222557155",
                "so_no" => "62558"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807943",
                "tracking" => "5972946333",
                "so_no" => "62556"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807952",
                "tracking" => "6972707085",
                "so_no" => "62602"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807957",
                "tracking" => "8626373681",
                "so_no" => "62664"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163170",
                "tracking" => "2176383569",
                "so_no" => "62545"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163169",
                "tracking" => "2176383570",
                "so_no" => "62533"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163197",
                "tracking" => "4922067978",
                "so_no" => "62555"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "E1AC19N-W",
                "qty" => "246",
                "load_no" => "23926171",
                "tracking" => "7332282768",
                "so_no" => "62449"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "E1AC19N-W",
                "qty" => "347",
                "load_no" => "23926168",
                "tracking" => "2726783995",
                "so_no" => "62447"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807965",
                "tracking" => "9472617262",
                "so_no" => "62684"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807944",
                "tracking" => "6626563340",
                "so_no" => "62561"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807958",
                "tracking" => "8626373684",
                "so_no" => "62492"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807964",
                "tracking" => "9472617261",
                "so_no" => "62527"
            ],
            [
                "date" => "29/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807931",
                "tracking" => "4576812782",
                "so_no" => "62667"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "E2AA40 R-G",
                "qty" => "480",
                "load_no" => "HNRY900279896",
                "tracking" => "746336",
                "so_no" => "15795"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163260",
                "tracking" => "5476862720",
                "so_no" => "62694"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163253",
                "tracking" => "5826243874",
                "so_no" => "62596"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163282",
                "tracking" => "4922067979",
                "so_no" => "62625"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914751",
                "tracking" => "5277212475",
                "so_no" => "62764"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23807949",
                "tracking" => "6922706903",
                "so_no" => "62700"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914743",
                "tracking" => "3322337853",
                "so_no" => "62766"
            ],
            [
                "date" => "30/11/2022",
                "sku" => "E1AC19N-W",
                "qty" => "177",
                "load_no" => "23974230",
                "tracking" => "1674951077",
                "so_no" => "62451"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914762",
                "tracking" => "6772667316",
                "so_no" => "62903"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914760",
                "tracking" => "6627132488",
                "so_no" => "62772"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "E1AC19N-W",
                "qty" => "368",
                "load_no" => "23993779",
                "tracking" => "1474812158",
                "so_no" => "62448"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "64163266",
                "tracking" => "5826243875",
                "so_no" => "62645"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "E1AA32R-G",
                "qty" => "216",
                "load_no" => "HNRY900279899",
                "tracking" => "746336",
                "so_no" => "15795"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914759",
                "tracking" => "6627132487",
                "so_no" => "62835"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914736",
                "tracking" => "2072866517",
                "so_no" => "62800"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914735",
                "tracking" => "2072866516",
                "so_no" => "62767"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914745",
                "tracking" => "4071598020",
                "so_no" => "62752"
            ],
            [
                "date" => "01/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914730",
                "tracking" => "1376703215",
                "so_no" => "62862"
            ],
            [
                "date" => "02/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914738",
                "tracking" => "2222546998",
                "so_no" => "62807"
            ],
            [
                "date" => "02/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914767",
                "tracking" => "8827022470",
                "so_no" => "62760"
            ],
            [
                "date" => "02/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914740",
                "tracking" => "2773236391",
                "so_no" => "62844"
            ],
            [
                "date" => "02/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914761",
                "tracking" => "6772667315",
                "so_no" => "62825"
            ],
            [
                "date" => "02/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914746",
                "tracking" => "4322726724",
                "so_no" => "62821"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914769",
                "tracking" => "9872437632",
                "so_no" => "62769"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914770",
                "tracking" => "9872657183",
                "so_no" => "62763"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "E1AC19N-W",
                "qty" => "462",
                "load_no" => "24036205",
                "tracking" => "3522889701",
                "so_no" => "32450"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914764",
                "tracking" => "6972707157",
                "so_no" => "62809"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914766",
                "tracking" => "8626373760",
                "so_no" => "62781"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914771",
                "tracking" => "9872657185",
                "so_no" => "62773"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914754",
                "tracking" => "5676493375",
                "so_no" => "62858"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914732",
                "tracking" => "1523236088",
                "so_no" => "62774"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914765",
                "tracking" => "8626373759",
                "so_no" => "62849"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "E4AA55R-G",
                "qty" => "70",
                "load_no" => "86881603",
                "tracking" => "214243427",
                "so_no" => "16006"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "E1AA32N-G",
                "qty" => "162",
                "load_no" => "86881603",
                "tracking" => "214243415",
                "so_no" => "16005"
            ],
            [
                "date" => "05/12/2022",
                "sku" => "E1AA24N-G",
                "qty" => "96",
                "load_no" => "86881603",
                "tracking" => "214243415",
                "so_no" => "16005"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914757",
                "tracking" => "6626563418",
                "so_no" => "62857"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914758",
                "tracking" => "6626563420",
                "so_no" => "62833"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914768",
                "tracking" => "9472617329",
                "so_no" => "62743"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914739",
                "tracking" => "2222557219",
                "so_no" => "62754"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914741",
                "tracking" => "2773236394",
                "so_no" => "62832"
            ],
            [
                "date" => "06/12/2022",
                "sku" => "100012589",
                "qty" => "1080",
                "load_no" => "23914734",
                "tracking" => "1526683258",
                "so_no" => "62756"
            ]
        ];

        $orderinfos = [];
        foreach ($rawdata as $item) {
            $tracking = $item["tracking"];
            if (!isset($orderinfos[$tracking])) {
                $orderinfos[$tracking] = [
                    "load_no" => $item["load_no"],
                    // tracking=po number
                    // 一个tracking一个订单，如果有多行是相同tracking，则一行一个箱子
                    "tracking" => $tracking,
                    "boxes" => [
                        [
                            "sku" => $item["sku"],
                            "qty" => $item["qty"],
                        ]
                    ],
                ];
            } else {
                $orderinfos[$tracking]["boxes"][] = [
                    "sku" => $item["sku"],
                    "qty" => $item["qty"],
                ];
            }
        }
        $orderinfos = array_values($orderinfos);
        $this->line(json_encode($orderinfos));
        foreach ($orderinfos as $orderinfo) {
            try {
                $this->line(json_encode($orderinfo));
                \DB::transaction(function () use ($orderinfo) {
                    $label = "https://cdn-assets.iannil.net/20220925-82793-default-label.pdf";
                    $warehousecode = "PC Richards";
                    $addressData = [
                        "company_name" => "PC Richards",
                        "street1" => "150 Price Parkway",
                        "street2" => null,
                        "country" => "US",
                        "state" => "NY",
                        "city" => "Farmingdale",
                        "postal_code" => "11735"
                    ];

                    $tracking = $orderinfo["tracking"];
                    $loadno = $orderinfo["load_no"];
                    $boxes = $orderinfo["boxes"];

                    $deliveryBox = \App\BulkOutboundOrderDeliveryBox::where("tracking_no", $tracking)->first();
                    if ($deliveryBox) {
                        $this->line($tracking . ' 已存在，跳过创建...');
                        return;
                    }

                    $order = new \App\BulkOutboundOrder();
                    $order->is_transport = false;
                    $order->warehouse_id = 2;
                    $order->user_id = 82793;
                    $order->type = "transfer";
                    // 1个托盘，用于计算自提费
                    $order->meta = ["tray_count" => 1];
                    $order->save();

                    $order = \App\BulkOutboundOrder::find($order->id);
                    $order->state = "waiting_for_ship";
                    $order->save();

                    $delivery = new \App\BulkOutboundOrderDelivery([
                        "sub_box_type" => false,
                        "shipping_channel_key" => 'truck',
                        "warehouse_code" => $warehousecode,
                        "third_part_order_id" => $loadno,
                        "reference_1" => $loadno,
                        // 自提
                        "custom_channel" => 1,
                    ]);

                    $order->deliveries()->save($delivery);
                    $deliveryAddress = new \App\OrderAddress($addressData);
                    $delivery->shipTo()->save($deliveryAddress);

                    foreach ($boxes as $box) {
                        $newBox = new \App\BulkOutboundOrderDeliveryBox();
                        $newBox->type = 'box';
                        $newBox->tracking_no = $tracking;
                        $newBox->label_image_url = $label;
                        $delivery->boxes()->save($newBox);

                        $commodity = \App\BulkCommodity::query()
                            ->withoutDisabled()
                            ->where("SKU", $box["sku"])
                            ->where('user_id', 82793)
                            ->first();

                        if (!$commodity) {
                            throw new Exception("SKU not found..." . json_encode($box));
                        }

                        $deliveryItem = new \App\BulkOutboundOrderDeliveryItem([
                            'commodity_id' => $commodity->id,
                            'count' => $box['qty'],
                        ]);
                        $delivery->items()->save($deliveryItem);

                        $boxItem = new \App\BulkOutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $commodity->id;
                        $boxItem->count = $box['qty'];
                        $newBox->items()->save($boxItem);
                    }
                });
            } catch (\Exception $exception) {
                $this->line($exception->getMessage());
                $this->error($exception->getTraceAsString());
            }
        }
    }
}
