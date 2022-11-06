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
                "tracking" => "BEAU5173217",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "CAAU5720825",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "CSNU8066160",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "DRYU9546696",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "DRYU9553099",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU8329206",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU8454424",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EGHU9383367",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "EGHU9469938",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9802442",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EGHU9833612",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9836720",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9241246",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9308571",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1055608",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1252736",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1262652",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1498885",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EITU1549621",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1573206",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1592171",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EITU1597091",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EITU1815193",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1985055",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9002501",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9086246",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EMCU8214080",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8770026",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EMCU8798677",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "FDCU0150700",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "HMCU9082294",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MAGU5408469",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MAGU5413927",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "MAGU5640514",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "OCGU8028069",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "OOCU8466974",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "OOLU8982160",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU7200402",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCLU8898065",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "TCNU2589045",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU3734723",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TCNU5494560",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU6089860",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU8964586",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4049869",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TGBU4270946",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "TGBU4417554",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "TGBU9776080",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGCU5093284",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU7510717",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU7972839",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "TRHU4654837",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5711090",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU6919025",
                "sku" => "100012586",
                "qty" => 360
            ],
            [
                "tracking" => "TRHU8324772",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TXGU5549476",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU6056094",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TXGU6581240",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "LYGU4088184",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "LYGU4088245",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TFLU4802142",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TFLU4803154",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TFLU4844132",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TFLU4850813",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TFLU4851403",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TFLU4869378",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TFLU4965664",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TFLU4993012",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4020206",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU8342445",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9222399",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9768076",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9081600",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9846110",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9865698",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "OCGU8039206",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6272017",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU8035816",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5721267",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "DRYU9496949",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EGHU9651876",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EITU9142334",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EMCU8809215",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TGHU6967269",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EGHU8486144",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EGHU9410478",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EITU9383408",
                "sku" => "100012586",
                "qty" => 375
            ],
            [
                "tracking" => "TEMU6175866",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "TGCU5163400",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU5729776",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "BMOU5395055",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "BSIU8111944",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "DFSU7083103",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "DRYU9438053",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EGHU8436760",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EGHU9352242",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EISU9070781",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EISU9463140",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EITU1892944",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EITU1903870",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EMCU9823183",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "GLDU9368139",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "TGBU4419109",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TGBU4441308",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TGBU4556729",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "TGBU6943809",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "TLLU4092526",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "TLLU4133970",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TXGU5794302",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "BMOU4864857",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "BMOU4875717",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "BSIU9508659",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "CAAU5072635",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "DRYU9266479",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8406112",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9561514",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8256236",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8321500",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8357503",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EISU9250119",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EISU9361257",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EISU9371912",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EISU9392155",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1359961",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EITU1494112",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1653256",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "EITU1714921",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1958240",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9078786",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9180606",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8399234",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "FBLU0069490",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "FFAU1189118",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TCKU6043417",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TCKU6114974",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TCLU6477004",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TCNU3853002",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TCNU3863844",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU6309034",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU6581799",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU6581865",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TGBU7750240",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TGBU9795238",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU9916047",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TRHU4938216",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TRHU5033855",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TXGU5958366",
                "sku" => "100012587",
                "qty" => 244
            ],
            [
                "tracking" => "TXGU6810096",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "BEAU4302876",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "BEAU4384724",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5873228",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9683446",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "DRYU9899271",
                "sku" => "ELEFT2416",
                "qty" => 2166
            ],
            [
                "tracking" => "EGHU8232582",
                "sku" => "100012586",
                "qty" => 375
            ],
            [
                "tracking" => "EGHU8237898",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8511186",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9183899",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9600523",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8502140",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1163011",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1223419",
                "sku" => "E2AA40R-T",
                "qty" => 831
            ],
            [
                "tracking" => "EITU1620925",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9062476",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "EITU9105238",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9413159",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9446867",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8223482",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8237207",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EMCU8287065",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EMCU8288919",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "FCIU7521130",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "FCIU9319600",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "GCXU5336665",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "HMCU9162614",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "HMCU9214282",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "OCGU8094986",
                "sku" => "E2AA40R-T",
                "qty" => 831
            ],
            [
                "tracking" => "SEGU5487800",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "SKIU9092710",
                "sku" => "E1AA32N-G",
                "qty" => 1345
            ],
            [
                "tracking" => "TCLU7923693",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCLU8899204",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "TCNU2181109",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU3813910",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "TCNU3950960",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU4071369",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU4182779",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU6096160",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TEMU6243301",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU7709009",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU8792928",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU6144588",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TGBU6596931",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU7885142",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "TGHU6825412",
                "sku" => "100012586",
                "qty" => 375
            ],
            [
                "tracking" => "TLLU4156071",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TLLU4849625",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU4565690",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU5655648",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TXGU5611700",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5737703",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "TXGU5741299",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TXGU5765829",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TXGU6616542",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "YMMU6147784",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "BEAU4365787",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BEAU4536431",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BEAU5172761",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU5267007",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5204639",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5505191",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "DRYU9178300",
                "sku" => "ELEFT2416",
                "qty" => 2166
            ],
            [
                "tracking" => "DRYU9862605",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EGHU8421415",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9147320",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EGHU9355350",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9377940",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9459544",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EGHU9614234",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9730342",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9858420",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGSU9189890",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8312520",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8546507",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9335710",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1221817",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1365780",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1410852",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1489585",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1668981",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EITU1684391",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1748407",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1787091",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EITU1855597",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1978143",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU9318634",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8242728",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8262257",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8280630",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9475410",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "FCIU7502530",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "FCIU9303728",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "FCIU9959130",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "FFAU2146960",
                "sku" => "ELEFT2416",
                "qty" => 2166
            ],
            [
                "tracking" => "HMCU9107134",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "HMCU9208490",
                "sku" => "E1AA24N-G",
                "qty" => 1084
            ],
            [
                "tracking" => "IMTU9080791",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MAGU5390441",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU2067056",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU2138397",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TCNU2139840",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TCNU2856780",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "TCNU3831739",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TCNU6648254",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6136026",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6176230",
                "sku" => "E1AA32N-G",
                "qty" => 1355
            ],
            [
                "tracking" => "TEMU6249845",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TGBU4008670",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU4034010",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TLLU4135783",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU4293650",
                "sku" => "E1AA32N-G",
                "qty" => 1350
            ],
            [
                "tracking" => "TLLU4868672",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU5367551",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TLLU7505109",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5847759",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "TRHU6774662",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "TRHU8369000",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU8566138",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5796326",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BSIU9487279",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "CAIU9783110",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "DFSU7062230",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "DRYU9379834",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU8342785",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU8509430",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9209735",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9221350",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9262961",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9304286",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9472309",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9685217",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9869195",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1307839",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1493950",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1697300",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9084500",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9119118",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8214623",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8788257",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FCIU9185991",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FCIU9298977",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "GCXU5323945",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "HMCU9015573",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "OCGU8076914",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU2856584",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU4679277",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU4005670",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU6307875",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU4025066",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU7992054",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU4626901",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU7777460",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU8569501",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TXGU5756088",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TXGU6738514",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "BEAU4480055",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "BEAU5784520",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU4569759",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU5008433",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "BMOU5455128",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU5796103",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5391822",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "CAAU5712250",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "CAIU7076294",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "CCLU7467935",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CCLU7943986",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "CSLU6288411",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "DRYU9202746",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "DRYU9250852",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU8393490",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9189285",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EGHU9191596",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9349470",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9350830",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9393030",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9530278",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9546459",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9724479",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9786779",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9792494",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGSU9017485",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EGSU9044238",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8241895",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8278410",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EISU9210693",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EISU9451561",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9472590",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1070351",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1094590",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1123641",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1161770",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1270046",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1295384",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1296436",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1317499",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1322920",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1333484",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1340009",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1409126",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1421728",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1451086",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1484074",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1597846",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1832694",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1835501",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1874241",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1880922",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1900150",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EITU1982077",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9099135",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9164919",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9290389",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9301056",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9310042",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9397356",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8203233",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8374806",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8383407",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8536173",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8594890",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8628346",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8766849",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8886510",
                "sku" => "100012590",
                "qty" => 2048
            ],
            [
                "tracking" => "EMCU8950809",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9599896",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9840869",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FCIU7065169",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "FCIU9347027",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FDCU0388690",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FFAU1306750",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "FFAU3476689",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "GAOU6151047",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "GESU6009611",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "HASU4494947",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "HMCU9209460",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "IMTU9077587",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "IMTU9088869",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "MRKU2167367",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "MRKU3144690",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRKU3983350",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "MRKU4835845",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "MRKU5095851",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "MRKU5619645",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRKU5672681",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRKU5866455",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU3789619",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU3841810",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "MRSU3886922",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU3930244",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU4287087",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "MRSU4290218",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU5573260",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU5612617",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU5867114",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU5925669",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "MRSU6301409",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MSKU1640142",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "MSKU8823356",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "MVIU0017354",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "NYKU4928922",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "ONEU0102396",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "OOCU7384320",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "PONU7842979",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "SEGU6749607",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "SUDU8539894",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU6104889",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU6896929",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU7634775",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TCKU7812239",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCLU6315301",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCLU7983814",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCLU9650094",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU2136054",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU2318172",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU2417473",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU2565172",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TCNU3741358",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU3849492",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU5479838",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU5565577",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU7235701",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TEMU6135734",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6218654",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TEMU6279541",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TEMU6409162",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TEMU7062817",
                "sku" => "100012585",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU8895931",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4520921",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4594903",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TGBU4708930",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU5955425",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU6110931",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU6277981",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6307371",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU6746477",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6766909",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU7078480",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU7282909",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGCU5090198",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGCU5147190",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGCU5147312",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGCU5147837",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TGHU6526242",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGHU6833336",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU4006322",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU4142946",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU5420825",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU5439820",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU8221874",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU4390924",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU4876963",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU5355337",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5390370",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU5757824",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TRHU5826695",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU7096554",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU8092569",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5686695",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5768941",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "UESU4676959",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "UETU5837075",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "BEAU5191782",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EITU1361866",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1682151",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "TCKU6049246",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU4056494",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8557353",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TEMU8958752",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "TXGU6071864",
                "sku" => "100012588",
                "qty" => 190
            ],
            [
                "tracking" => "BMOU4985545",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "BSIU9505726",
                "sku" => "E1AA32R-G",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9257625",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8345505",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9053426",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9608099",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "EGSU9195424",
                "sku" => "E4AA43R-G",
                "qty" => 704
            ],
            [
                "tracking" => "EISU8520694",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1495021",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1605957",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9379218",
                "sku" => "E2AA40R-G",
                "qty" => 811
            ],
            [
                "tracking" => "EMCU8217474",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "FBLU0024366",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "FSCU8638270",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "GCXU5335967",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "MAGU5387392",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU6059563",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU6065730",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4003533",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU4139686",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU7697188",
                "sku" => "E4AA55R-G",
                "qty" => 375
            ],
            [
                "tracking" => "TRHU6772757",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5848862",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1267340",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1802853",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1829290",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1940425",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU9731955",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6098081",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6735298",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU5926080",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1270534",
                "sku" => "ELEFT2416",
                "qty" => 2166
            ],
            [
                "tracking" => "HMCU9208490",
                "sku" => "ELEFT2416",
                "qty" => 1166
            ],
            [
                "tracking" => "TCLU8892874",
                "sku" => "ELEFT2416",
                "qty" => 2166
            ],
            [
                "tracking" => "MSKU1655754",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "BEAU4408087",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "BEAU4561162",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "BSIU8032249",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "BSIU9467740",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "DFSU7081055",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU8203603",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EGHU8203780",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EGHU9235930",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EISU9256185",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU9314867",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1214187",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1271063",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EITU1278448",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9386140",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8221854",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EMCU9893339",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "FCIU7518814",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "FCIU7539355",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "GAOU6678193",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TCKU6542550",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TCLU7925485",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "TCLU9140629",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TEMU6135293",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6411344",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU8816681",
                "sku" => "E4FAA75R-G",
                "qty" => 164
            ],
            [
                "tracking" => "TGBU6901568",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TGBU9948260",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU5895230",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU5010171",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5762857",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "TRHU6789472",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5741180",
                "sku" => "E4SW7019RKU",
                "qty" => 190
            ],
            [
                "tracking" => "EGHU9651963",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "BEAU4455366",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "BMOU4901020",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "BMOU4984908",
                "sku" => "E4AA43R-G",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9404834",
                "sku" => "E4AA50R-G",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1005269",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "EITU9435841",
                "sku" => "E1AA24N-G",
                "qty" => 2166
            ],
            [
                "tracking" => "FBLU0068404",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TGBU4270890",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TLLU7686795",
                "sku" => "E1AA32N-G",
                "qty" => 1350
            ],
            [
                "tracking" => "TEMU7415909",
                "sku" => "100097810",
                "qty" => 811
            ],
            [
                "tracking" => "EGHU9270782",
                "sku" => "E1AA24R-G",
                "qty" => 2048
            ],
            [
                "tracking" => "TCKU6465726",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "TCNU1826034",
                "sku" => "E2AA40R-G",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU7636469",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1272429",
                "sku" => "100097811",
                "qty" => 498
            ],
            [
                "tracking" => "SMCU1098280",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "SMCU1196183",
                "sku" => "E1AA32R-T",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU2131324",
                "sku" => "E4AA43R-G",
                "qty" => 704
            ],
            [
                "tracking" => "BMOU4964440",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "CAAU5481720",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8297599",
                "sku" => "E1AA24N-G",
                "qty" => 1000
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
                "tracking" => "GAOU6238321",
                "sku" => "E1AA32N-G",
                "qty" => 604
            ],
            [
                "tracking" => "GAOU6238321",
                "sku" => "E1AC19N-W",
                "qty" => 1950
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
                "tracking" => "EGLV142202214543",
                "sku" => "E1AA32N-G",
                "qty" => 700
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
                "tracking" => "EITU1050740",
                "sku" => "E4AA55R-T",
                "qty" => 375
            ],
            [
                "tracking" => "EITU1553895",
                "sku" => "E4AA55R-T",
                "qty" => 375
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
                "tracking" => "FCIU7500332",
                "sku" => "E4AA55R-T",
                "qty" => 375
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
                "tracking" => "TEMU6399974",
                "sku" => "E1AA24N-G",
                "qty" => 2166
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
                "tracking" => "TXGU5586145",
                "sku" => "E2AA40R-G",
                "qty" => 811
            ],
            [
                "tracking" => "TXGU5652421",
                "sku" => "E4AA65R-G",
                "qty" => 244
            ],
            [
                "tracking" => "EGLV142202267973",
                "sku" => "E1AC19N-W",
                "qty" => 50
            ],
            [
                "tracking" => "EITU9225357",
                "sku" => "ENR18TFGCW",
                "qty" => 63
            ],
            [
                "tracking" => "BMOU4565178",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BSIU9965640",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9119143",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9354899",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9465249",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9830526",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8202271",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8558410",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU9130690",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1541940",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1844798",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1875058",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9045993",
                "sku" => "100012589",
                "qty" => 774
            ],
            [
                "tracking" => "EITU9388689",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9391070",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8904188",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU9638462",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU9759398",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU2136060",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU3864861",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU8378836",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU8616322",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU8671166",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU4761010",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU4566504",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU7146439",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU5703513",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU6562132",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1687847",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TCKU6535870",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "TRHU6330945",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "CAAU5725684",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CAIU4327570",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CAIU7877919",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CXDU2299268",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CXDU2328962",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9769370",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9849141",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8290634",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9120416",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9692221",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9790969",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9827008",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EGSU9154169",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8283777",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8322908",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8485607",
                "sku" => "E4AA43R-G",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1342974",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EMCU1536649",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8768456",
                "sku" => "100068372",
                "qty" => 758
            ],
            [
                "tracking" => "EMCU9812126",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "GAOU6311274",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "GAOU6435383",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "HMCU9171494",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "HMCU9185630",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "MAGU5509778",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "SEGU4479040",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "SEGU6185467",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "SEKU4036704",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCLU5344331",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU1284988",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU3483696",
                "sku" => "E2AA40R-T",
                "qty" => 811
            ],
            [
                "tracking" => "TCNU3530870",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU3779121",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU8140621",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU4444354",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6962809",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU4765524",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU7501588",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU5637638",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8360780",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8532662",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8557824",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8694766",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8863906",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMMU6093501",
                "sku" => "E4AA43R-T",
                "qty" => 704
            ],
            [
                "tracking" => "YMMU6280502",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMMU6419429",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGLV146201218955",
                "sku" => "100012589",
                "qty" => 337
            ],
            [
                "tracking" => "EGLV146201218955",
                "sku" => "100012589",
                "qty" => 204
            ],
            [
                "tracking" => "BSIU9972504",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BSIU9973270",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CAAU5220162",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "DFSU6935381",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9380028",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8305945",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8308775",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9203151",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9219461",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9735154",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9776636",
                "sku" => "E1AA32R-G",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8304838",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8313320",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU8558257",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU9152494",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1269390",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1360089",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1471729",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1509697",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1923829",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8223841",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8621254",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU9798286",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "HMCU9226299",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCLU7951421",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU2071400",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU6055222",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TEMU6278186",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU7277081",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU7280300",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU8039431",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGCU5153001",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TLLU7694825",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU5806174",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU5643380",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BMOU5385669",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BMOU5433324",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BMOU5723792",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "BMOU6299436",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "CAAU5887664",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8347703",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9816240",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9876609",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9883969",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EISU9279730",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8219395",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8596275",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU9746847",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU9897308",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "FCIU9982038",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "MAGU5735116",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TCNU2425123",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU4196561",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU6595196",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU5654739",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU6758321",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8544473",
                "sku" => "100012589",
                "qty" => 30
            ],
            [
                "tracking" => "YMLU8589122",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMLU8702178",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMMU6127833",
                "sku" => "100012589",
                "qty" => 1315
            ],
            [
                "tracking" => "YMMU6332648",
                "sku" => "E4AA50R-T",
                "qty" => 498
            ],
            [
                "tracking" => "YMLUW228222011",
                "sku" => "100012589",
                "qty" => 1037
            ],
            [
                "tracking" => "YMLUW228222011",
                "sku" => "100012589",
                "qty" => 248
            ]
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
        foreach($rawdata as $item) {
            $tracking = $item["tracking"];
            if (!isset($entries[$tracking])){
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
