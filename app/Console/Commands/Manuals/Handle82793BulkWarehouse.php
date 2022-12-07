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
            ],
            [
                "tracking" => "EMCU8394546",
                "seal" => "EMCMVP4642",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "FCIU9296640",
                "seal" => "EMCMVP4662",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "TCNU6380475",
                "seal" => "EMCMVP4652",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "BSIU8042988",
                "seal" => "EMCMVP3062",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "TRHU6330586",
                "seal" => "EMCMVX6162",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "EMCU1547561",
                "seal" => "EMCMVP3932",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "TGBU7153178",
                "seal" => "EMCNTF5682",
                "sku" => "BD390WE-ST",
                "qty" => 66
            ],
            [
                "tracking" => "KKFU8081500",
                "seal" => "THAX22827",
                "sku" => "BD594WE-ST",
                "qty" => 39
            ],
            [
                "tracking" => "TCNU5079343",
                "seal" => "THAX22828",
                "sku" => "BD594WE-ST",
                "qty" => 39
            ],
            [
                "tracking" => "OCGU8051665",
                "seal" => "YMAL353972",
                "sku" => "BD143-DQ",
                "qty" => 214
            ],
            [
                "tracking" => "TCNU3166876",
                "seal" => "YMAL656968",
                "sku" => "BD295-DQ",
                "qty" => 101
            ],
            [
                "tracking" => "TEMU7632123",
                "seal" => "YMAL656636",
                "sku" => "BD199-DQ",
                "qty" => 166
            ],
            [
                "tracking" => "DFSU7301123",
                "seal" => "EMCRWT7592",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "DRYU9238585",
                "seal" => "EMCRWP1842",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8312158",
                "seal" => "EMCRWU2332",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU8353080",
                "seal" => "EMCRWP1852",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9366267",
                "seal" => "EMCRWU2302",
                "sku" => "E32M21NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EGHU9818217",
                "seal" => "EMCRWP1862",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU1487854",
                "seal" => "EMCRWU2312",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 474
            ],
            [
                "tracking" => "EITU9000010",
                "seal" => "EMCRWU2322",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9075914",
                "seal" => "EMCRWT7562",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9332442",
                "seal" => "EMCRWU2352",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EITU9378905",
                "seal" => "EMCRWP1832",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "EMCU8294573",
                "seal" => "EMCRWR3562",
                "sku" => "E32M21NKGRELNNX",
                "qty" => 978
            ],
            [
                "tracking" => "EMCU8897514",
                "seal" => "EMCRWR3552",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "SKIU9093634",
                "seal" => "EMCRWT7582",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "TGBU6298599",
                "seal" => "EMCRWP1872",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "TXGU5583336",
                "seal" => "EMCRWT7572",
                "sku" => "E32M41NKGREPNNX",
                "qty" => 1315
            ],
            [
                "tracking" => "BEAU5810721",
                "seal" => "EMCRWR3652",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8465666",
                "seal" => "EMCRWR3592",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8489288",
                "seal" => "EMCRWY0112",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9385610",
                "seal" => "EMCRWR3692",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9724210",
                "seal" => "EMCRWR3682",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8317795",
                "seal" => "EMCRWR3612",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9011186",
                "seal" => "EMCRWY0102",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9403145",
                "seal" => "EMCRWR3662",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8455148",
                "seal" => "EMCRWR3672",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8573496",
                "seal" => "EMCRWR3622",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "FCIU7502084",
                "seal" => "EMCRWY0192",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "GAOU6297685",
                "seal" => "EMCRWR3642",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU6000770",
                "seal" => "EMCRWX5902",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU8657574",
                "seal" => "EMCRWR3632",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TRHU6788922",
                "seal" => "EMCRWR3602",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8349370",
                "seal" => "EMCRWX5212",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8517772",
                "seal" => "EMCRWU2382",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1187538",
                "seal" => "EMCRWU2362",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1393950",
                "seal" => "EMCRWX5202",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1738749",
                "seal" => "EMCRWU2372",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9075489",
                "seal" => "EMCRWU2392",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8381317",
                "seal" => "EMCRWX5242",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "FBLU0019436",
                "seal" => "EMCRWU2342",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TCKU6542463",
                "seal" => "EMCRWX5222",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TCNU2405446",
                "seal" => "EMCRWX5232",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "CAAU5711356",
                "seal" => "EMCPDN9302",
                "sku" => "MUAV5062Y-16010",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9484167",
                "seal" => "EMCPDN8102",
                "sku" => "MUAV5062Y-16010",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8336178",
                "seal" => "EMCNTE2222",
                "sku" => "MUAV5062Y-16010",
                "qty" => 498
            ],
            [
                "tracking" => "TGCU5086686",
                "seal" => "EMCPDP7172",
                "sku" => "MUAV5062Y-16010",
                "qty" => 498
            ],
            [
                "tracking" => "BEAU4361858",
                "seal" => "EMCPDL6772",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9281128",
                "seal" => "EMCNTE2302",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "EISU9138881",
                "seal" => "EMCPDL5872",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TLLU7648265",
                "seal" => "EMCPDL5422",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU6094900",
                "seal" => "EMCPDP0132",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "BMOU4479608",
                "seal" => "EMCPDQ7292",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU8423418",
                "seal" => "EMCPDN8302",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9650864",
                "seal" => "EMCNTC3732",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9849162",
                "seal" => "EMCNTC6942",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EISU9426342",
                "seal" => "EMCPDP5472",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1180913",
                "seal" => "EMCPDG5272",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EITU9104231",
                "seal" => "EMCPDP7452",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8663624",
                "seal" => "EMCPDP0182",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU9876060",
                "seal" => "EMCPDQ5272",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "FCIU9190956",
                "seal" => "EMCPDP5382",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "HMCU9062997",
                "seal" => "EMCPDL6432",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "OCGU8066095",
                "seal" => "EMCPDQ6632",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TEMU7149856",
                "seal" => "EMCPDL7222",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU4459014",
                "seal" => "EMCPGG5661",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU7140571",
                "seal" => "EMCPDP6702",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU8094520",
                "seal" => "EMCNTC6822",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TXGU5845652",
                "seal" => "EMCPDQ6862",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EITU9255156",
                "seal" => "EMCPDN0162",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "GAOU6327270",
                "seal" => "EMCPDN0992",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TEMU8643457",
                "seal" => "EMCPDN7782",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU8039051",
                "seal" => "EMCPDN0592",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU9811449",
                "seal" => "EMCPDL4592",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "WHSU6793588",
                "seal" => "WHLP738668",
                "sku" => "BD481WE-ST",
                "qty" => 58
            ],
            [
                "tracking" => "WHSU6843457",
                "seal" => "WHLP738602",
                "sku" => "BD481WE-ST",
                "qty" => 58
            ],
            [
                "tracking" => "",
                "seal" => "EMCRWR3562",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 337
            ],
            [
                "tracking" => "",
                "seal" => "EMCRWU2312",
                "sku" => "E32M21NKGRELNNX",
                "qty" => 677
            ],
            [
                "tracking" => "",
                "seal" => "EMCRWU2312",
                "sku" => "E32M42NKGRELNNX",
                "qty" => 164
            ],
            [
                "tracking" => "EGHU8309257",
                "seal" => "EMCMVR0482",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "EITU1924620",
                "seal" => "EMCMVU8962",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "EITU9113552",
                "seal" => "EMCMVP4742",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "TXGU5832491",
                "seal" => "EMCMVR0502",
                "sku" => "FC2-66",
                "qty" => 63
            ],
            [
                "tracking" => "BMOU4827977",
                "seal" => "EMCRWZ2202",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "DRYU9448642",
                "seal" => "EMCRWX5312",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8308800",
                "seal" => "EMCRWX5332",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU8518489",
                "seal" => "EMCRWX5342",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9368510",
                "seal" => "EMCRWX5302",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9479598",
                "seal" => "EMCRWX5392",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9516500",
                "seal" => "EMCRWZ2222",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8577180",
                "seal" => "EMCRWX5372",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU1184009",
                "seal" => "EMCRWZ2242",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EITU9390048",
                "seal" => "EMCRWX5362",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "MAGU5375508",
                "seal" => "EMCRWZ2232",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TCNU3774095",
                "seal" => "EMCRWX5382",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TGBU4559440",
                "seal" => "EMCRWX5352",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TLLU5418751",
                "seal" => "EMCRWX5322",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TRHU4561800",
                "seal" => "EMCRWZ2252",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TXGU5831176",
                "seal" => "EMCRWX5252",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "BMOU4963994",
                "seal" => "EMCRWX5952",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9559728",
                "seal" => "EMCRWX5982",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9831435",
                "seal" => "EMCRWX5992",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU8527683",
                "seal" => "EMCRWX5962",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EISU9284187",
                "seal" => "EMCRWX5972",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8472886",
                "seal" => "EMCRWY0182",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EMCU8891460",
                "seal" => "EMCRWX5942",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TCNU6766339",
                "seal" => "EMCRWX6002",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TEMU6055393",
                "seal" => "EMCRWX5932",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "TXGU5620147",
                "seal" => "EMCRWX5922",
                "sku" => "E65M82NKGHEL5NX",
                "qty" => 244
            ],
            [
                "tracking" => "EGHU9401291",
                "seal" => "EMCPDK7062",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TCKU6087436",
                "seal" => "EMCPDK6342",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TCNU7767448",
                "seal" => "EMCPDJ8452",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "BEAU4372805",
                "seal" => "EMCPCP7122",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "BEAU4540200",
                "seal" => "EMCPCN3222",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU4571062",
                "seal" => "EMCPCN3722",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "DFSU7118730",
                "seal" => "EMCPCN4442",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9206715",
                "seal" => "EMCPCN6512",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9391207",
                "seal" => "EMCPCN2592",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9824570",
                "seal" => "EMCPCP3572",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9384139",
                "seal" => "EMCPCP5582",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "FBLU0204856",
                "seal" => "EMCPCP7332",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "IMTU9079785",
                "seal" => "EMCPCP7232",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "SKIU9095051",
                "seal" => "EMCPCN3142",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU6665204",
                "seal" => "EMCPCN4452",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU6076884",
                "seal" => "EMCPDQ8582",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TEMU8697915",
                "seal" => "EMCPCP5552",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TLLU5918417",
                "seal" => "EMCPCN0942",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5645022",
                "seal" => "EMCPDP9052",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU7764186",
                "seal" => "EMCPCN3672",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU8359300",
                "seal" => "EMCPCN5852",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5835187",
                "seal" => "EMCPDP9022",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5858834",
                "seal" => "EMCPCP5972",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU7875756",
                "seal" => "EMCPDJ5452",
                "sku" => "MSAV3260-28211",
                "qty" => 1315
            ],
            [
                "tracking" => "BMOU4884318",
                "seal" => "EMCPDQ7602",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EGHU9784565",
                "seal" => "EMCPDT7802",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EITU1150797",
                "seal" => "EMCPDQ7812",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EMCU8580941",
                "seal" => "EMCPDJ8082",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "FCIU9307805",
                "seal" => "EMCPDT7982",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TCLU8895240",
                "seal" => "EMCPDK6522",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TEMU8887387",
                "seal" => "EMCPDQ7682",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TGCU5163015",
                "seal" => "EMCPDQ9192",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TLLU4043774",
                "seal" => "EMCPDK6822",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TXGU5579167",
                "seal" => "EMCPDQ8202",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "BEAU4970160",
                "seal" => "YMAL218506",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MAGU5488612",
                "seal" => "C4034347",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TCKU6218583",
                "seal" => "C4034359",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU4132232",
                "seal" => "C4034362",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU6161327",
                "seal" => "C4034223",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "CAIU9958157",
                "seal" => "FJ17178892",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "FFAU1952739",
                "seal" => "FJ17178814",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MEDU8461090",
                "seal" => "FJ17178904",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU5865286",
                "seal" => "FJ17178824",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU6335280",
                "seal" => "FJ17177150",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU7143831",
                "seal" => "FJ17177070",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU8220296",
                "seal" => "FJ17177131",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU6142159",
                "seal" => "FJ17178990",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7673020",
                "seal" => "FJ17177174",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "TCLU1624252",
                "seal" => "FJ17178882",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "CRXU9277099",
                "seal" => "FJ16407859",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "FFAU4164710",
                "seal" => "FJ17189541",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU7928790",
                "seal" => "FJ17183978",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU8378213",
                "seal" => "FJ17189457",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU6706285",
                "seal" => "FJ17174964",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7219384",
                "seal" => "FJ17174817",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7441262",
                "seal" => "FJ17183980",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7735415",
                "seal" => "FJ17183972",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7781154",
                "seal" => "FJ17189312",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "TRHU8561331",
                "seal" => "FJ17174994",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "CAAU5642297",
                "seal" => "FJ17173244",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "CAIU9342027",
                "seal" => "FJ17193111",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "FFAU1663470",
                "seal" => "FJ17183112",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MEDU7029035",
                "seal" => "FJ17183428",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MEDU7977328",
                "seal" => "FJ17183593",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU5175188",
                "seal" => "FJ17186372",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSDU8304930",
                "seal" => "FJ17183409",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU4131767",
                "seal" => "FJ17175233",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU7426545",
                "seal" => "FJ17183499",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "MSMU8353905",
                "seal" => "FJ17183198",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "TCLU8010071",
                "seal" => "FJ17189099",
                "sku" => "LDG32G5N-UAiT",
                "qty" => 1315
            ],
            [
                "tracking" => "CAIU4751320",
                "seal" => "FJ16769396",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "FBLU0034282",
                "seal" => "FJ17190620",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "FFAU2523913",
                "seal" => "FJ17175843",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MEDU4248430",
                "seal" => "FJ17190743",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MEDU7603056",
                "seal" => "FJ16764624",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MSDU6027652",
                "seal" => "FJ16764287",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MSDU8555047",
                "seal" => "FJ17175899",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "MSMU5932523",
                "seal" => "FJ16763045",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGCU5016694",
                "seal" => "FJ16764285",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU6021714",
                "seal" => "FJ16771071",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "BEAU4260003",
                "seal" => "FJ17187717",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "CAIU8699637",
                "seal" => "FJ16414868",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "CAIU9813852",
                "seal" => "FJ16753955",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "FCIU9240297",
                "seal" => "FJ16755122",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MEDU7700380",
                "seal" => "FJ16414880",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MEDU8794609",
                "seal" => "FJ16771168",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MEDU8971160",
                "seal" => "FJ17192258",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5885678",
                "seal" => "FJ16757857",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU7526933",
                "seal" => "FJ16762398",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU7743862",
                "seal" => "FJ17187767",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU4026904",
                "seal" => "FJ17178983",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU5501227",
                "seal" => "FJ17192374",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "BEAU5927596",
                "seal" => "FJ17176270",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5823248",
                "seal" => "FJ17192486",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "FJKU6013330",
                "seal" => "FJ17189446",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5512798",
                "seal" => "FJ17189583",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU7786334",
                "seal" => "FJ17192533",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU8698027",
                "seal" => "FJ17192530",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU8996443",
                "seal" => "FJ17189530",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU5329802",
                "seal" => "FJ17186744",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU7349768",
                "seal" => "FJ17189524",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU8079501",
                "seal" => "FJ17189543",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU6261187",
                "seal" => "FJ17184809",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5461385",
                "seal" => "FJ17189588",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9693017",
                "seal" => "EMCNGN5052",
                "sku" => "E1AA24N-G",
                "qty" => 1322
            ],
            [
                "tracking" => "",
                "seal" => "EMCNGN5052",
                "sku" => "E1AA32N-G",
                "qty" => 496
            ],
            [
                "tracking" => "EGHU8242493",
                "seal" => "EMCPCN5732",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8788088",
                "seal" => "EMCPDQ7932",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "FCIU9367358",
                "seal" => "EMCPDJ8002",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "GCXU5335864",
                "seal" => "EMCPDM7842",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU4440343",
                "seal" => "EMCPDQ7942",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6297252",
                "seal" => "EMCPDQ8432",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU6518055",
                "seal" => "EMCPDJ7802",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU5228179",
                "seal" => "EMCNTB7772",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "BMOU5480671",
                "seal" => "EMCPCP7982",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "DFSU6852029",
                "seal" => "EMCPDQ8312",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU8238934",
                "seal" => "EMCPDK6252",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9311670",
                "seal" => "EMCPDQ7832",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGSU9189360",
                "seal" => "EMCPDK6792",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EISU8483836",
                "seal" => "EMCPCP6142",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EISU8533011",
                "seal" => "EMCPDJ8512",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1115034",
                "seal" => "EMCPDQ9602",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EITU1607332",
                "seal" => "EMCPDT8652",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8298922",
                "seal" => "EMCPCP6122",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8503945",
                "seal" => "EMCPDK6422",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8752188",
                "seal" => "EMCPDQ8472",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU9898979",
                "seal" => "EMCPDK9852",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TCLU8591680",
                "seal" => "EMCPCN3612",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TCNU3741363",
                "seal" => "EMCPCN3752",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TEMU6089304",
                "seal" => "EMCPCN4092",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TEMU6406630",
                "seal" => "EMCPDJ9602",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGHU6995342",
                "seal" => "EMCPDQ8752",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TIIU4282078",
                "seal" => "EMCPDJ9152",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TLLU4106070",
                "seal" => "EMCPCN3932",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU5847928",
                "seal" => "EMCPCP8792",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TXGU5761612",
                "seal" => "EMCPCP9412",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "BMOU5112094",
                "seal" => "EMCPCS5092",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "CARU9484814",
                "seal" => "EMCPCR9342",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "DRYU9215548",
                "seal" => "EMCPCS5182",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU7073977",
                "seal" => "EMCPCS5102",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "BSIU9469130",
                "seal" => "EMCPDS2302",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "DFSU7081158",
                "seal" => "EMCPCS8542",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "DRYU9680196",
                "seal" => "EMCPCS8522",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EITU9258160",
                "seal" => "EMCNUN2282",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EITU9368677",
                "seal" => "EMCPCS1202",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EMCU8411411",
                "seal" => "EMCPCX3802",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MAGU5399346",
                "seal" => "EMCPCS1242",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TEMU6118927",
                "seal" => "EMCNUH6892",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TGBU4009090",
                "seal" => "EMCPCS0422",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TLLU8523200",
                "seal" => "EMCNUK9402",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "EGHU8269386",
                "seal" => "EMCPCX1602",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU8501320",
                "seal" => "EMCPCS9742",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EGHU9757446",
                "seal" => "EMCPCX8442",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EISU8261361",
                "seal" => "EMCPCS9312",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EISU8526882",
                "seal" => "EMCPCU9342",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8257672",
                "seal" => "EMCPCU5512",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "EMCU8801723",
                "seal" => "EMCPCP1222",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "GAOU6675342",
                "seal" => "EMCPCS9902",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "IMTU9040968",
                "seal" => "EMCPCV0972",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TCLU6297907",
                "seal" => "EMCPCS2742",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU6906770",
                "seal" => "EMCMSD1022",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU7121268",
                "seal" => "EMCPCV2122",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU9946503",
                "seal" => "EMCPCU8782",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU5076374",
                "seal" => "EMCPCU5262",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU5643971",
                "seal" => "EMCPCU8192",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU5691434",
                "seal" => "EMCPCX9972",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU7875030",
                "seal" => "EMCPCX0122",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "TXGU6740419",
                "seal" => "EMCPCU9262",
                "sku" => "MUAV436HY-90100",
                "qty" => 704
            ],
            [
                "tracking" => "BMOU5377128",
                "seal" => "EMCPCN1202",
                "sku" => "IM1900MD",
                "qty" => 4
            ],
            [
                "tracking" => "BSIU9254024",
                "seal" => "EMCPCP3242",
                "sku" => "IM1900MD",
                "qty" => 4
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCN1202",
                "sku" => "BCD520WE1",
                "qty" => 30
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCP3242",
                "sku" => "BCD520WE1",
                "qty" => 21
            ],
            [
                "tracking" => "TCLU8695828",
                "seal" => "EMCNUN1552",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TGBU6034169",
                "seal" => "EMCNUN0242",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "BEAU5038731",
                "seal" => "EMCPCX4552",
                "sku" => "BCD520WE1",
                "qty" => 61
            ],
            [
                "tracking" => "CAIU9784902",
                "seal" => "EMCPCX2712",
                "sku" => "BCD520WE1",
                "qty" => 61
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCX4552",
                "sku" => "IM1900MD",
                "qty" => 4
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCX2712",
                "sku" => "IM1900MD",
                "qty" => 4
            ],
            [
                "tracking" => "CAAU5340635",
                "seal" => "EMCPCT8482",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGSU9092370",
                "seal" => "EMCPCU8482",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1298927",
                "seal" => "EMCPCU9142",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9163445",
                "seal" => "EMCPCP1922",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9270844",
                "seal" => "EMCPCX7892",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "CAAU5930354",
                "seal" => "FJ17183889",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "GLDU9735738",
                "seal" => "FJ17190871",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "MSMU5021759",
                "seal" => "FJ17182904",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "MSMU5895116",
                "seal" => "FJ16763057",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "MSMU6896082",
                "seal" => "FJ17187231",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "TRHU6226400",
                "seal" => "FJ17183105",
                "sku" => "43D1U-FATSC",
                "qty" => 704
            ],
            [
                "tracking" => "CAIU7555300",
                "seal" => "FJ17175307",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "CAIU7783506",
                "seal" => "FJ17187232",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "CAIU7801934",
                "seal" => "FJ17183019",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MEDU7523027",
                "seal" => "FJ17175057",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSCU5116448",
                "seal" => "FJ17186267",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSDU5006275",
                "seal" => "FJ17183104",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSDU8414394",
                "seal" => "FJ17187256",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSDU8937190",
                "seal" => "FJ17193043",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSMU4421133",
                "seal" => "FJ17190861",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSMU6466008",
                "seal" => "FJ17183514",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "MSMU6472530",
                "seal" => "FJ17183018",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TCLU5007602",
                "seal" => "FJ17188913",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "TLLU7524639",
                "seal" => "FJ17189189",
                "sku" => "MUAV75701-90100",
                "qty" => 164
            ],
            [
                "tracking" => "CAAU5153402",
                "seal" => "EMCLRA8322",
                "sku" => "BD481WE-ST",
                "qty" => 58
            ],
            [
                "tracking" => "EMCU9886089",
                "seal" => "EMCLRA8462",
                "sku" => "BD594WE-ST",
                "qty" => 39
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCP3242",
                "sku" => "BCD520WE1",
                "qty" => 40
            ],
            [
                "tracking" => "",
                "seal" => "EMCPCN1202",
                "sku" => "BCD520WE1",
                "qty" => 31
            ],
            [
                "tracking" => "DRYU9342959",
                "seal" => "EMCNUG3302",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9338732",
                "seal" => "EMCNUE5692",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EISU8378213",
                "seal" => "EMCNUJ9622",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9196194",
                "seal" => "EMCNUJ0192",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EISU9382727",
                "seal" => "EMCNUK4402",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EITU1817046",
                "seal" => "EMCNUE5942",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EITU9250072",
                "seal" => "EMCNUE0422",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8324786",
                "seal" => "EMCNUE6932",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8345330",
                "seal" => "EMCNUK4022",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EMCU8570310",
                "seal" => "EMCNUE7252",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU7883094",
                "seal" => "EMCPDM2962",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU8040279",
                "seal" => "EMCNUK4562",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU8649202",
                "seal" => "EMCNUE6352",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU9769460",
                "seal" => "EMCNUJ8432",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU7249972",
                "seal" => "EMCNUE4902",
                "sku" => "MUAV50A0-90100",
                "qty" => 498
            ],
            [
                "tracking" => "EGHU9237850",
                "seal" => "EMCNUJ8562",
                "sku" => "MUAV436HY-16010",
                "qty" => 704
            ],
            [
                "tracking" => "WFHU5193160",
                "seal" => "EMCNUG3492",
                "sku" => "MUAV436HY-16010",
                "qty" => 704
            ],
            [
                "tracking" => "BEAU5836900",
                "seal" => "FJ17158364",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "CAIU7376244",
                "seal" => "J17158392",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "FFAU3798601",
                "seal" => "J17158363",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MEDU7435121",
                "seal" => "FJ16735871",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MEDU8668468",
                "seal" => "FJ17158366",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSCU5382685",
                "seal" => "FJ16735827",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5025315",
                "seal" => "FJ17158371",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5105724",
                "seal" => "FJ17158380",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU8785630",
                "seal" => "FJ17158372",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU5001665",
                "seal" => "FJ17172206",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU6210485",
                "seal" => "FJ16735931",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TGBU9938940",
                "seal" => "FJ17158374",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "FBLU0077263",
                "seal" => "FJ17152290",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5665117",
                "seal" => "FJ17154773",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU5824440",
                "seal" => "FJ17152308",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU7305059",
                "seal" => "FJ17152345",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSDU7342330",
                "seal" => "FJ17152305",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "MSMU8446741",
                "seal" => "FJ17155359",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TCNU9499663",
                "seal" => "FJ17159706",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TRHU7185590",
                "seal" => "FJ17159665",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5294821",
                "seal" => "FJ17159697",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
            ],
            [
                "tracking" => "TXGU5376350",
                "seal" => "FJ17154758",
                "sku" => "UDE50G6FP-UAI",
                "qty" => 498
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
                    foreach($rawdata as $tmp) {
                        if ($tmp['seal'] == $seal && $tmp['tracking']) {
                            $tracking = $tmp['tracking'];
                        }
                    }
                    if (!$tracking) {
                        $this->error("cant match tracking for ". json_encode($item));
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
