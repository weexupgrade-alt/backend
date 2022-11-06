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
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 30,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3802",
                "so_no" => 15493
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 255,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3808",
                "so_no" => 15456
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 77,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3808",
                "so_no" => 15456
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 26,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3857",
                "so_no" => 15458
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 33,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3857",
                "so_no" => 15458
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 47,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3857",
                "so_no" => 15458
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 120,
                "load_no" => "29680769",
                "tracking" => "0008-8962528-3857",
                "so_no" => 15458
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 6,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3865",
                "so_no" => 15489
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 31,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3865",
                "so_no" => 15489
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 6,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3865",
                "so_no" => 15489
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 114,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3811",
                "so_no" => 15514
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 91,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3806",
                "so_no" => 15469
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 34,
                "load_no" => "29680702",
                "tracking" => "0008-8962528-3806",
                "so_no" => 15469
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 308,
                "load_no" => "29681095",
                "tracking" => "0008-8962528-3804",
                "so_no" => 15455
            ],
            [
                "Date" => "14/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227879",
                "tracking" => "5676492748",
                "so_no" => 61235
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 248,
                "load_no" => "29681094",
                "tracking" => "0008-8962528-3811",
                "so_no" => 15514
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 157,
                "load_no" => "29681094",
                "tracking" => "0008-8962528-3811",
                "so_no" => 15514
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 117,
                "load_no" => "29681066",
                "tracking" => "0008-8962528-0556",
                "so_no" => 15492
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 179,
                "load_no" => "29681066",
                "tracking" => "0008-8962528-0556",
                "so_no" => 15492
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 123,
                "load_no" => "29681066",
                "tracking" => "0008-8962528-0556",
                "so_no" => 15492
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 103,
                "load_no" => "29681066",
                "tracking" => "0008-8962528-0556",
                "so_no" => 15492
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 308,
                "load_no" => "29681082",
                "tracking" => "0008-8962528-0556",
                "so_no" => 15492
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 101,
                "load_no" => "29681089",
                "tracking" => "0008-8962528-3803",
                "so_no" => 15464
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 135,
                "load_no" => "29681089",
                "tracking" => "0008-8962528-3803",
                "so_no" => 15464
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 263,
                "load_no" => "29681089",
                "tracking" => "0008-8962528-3803",
                "so_no" => 15464
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 137,
                "load_no" => "29681089",
                "tracking" => "0008-8962528-3803",
                "so_no" => 15464
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 272,
                "load_no" => "29681092",
                "tracking" => "0008-8962528-3808",
                "so_no" => 15456
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 117,
                "load_no" => "29681092",
                "tracking" => "0008-8962528-3808",
                "so_no" => 15456
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 38,
                "load_no" => "29695953",
                "tracking" => "0008-8962528-3804",
                "so_no" => 15455
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 159,
                "load_no" => "29681090",
                "tracking" => "0008-8962528-3804",
                "so_no" => 15455
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 525,
                "load_no" => "29681090",
                "tracking" => "0008-8962528-3804",
                "so_no" => 15455
            ],
            [
                "Date" => "14/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 163,
                "load_no" => "29681090",
                "tracking" => "0008-8962528-3804",
                "so_no" => 15455
            ],
            [
                "Date" => "15/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23227870",
                "tracking" => "3322337135",
                "so_no" => 61367
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 308,
                "load_no" => "29681093",
                "tracking" => "0008-8962528-3802",
                "so_no" => 15493
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 264,
                "load_no" => "29687665",
                "tracking" => "0008-8962528-3802",
                "so_no" => 15493
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E1AA24R-G",
                "qty" => 20,
                "load_no" => "691569317X",
                "tracking" => "BM7041",
                "so_no" => 15554
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E4AA43R-G",
                "qty" => 27,
                "load_no" => "691569317X",
                "tracking" => "BM7041",
                "so_no" => 15554
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E2AA40R-G",
                "qty" => 20,
                "load_no" => "691569317X",
                "tracking" => "BM7041",
                "so_no" => 15554
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E1AA32N-G",
                "qty" => 36,
                "load_no" => "691569317X",
                "tracking" => "BM7041",
                "so_no" => 15554
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227874",
                "tracking" => "4322726108",
                "so_no" => 61236
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227865",
                "tracking" => "1523235521",
                "so_no" => 61358
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227871",
                "tracking" => "3322337138",
                "so_no" => 61250
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23227875",
                "tracking" => "4322726109",
                "so_no" => 61397
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 141,
                "load_no" => "29681078",
                "tracking" => "0008-8962528-0579",
                "so_no" => 15511
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 107,
                "load_no" => "29681078",
                "tracking" => "0008-8962528-0579",
                "so_no" => 15511
            ],
            [
                "Date" => "17/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 91,
                "load_no" => "29681078",
                "tracking" => "0008-8962528-0579",
                "so_no" => 15511
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227876",
                "tracking" => "4322726112",
                "so_no" => 61301
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227883",
                "tracking" => "9872656522",
                "so_no" => 61388
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012585,
                "qty" => 567,
                "load_no" => "63248362",
                "tracking" => "5476861945",
                "so_no" => 60754
            ],
            [
                "Date" => "17/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "63154156",
                "tracking" => "5476862163",
                "so_no" => 61352
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227878",
                "tracking" => "5676492746",
                "so_no" => 61264
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227873",
                "tracking" => "3822956016",
                "so_no" => 61253
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 42,
                "load_no" => "29681105",
                "tracking" => "0008-8962528-0554",
                "so_no" => 15509
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 53,
                "load_no" => "29681105",
                "tracking" => "0008-8962528-0554",
                "so_no" => 15509
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 164,
                "load_no" => "29681105",
                "tracking" => "0008-8962528-0554",
                "so_no" => 15509
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 119,
                "load_no" => "29681105",
                "tracking" => "0008-8962528-0554",
                "so_no" => 15509
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271141",
                "tracking" => "5277211922",
                "so_no" => 61449
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227866",
                "tracking" => "1523235522",
                "so_no" => 61384
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23271140",
                "tracking" => "5277211921",
                "so_no" => 61538
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23227880",
                "tracking" => "6626562709",
                "so_no" => 61343
            ],
            [
                "Date" => "18/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23227872",
                "tracking" => "3322337139",
                "so_no" => 61428
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 296,
                "load_no" => "29681091",
                "tracking" => "0008-8962528-3806",
                "so_no" => 15469
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 231,
                "load_no" => "29681091",
                "tracking" => "0008-8962528-3806",
                "so_no" => 15469
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA43R-G",
                "qty" => 18,
                "load_no" => "150798221",
                "tracking" => "214123486",
                "so_no" => 15557
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E1AA32N-G",
                "qty" => 81,
                "load_no" => "150798221",
                "tracking" => "214123486",
                "so_no" => 15557
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA50R-G",
                "qty" => 49,
                "load_no" => "150798221",
                "tracking" => "214123486",
                "so_no" => 15557
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA43R-G",
                "qty" => 63,
                "load_no" => "150798221",
                "tracking" => "214123479",
                "so_no" => 15555
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E4AA50R-G",
                "qty" => 14,
                "load_no" => "150798221",
                "tracking" => "214123479",
                "so_no" => 15555
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E1AA32N-G",
                "qty" => 216,
                "load_no" => "150798221",
                "tracking" => "214123479",
                "so_no" => 15555
            ],
            [
                "Date" => "18/10/2022",
                "sku" => "E1AA24N-G",
                "qty" => 128,
                "load_no" => "150798221",
                "tracking" => "214123479",
                "so_no" => 15555
            ],
            [
                "Date" => "19/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23271134",
                "tracking" => "2772117098",
                "so_no" => 61558
            ],
            [
                "Date" => "19/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271135",
                "tracking" => "2772117099",
                "so_no" => 61554
            ],
            [
                "Date" => "19/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23227881",
                "tracking" => "8626373055",
                "so_no" => 61296
            ],
            [
                "Date" => "19/10/2022",
                "sku" => 100097810,
                "qty" => 101,
                "load_no" => "63393546",
                "tracking" => "6169234443",
                "so_no" => 59996
            ],
            [
                "Date" => "19/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63393546",
                "tracking" => "2222556643",
                "so_no" => 61556
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E1AA24R-G",
                "qty" => 80,
                "load_no" => "HNRY900271762",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E4AA55R-G",
                "qty" => 60,
                "load_no" => "HNRY900271762",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E4AA43R-G",
                "qty" => 173,
                "load_no" => "HNRY900271762",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E1AA32N-G",
                "qty" => 164,
                "load_no" => "HNRY900271762",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E2AA40R-G",
                "qty" => 16,
                "load_no" => "HNRY900271766",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E1AA24N-G",
                "qty" => 175,
                "load_no" => "HNRY900271766",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "20/10/2022",
                "sku" => "E1AA32R-G",
                "qty" => 100,
                "load_no" => "HNRY900271766",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "21/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23271157",
                "tracking" => "9472616703",
                "so_no" => 61509
            ],
            [
                "Date" => "21/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271127",
                "tracking" => "1376702587",
                "so_no" => 61471
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E2AA40R-G",
                "qty" => 64,
                "load_no" => "6915944263",
                "tracking" => "BM704108",
                "so_no" => 15552
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 151,
                "load_no" => "29681081",
                "tracking" => "0008-8962528-0553",
                "so_no" => 15449
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271154",
                "tracking" => "8626373122",
                "so_no" => 61502
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271152",
                "tracking" => "7472367159",
                "so_no" => 61475
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E1AA32R-T",
                "qty" => 39,
                "load_no" => "29681088",
                "tracking" => "0008-8962528-3801",
                "so_no" => 15513
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 13,
                "load_no" => "29681088",
                "tracking" => "0008-8962528-3801",
                "so_no" => 15513
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 66,
                "load_no" => "29681088",
                "tracking" => "0008-8962528-3801",
                "so_no" => 15513
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA55R-T",
                "qty" => 194,
                "load_no" => "29681088",
                "tracking" => "0008-8962528-3801",
                "so_no" => 15513
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23271143",
                "tracking" => "5622786519",
                "so_no" => 61518
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271139",
                "tracking" => "4071597387",
                "so_no" => 61492
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA50R-G",
                "qty" => 136,
                "load_no" => "HNRY900271288",
                "tracking" => "5300326",
                "so_no" => 15526
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA50R-G",
                "qty" => 136,
                "load_no" => "HNRY900271288",
                "tracking" => "5300324",
                "so_no" => 15530
            ],
            [
                "Date" => "24/10/2022",
                "sku" => "E4AA43R-T",
                "qty" => 24,
                "load_no" => "29813875",
                "tracking" => "0008-8962528-3802",
                "so_no" => 15493
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271155",
                "tracking" => "8827021954",
                "so_no" => 61552
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271151",
                "tracking" => "6972706541",
                "so_no" => 61451
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271150",
                "tracking" => "6772666695",
                "so_no" => 61472
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271149",
                "tracking" => "6772666692",
                "so_no" => 61494
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23227882",
                "tracking" => "9472616646",
                "so_no" => 61389
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271153",
                "tracking" => "7826812344",
                "so_no" => 61469
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271136",
                "tracking" => "2773235802",
                "so_no" => 61453
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271138",
                "tracking" => "3322337205",
                "so_no" => 61460
            ],
            [
                "Date" => "24/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271159",
                "tracking" => "9872656580",
                "so_no" => 61501
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271147",
                "tracking" => "5972506891",
                "so_no" => 61478
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23382237",
                "tracking" => "9422616630",
                "so_no" => 61685
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63475172",
                "tracking" => "8626373201",
                "so_no" => 61704
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63475172",
                "tracking" => "2176383108",
                "so_no" => 61714
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63475132",
                "tracking" => "3822956067",
                "so_no" => 61541
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63475132",
                "tracking" => "4322726243",
                "so_no" => 61723
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012587,
                "qty" => 252,
                "load_no" => "23271131",
                "tracking" => "2472506854",
                "so_no" => 61515
            ],
            [
                "Date" => "25/10/2022",
                "sku" => 100012588,
                "qty" => 216,
                "load_no" => "23271148",
                "tracking" => "6626562770",
                "so_no" => 61477
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63539822",
                "tracking" => "6626562856",
                "so_no" => 61733
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63539822",
                "tracking" => "5476862283",
                "so_no" => 61726
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63569678",
                "tracking" => "1376702670",
                "so_no" => 61662
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63569678",
                "tracking" => "9872437069",
                "so_no" => 61707
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63269601",
                "tracking" => "4576812279",
                "so_no" => 61488
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63269601",
                "tracking" => "5826243314",
                "so_no" => 61454
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23271145",
                "tracking" => "5676492811",
                "so_no" => 61457
            ],
            [
                "Date" => "26/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23382233",
                "tracking" => "2222546492",
                "so_no" => 61737
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 50,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0551",
                "so_no" => 15609
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 115,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0556",
                "so_no" => 15637
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 68,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0557",
                "so_no" => 15617
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 111,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0559",
                "so_no" => 15634
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 55,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0587",
                "so_no" => 15630
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 110,
                "load_no" => "29840551",
                "tracking" => "0008-8025795-0594",
                "so_no" => 15611
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 160,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-0578",
                "so_no" => 15640
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 175,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-0580",
                "so_no" => 15606
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 19,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-0588",
                "so_no" => 15648
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 50,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-0590",
                "so_no" => 15646
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 40,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-3801",
                "so_no" => 15608
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 75,
                "load_no" => "29840554",
                "tracking" => "0008-8025795-3803",
                "so_no" => 15616
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 50,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-0555",
                "so_no" => 15613
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 55,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-0558",
                "so_no" => 15619
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 40,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-0593",
                "so_no" => 15664
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 50,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-0553",
                "so_no" => 15666
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 110,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-3806",
                "so_no" => 15676
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 50,
                "load_no" => "29840552",
                "tracking" => "0008-8025795-0554",
                "so_no" => 15684
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 160,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-0560",
                "so_no" => 15615
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 44,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-0579",
                "so_no" => 15655
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 38,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-0589",
                "so_no" => 15633
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 84,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-3802",
                "so_no" => 15644
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 33,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-3804",
                "so_no" => 15653
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 150,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-3808",
                "so_no" => 15610
            ],
            [
                "Date" => "27/10/2022",
                "sku" => "E4AA50R-T",
                "qty" => 12,
                "load_no" => "29840553",
                "tracking" => "0008-8025795-3811",
                "so_no" => 15643
            ],
            [
                "Date" => "27/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23382234",
                "tracking" => "4772776264",
                "so_no" => 61771
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 26,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-0553",
                "so_no" => 15614
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 19,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-0553",
                "so_no" => 15614
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 216,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-0588",
                "so_no" => 15662
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 29,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-0588",
                "so_no" => 15662
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 132,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-3806",
                "so_no" => 15679
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 77,
                "load_no" => "29851501",
                "tracking" => "0008-4629265-3806",
                "so_no" => 15679
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 81,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0556",
                "so_no" => 15680
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 50,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0556",
                "so_no" => 15680
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 46,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0557",
                "so_no" => 15641
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 128,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0560",
                "so_no" => 15663
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 130,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0560",
                "so_no" => 15663
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 63,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0579",
                "so_no" => 15683
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 11,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0579",
                "so_no" => 15683
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 130,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0587",
                "so_no" => 15673
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 153,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0589",
                "so_no" => 15621
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 4,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0589",
                "so_no" => 15621
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 83,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0594",
                "so_no" => 15656
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 95,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-0594",
                "so_no" => 15656
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 50,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-3802",
                "so_no" => 15682
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 96,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-3802",
                "so_no" => 15682
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 139,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-3811",
                "so_no" => 15651
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 41,
                "load_no" => "29851822",
                "tracking" => "0008-4629265-3857",
                "so_no" => 15636
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 3,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0551",
                "so_no" => 15685
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 20,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0551",
                "so_no" => 15685
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 35,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0554",
                "so_no" => 15605
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 126,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0555",
                "so_no" => 15607
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 74,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0555",
                "so_no" => 15607
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 15,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0558",
                "so_no" => 15660
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 53,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0558",
                "so_no" => 15660
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 34,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0559",
                "so_no" => 15638
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 69,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0559",
                "so_no" => 15638
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 69,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0578",
                "so_no" => 15659
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 26,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0578",
                "so_no" => 15659
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 26,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0580",
                "so_no" => 15667
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 93,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0580",
                "so_no" => 15667
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 33,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0590",
                "so_no" => 15602
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 40,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0590",
                "so_no" => 15602
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 11,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0593",
                "so_no" => 15645
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 124,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-0593",
                "so_no" => 15645
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 26,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-3801",
                "so_no" => 15681
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 56,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-3801",
                "so_no" => 15681
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 17,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-3865",
                "so_no" => 15669
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "E2AA40R-T",
                "qty" => 29,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-3865",
                "so_no" => 15669
            ],
            [
                "Date" => "28/10/2022",
                "sku" => "ELEFT2416",
                "qty" => 61,
                "load_no" => "29851821",
                "tracking" => "0008-4629265-3803",
                "so_no" => 15631
            ],
            [
                "Date" => "31/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63624863",
                "tracking" => "7472367254",
                "so_no" => 61775
            ],
            [
                "Date" => "31/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63602088",
                "tracking" => "5972506976",
                "so_no" => 61701
            ],
            [
                "Date" => "31/10/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63602088",
                "tracking" => "3272566675",
                "so_no" => 61768
            ],
            [
                "Date" => "31/10/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23382235",
                "tracking" => "5676492893",
                "so_no" => 61670
            ],
            [
                "Date" => "01/11/2022",
                "sku" => 100012590,
                "qty" => 1200,
                "load_no" => "63651404",
                "tracking" => "407159470",
                "so_no" => 61717
            ],
            [
                "Date" => "01/11/2022",
                "sku" => 110012590,
                "qty" => 1200,
                "load_no" => "63651404",
                "tracking" => "597245901",
                "so_no" => 61769
            ],
            [
                "Date" => "01/11/2022",
                "sku" => 100068372,
                "qty" => 810,
                "load_no" => "23382236",
                "tracking" => "9026742639",
                "so_no" => 61681
            ],
            [
                "Date" => "02/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 112,
                "load_no" => "151402777",
                "tracking" => "214162108",
                "so_no" => 15763
            ],
            [
                "Date" => "02/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "6916258194",
                "tracking" => "5302267",
                "so_no" => 15710
            ],
            [
                "Date" => "02/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "6916258212",
                "tracking" => "5302268",
                "so_no" => 15712
            ],
            [
                "Date" => "02/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "6916258176",
                "tracking" => "5302266",
                "so_no" => 15707
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA32R-G",
                "qty" => 432,
                "load_no" => "HNRY900274863",
                "tracking" => "742214",
                "so_no" => 15272
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "HNRY900274862",
                "tracking" => "5302264",
                "so_no" => 15700
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "HNRY900274862",
                "tracking" => "5302265",
                "so_no" => 15702
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 72,
                "load_no" => "HNRY900274862",
                "tracking" => "5302291",
                "so_no" => 15705
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA40R-G",
                "qty" => 480,
                "load_no" => "HNRY900274866",
                "tracking" => "742214",
                "so_no" => 15273
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E1AA24N-G",
                "qty" => 48,
                "load_no" => "151405882",
                "tracking" => "214162113",
                "so_no" => 15767
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 90,
                "load_no" => "151405882",
                "tracking" => "214162113",
                "so_no" => 15767
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E1AA32N-G",
                "qty" => 99,
                "load_no" => "151405882",
                "tracking" => "214162113",
                "so_no" => 15767
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA43R-G",
                "qty" => 81,
                "load_no" => "151405882",
                "tracking" => "214162113",
                "so_no" => 15767
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E1AA24N-G",
                "qty" => 208,
                "load_no" => "151405457",
                "tracking" => "214162065",
                "so_no" => 15766
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA65R-G",
                "qty" => 50,
                "load_no" => "151405457",
                "tracking" => "214162065",
                "so_no" => 15766
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E4AA43R-G",
                "qty" => 270,
                "load_no" => "151405457",
                "tracking" => "214162065",
                "so_no" => 15766
            ],
            [
                "Date" => "04/11/2022",
                "sku" => "E1AA32N-G",
                "qty" => 198,
                "load_no" => "151405457",
                "tracking" => "214162065",
                "so_no" => 15766
            ]
        ];

        $orderinfos = [];
        foreach($rawdata as $item) {
            $tracking = $item["tracking"];
            if (!isset($orderinfos[$tracking])){
                $orderinfos[$tracking] = [
                    "load_no" => $item["load_no"],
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

                    // tracking=po number
                    // 一个tracking一个订单，如果有多行是相同tracking，则一行一个箱子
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
