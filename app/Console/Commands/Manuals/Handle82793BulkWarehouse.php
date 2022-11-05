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

        $entries = [
            [
                "tracking" => "EITU9002501",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9546696",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4049869",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8214080",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8454424",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9836720",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "OCGU8028069",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1597091",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7510717",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU9086246",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TRHU8324772",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8329206",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8798677",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5549476",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8770026",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5093284",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1592171",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGBU9776080",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6056094",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "BEAU5173217",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9802442",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "FDCU0150700",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5720825",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3734723",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TCNU5494560",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1498885",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9833612",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "EITU1055608",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TEMU8964586",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "MAGU5413927",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU6919025",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4417554",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "EITU1549621",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6581240",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4270946",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "EITU1985055",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9553099",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9383367",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TCLU8898065",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7972839",
                "boxes" => [
                    [
                        "qty" => 360,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "MAGU5640514",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1573206",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU9241246",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5711090",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9469938",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1262652",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU6089860",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CSNU8066160",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MAGU5408469",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "OOLU8982160",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1815193",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU9308571",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2589045",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4654837",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "OOCU8466974",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9082294",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1252736",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCKU7200402",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "LYGU4088184",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4869378",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4851403",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4850813",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4844132",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4803154",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "LYGU4088245",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4965664",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4802142",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TFLU4993012",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4020206",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "OCGU8039206",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9846110",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6272017",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9222399",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9768076",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU9081600",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TGBU8035816",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8342445",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9865698",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9142334",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGHU6967269",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8809215",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5721267",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9651876",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9496949",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8486144",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5729776",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9410478",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6175866",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5163400",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9383408",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4556729",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9438053",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1892944",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "BSIU8111944",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9823183",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4133970",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "DFSU7083103",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4419109",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5794302",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4441308",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1903870",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8436760",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EISU9463140",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4092526",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9352242",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "GLDU9368139",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EISU9070781",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU5395055",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6943809",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1714921",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EITU9180606",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5958366",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9561514",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EITU1958240",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6309034",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3863844",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8406112",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EISU8256236",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4938216",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EISU9392155",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EITU1494112",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5072635",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EITU9078786",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TGBU9795238",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9266479",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8399234",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6581799",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6114974",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EISU9250119",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EISU8321500",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "TGBU9916047",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => 100012587
                    ]
                ]
            ],
            [
                "tracking" => "EISU9361257",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6043417",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TCLU6477004",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EITU1653256",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EISU9371912",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "BSIU9508659",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4875717",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGBU7750240",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6581865",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5033855",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6810096",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4864857",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EITU1359961",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "FFAU1189118",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "FBLU0069490",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3853002",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "EISU8357503",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6616542",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EISU8502140",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9214282",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "EITU1620925",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6596931",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8511186",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9319600",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6243301",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4384724",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3813910",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5611700",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "EITU9413159",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1163011",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8223482",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4302876",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "YMMU6147784",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "EITU1223419",
                "boxes" => [
                    [
                        "qty" => 831,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9600523",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "OCGU8094986",
                "boxes" => [
                    [
                        "qty" => 831,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9446867",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TGBU7885142",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "SKIU9092710",
                "boxes" => [
                    [
                        "qty" => 1345,
                        "sku" => "E1AA32N-G"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9899271",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "TCLU8899204",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "FCIU7521130",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "SEGU5487800",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU4182779",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU7709009",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU8792928",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU4071369",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGHU6825412",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4849625",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8232582",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => 100012586
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3950960",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5873228",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8237898",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2181109",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCLU7923693",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9683446",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9183899",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8288919",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9162614",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "GCXU5336665",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4565690",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9062476",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5737703",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9105238",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5655648",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6144588",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5741299",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8237207",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5765829",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU6096160",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4156071",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8287065",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1748407",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5847759",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3831739",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9730342",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU6774662",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8262257",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8242728",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU9318634",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU6648254",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9475410",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1668981",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4365787",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5796326",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2138397",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU8566138",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4034010",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU5367551",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4868672",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2139840",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EITU1787091",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "BMOU5267007",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4135783",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MAGU5390441",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1365780",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU8312520",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4008670",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGSU9189890",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9959130",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9858420",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => 100012589
                    ]
                ]
            ],
            [
                "tracking" => "IMTU9080791",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "BEAU5172761",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9614234",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7505109",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU8546507",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5204639",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8280630",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2856780",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1684391",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1855597",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1221817",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9303728",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1410852",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4536431",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1978143",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9459544",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9862605",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6136026",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FCIU7502530",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9147320",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6249845",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9355350",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => 100012589
                    ]
                ]
            ],
            [
                "tracking" => "TRHU8369000",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8421415",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2067056",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1489585",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => 100012589
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5505191",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9107134",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9377940",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU9335710",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6176230",
                "boxes" => [
                    [
                        "qty" => 1355,
                        "sku" => "E1AA32N-G"
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9208490",
                "boxes" => [
                    [
                        "qty" => 1084,
                        "sku" => "E1AA24N-G"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4293650",
                "boxes" => [
                    [
                        "qty" => 1350,
                        "sku" => "E1AA32N-G"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9178300",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "FFAU2146960",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "BSIU9487279",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6738514",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8214623",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9685217",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9304286",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1307839",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "GCXU5323945",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCNU4679277",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "CAIU9783110",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9015573",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1697300",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8509430",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9185991",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU7777460",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU9119118",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "OCGU8076914",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4626901",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU9084500",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1493950",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU8569501",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7992054",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4005670",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2856584",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9209735",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6307875",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9221350",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8788257",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4025066",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9262961",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9869195",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "DFSU7062230",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8342785",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9472309",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5756088",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9298977",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9379834",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5391822",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "MRKU3983350",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCKU7634775",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "MRSU3841810",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "MRSU4287087",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2565172",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "HASU4494947",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "GESU6009611",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "PONU7842979",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU5565577",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "FDCU0388690",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU5955425",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TLLU5439820",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "ONEU0102396",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4480055",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "NYKU4928922",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "SEGU6749607",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TEMU7062817",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "TCNU7235701",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "UETU5837075",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5390370",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6766909",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2318172",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100012585
                    ]
                ]
            ],
            [
                "tracking" => "FFAU1306750",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCLU9650094",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9189285",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "EISU9210693",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "OOCU7384320",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FFAU3476689",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CCLU7943986",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4708930",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "BEAU5784520",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCKU7812239",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CCLU7467935",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGHU6526242",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5355337",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CSLU6288411",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU9451561",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9350830",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5147312",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCLU7983814",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6110931",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6104889",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "CAIU7076294",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4142946",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9250852",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9792494",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1340009",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FCIU9347027",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1333484",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU9301056",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6218654",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1880922",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU9310042",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1597846",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6409162",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1900150",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EISU8278410",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4594903",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6279541",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8886510",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => 100012590
                    ]
                ]
            ],
            [
                "tracking" => "BMOU5796103",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1451086",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1835501",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1161770",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8383407",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5826695",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU8241895",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8950809",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU7078480",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8628346",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1123641",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU7282909",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGHU6833336",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8374806",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8536173",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4569759",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU9164919",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU9397356",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5147837",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9724479",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9191596",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3741358",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5686695",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1070351",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TEMU8895931",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9202746",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2417473",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8594890",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9786779",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGSU9017485",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6135734",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9530278",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "FCIU7065169",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6746477",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1317499",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCLU6315301",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9349470",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1270046",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5090198",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGSU9044238",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1832694",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4520921",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9209460",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1296436",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1295384",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU7096554",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9290389",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU8092569",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1322920",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1982077",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TCNU3849492",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5768941",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "GAOU6151047",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9599896",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6277981",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2136054",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "IMTU9077587",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8203233",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6307371",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU5008433",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5712250",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGCU5147190",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU9099135",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "IMTU9088869",
                "boxes" => [
                    [
                        "qty" => 758,
                        "sku" => 100068372
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9840869",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5757824",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4876963",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9546459",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EISU9472590",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "BMOU5455128",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1094590",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8393490",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8766849",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU5420825",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1874241",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9393030",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4006322",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1421728",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1484074",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1409126",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "MRKU4835845",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MRSU3930244",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MRKU5866455",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU5479838",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TRHU4390924",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRKU2167367",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "UESU4676959",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU5573260",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MVIU0017354",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRKU3144690",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU3789619",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MSKU1640142",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MRKU5095851",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MRSU4290218",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU5867114",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MSKU8823356",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRKU5672681",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU6301409",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6896929",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU5612617",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU8221874",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "SUDU8539894",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRKU5619645",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU3886922",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "MRSU5925669",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1682151",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "BEAU5191782",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EITU1361866",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4056494",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6049246",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EISU8557353",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TXGU6071864",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TEMU8958752",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => 100012588
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4003533",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9053426",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "BSIU9505726",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6059563",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EISU8520694",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "FSCU8638270",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8345505",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5848862",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6065730",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9608099",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9379218",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-G"
                    ]
                ]
            ],
            [
                "tracking" => "DRYU9257625",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7697188",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-G"
                    ]
                ]
            ],
            [
                "tracking" => "FBLU0024366",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU4139686",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1605957",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "GCXU5335967",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1495021",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU6772757",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGSU9195424",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-G"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4985545",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "MAGU5387392",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8217474",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1829290",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6098081",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9731955",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1802853",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1940425",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "EITU1267340",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6735298",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TLLU5926080",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "HMCU9208490",
                "boxes" => [
                    [
                        "qty" => 1166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "TCLU8892874",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1270534",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "ELEFT2416"
                    ]
                ]
            ],
            [
                "tracking" => "MSKU1655754",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "DFSU7081055",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU6789472",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU9893339",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU8816681",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "FCIU7539355",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BSIU9467740",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4561162",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4408087",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU9948260",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9386140",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5010171",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1278448",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TRHU5762857",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU5895230",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCLU9140629",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8203603",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU8203780",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5741180",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "EMCU8221854",
                "boxes" => [
                    [
                        "qty" => 190,
                        "sku" => "E4SW7019RKU"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6411344",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU6901568",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "FCIU7518814",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1214187",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "GAOU6678193",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6542550",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU6135293",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9235930",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCLU7925485",
                "boxes" => [
                    [
                        "qty" => 164,
                        "sku" => "E4FAA75R-G"
                    ]
                ]
            ],
            [
                "tracking" => "BSIU8032249",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EISU9256185",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EISU9314867",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1271063",
                "boxes" => [
                    [
                        "qty" => 375,
                        "sku" => "E4AA55R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9651963",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9404834",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => "E4AA50R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TLLU7686795",
                "boxes" => [
                    [
                        "qty" => 1350,
                        "sku" => "E1AA32N-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU9435841",
                "boxes" => [
                    [
                        "qty" => 2166,
                        "sku" => "E1AA24N-G"
                    ]
                ]
            ],
            [
                "tracking" => "BEAU4455366",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4984908",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-G"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4901020",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "FBLU0068404",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU4270890",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1005269",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TEMU7415909",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => 100097810
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9270782",
                "boxes" => [
                    [
                        "qty" => 2048,
                        "sku" => "E1AA24R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCKU6465726",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU1826034",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TCNU7636469",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1272429",
                "boxes" => [
                    [
                        "qty" => 498,
                        "sku" => 100097811
                    ]
                ]
            ],
            [
                "tracking" => "TCNU2131324",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-G"
                    ]
                ]
            ],
            [
                "tracking" => "SMCU1196183",
                "boxes" => [
                    [
                        "qty" => 1315,
                        "sku" => "E1AA32R-T"
                    ]
                ]
            ],
            [
                "tracking" => "SMCU1098280",
                "boxes" => [
                    [
                        "qty" => 704,
                        "sku" => "E4AA43R-T"
                    ]
                ]
            ],
            [
                "tracking" => "BMOU4964440",
                "boxes" => [
                    [
                        "qty" => 811,
                        "sku" => "E2AA40R-T"
                    ]
                ]
            ],
            [
                "tracking" => "TXGU5702707",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => "E4AA65R-G"
                    ]
                ]
            ],
            [
                "tracking" => "CAAU5481720",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => "E4AA65R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EGHU9718516",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => "E4AA65R-G"
                    ]
                ]
            ],
            [
                "tracking" => "EITU1263216",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => "E4AA65R-G"
                    ]
                ]
            ],
            [
                "tracking" => "TGBU5810530",
                "boxes" => [
                    [
                        "qty" => 244,
                        "sku" => "E4AA65R-G"
                    ]
                ]
            ],
            [
                "tracking" => "GAOU6238321",
                "boxes" => [
                    [
                        "qty" => 1950,
                        "sku" => "E1AC19N-W"
                    ],
                    [
                        "qty" => 604,
                        "sku" => "E1AA32N-G"
                    ]
                ]
            ],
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
        ];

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
