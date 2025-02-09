<?php

namespace App\Console\Commands\Ones\Commodity;

use App\Commodity;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;

class UpdateUserCommodityBarcodeAndSku extends Command
{
    protected $signature = 'ones:commodity:update-user-commodity-barcode-and-sku {--type=1}';

    protected $description = '根据群内文件，变动用户部分产品数据';

    public function handle()
    {
        $type = $this->option('type');

        if (
            !in_array($type, [
                'delete',
                'update',
                'cancel', // 作废历史业务
            ])
        ) {
            $this->error('请填写正确的 type');
            return self::FAILURE;
        };

        if ($type == 'update') {
            // 进行修改 sku  和 barcode 的操作
            $this->updateHandle();
        } elseif ($type == 'delete') {
            // 进行产品软删的操作
            $this->deleteHandle();
        } elseif ($type == 'cancel') {
            // 进行产品作废的操作
            $this->cancelHandle();
        }
        return self::SUCCESS;
    }

    /**
     * 一些产品的业务有阻塞情况，此函数删除阻塞业务
     * @return void
     */
    public function cancelHandle()
    {
        $dataArray = [
            'outbound' => [
                'O800032105100002',
                'O800032105100004',
                'O800032204120002',
                'O800032204130008',
                'O800032105100005',
                'O827122501100001',
                'O825392210120001',
                'O825392211220001',
                'O825392302030001',
                'O825392306260001',
                'O818822112240001',
                'O800002406070006',
                'O800002406070007',
                'O800002406070008',
                'O800002406070009',
                'O800002406140001',
                'O800002401170001',
            ],
            'return-order' => [
                'R800031709110005',
                'R800032005050006',
                'R800032005220086',
                'R826932312110001',
            ],
            'warehouse-entry' => [
                'A825392305230001',
                'A825392306010001',
            ]
        ];
        foreach ($dataArray as $bu => $orderIds) {
            foreach ($orderIds as $orderId) {
                switch ($bu) {
                    case 'outbound':
                        OutboundOrder::query()->where('orderId', $orderId)->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    case 'return-order':
                        ReturnOrder::query()->where('orderId', $orderId)->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    case 'warehouse-entry':
                        InboundOrder::query()->where('entryId', $orderId)->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    default:
                        echo PHP_EOL;
                        $this->warn("{$bu} 不存在");
                        break;
                }
            }
        }
    }

    public function updateHandle()
    {
//        $dataArray = [
//            '8313000016' => [
//                'barcode' => null, 'sku' => 'L2PURPLE',
//            ],
//            '8313000015' => [
//                'barcode' => null, 'sku' => 'L2BLUE',
//            ],
//            '8313000014' => [
//                'barcode' => null, 'sku' => 'L6ORANGE',
//            ],
//            '8313000013' => [
//                'barcode' => null, 'sku' => 'L6GREEN',
//            ],
//            '8313000012' => [
//                'barcode' => null, 'sku' => 'K6PINK',
//            ],
//            '8313000011' => [
//                'barcode' => null, 'sku' => 'K6BLUE',
//            ],
//            '8313000006' => [
//                'barcode' => null, 'sku' => 'L3ORANGE',
//            ],
//            '8313000005' => [
//                'barcode' => null, 'sku' => 'L3GREEN',
//            ],
//            '8313000004' => [
//                'barcode' => null, 'sku' => 'L3PINK',
//            ],
//            '8313000003' => [
//                'barcode' => null, 'sku' => 'L3BLUE',
//            ],
//            '8313000002' => [
//                'barcode' => null, 'sku' => 'L1PURPLE',
//            ],
//            '8313000001' => [
//                'barcode' => null, 'sku' => 'L1BLUE',
//            ],
//            '8312400003' => [
//                'barcode' => null, 'sku' => 'BC660',
//            ],
//            '8312400010' => [
//                'barcode' => null, 'sku' => 'BC320',
//            ],
//            '8312400009' => [
//                'barcode' => null, 'sku' => 'BC620',
//            ],
//            '8312400008' => [
//                'barcode' => null, 'sku' => 'BC520',
//            ],
//            '8312400007' => [
//                'barcode' => null, 'sku' => 'BC420',
//            ],
//            '8312400006' => [
//                'barcode' => null, 'sku' => 'BE030',
//            ],
//            '8312400005' => [
//                'barcode' => null, 'sku' => 'BE020',
//            ],
//            '8312400004' => [
//                'barcode' => null, 'sku' => 'BE010',
//            ],
//            '8312400002' => [
//                'barcode' => null, 'sku' => 'BC220',
//            ],
//            '8312400001' => [
//                'barcode' => null, 'sku' => 'BC110',
//            ],
//            '8307800001' => [
//                'barcode' => null, 'sku' => 'UBOX-USB7',
//            ],
//            '8295900013' => [
//                'barcode' => null, 'sku' => 'PSC5001',
//            ],
//            '8295900010' => [
//                'barcode' => null, 'sku' => 'TCS5001',
//            ],
//            '8295900003' => [
//                'barcode' => null, 'sku' => 'CS5001',
//            ],
//            '20240125' => [
//                'barcode' => null, 'sku' => 'MMMMM',
//            ],
//            '8294100005' => [
//                'barcode' => null, 'sku' => 'zhuanpan',
//            ],
//            '8292200195' => [
//                'barcode' => null, 'sku' => 'CAVOLCT01',
//            ],
//            '8292200194' => [
//                'barcode' => null, 'sku' => 'CAVOLAS01',
//            ],
//            'MM5J' => [
//                'barcode' => null, 'sku' => 'MM5J1',
//            ],
//            'X0039P3IYJ' => [
//                'barcode' => null, 'sku' => 'T105-25',
//            ],
//            'X0031QDJK9' => [
//                'barcode' => null, 'sku' => 'T134-25',
//            ],
//            'X0031Q9GSD' => [
//                'barcode' => null, 'sku' => 'T144-25',
//            ],
//            'X0031Q9G29' => [
//                'barcode' => null, 'sku' => 'T138-25',
//            ],
//            'X0039PHOBH' => [
//                'barcode' => null, 'sku' => 'T103-25',
//            ],
//            'X0031Q8PWV' => [
//                'barcode' => null, 'sku' => 'T068-25',
//            ],
//            'X0031Q1WY9' => [
//                'barcode' => null, 'sku' => 'T111-25',
//            ],
//            'Tool' => [
//                'barcode' => 'SR-Tool', 'sku' => 'SR-Tool',
//            ],
//            '8289200010' => [
//                'barcode' => null, 'sku' => 'ZH005',
//            ],
//            '8289200009' => [
//                'barcode' => null, 'sku' => 'ZH004',
//            ],
//            '8289200008' => [
//                'barcode' => null, 'sku' => 'ZH003',
//            ],
//            'X002NM39RP' => [
//                'barcode' => null, 'sku' => 'L0014',
//            ],
//            'X003CGD8NL' => [
//                'barcode' => null, 'sku' => 'H0342',
//            ],
//            'X003BL463X' => [
//                'barcode' => null, 'sku' => 'H0336',
//            ],
//            'X0033CJEOL' => [
//                'barcode' => null, 'sku' => 'H0184',
//            ],
//            'B011K7FUUG' => [
//                'barcode' => null, 'sku' => 'L0002',
//            ],
//            '8289200006' => [
//                'barcode' => null, 'sku' => 'AH001',
//            ],
//            '8289200005' => [
//                'barcode' => null, 'sku' => 'BH001',
//            ],
//            '8289200004' => [
//                'barcode' => null, 'sku' => 'ZH001-1',
//            ],
//            '8289200003' => [
//                'barcode' => null, 'sku' => 'ZH001',
//            ],
//            'A2962T2TD78' => [
//                'barcode' => null, 'sku' => 'TD--78',
//            ],
//            'G2640UP2TD76' => [
//                'barcode' => null, 'sku' => 'TD--76',
//            ],
//            'G2640UP2TD75' => [
//                'barcode' => null, 'sku' => 'TD--75',
//            ],
//            'G2640UP1TD74' => [
//                'barcode' => null, 'sku' => 'TD--74',
//            ],
//            'A3114T2TD73' => [
//                'barcode' => null, 'sku' => 'TD--73',
//            ],
//            'A3114T1TD72' => [
//                'barcode' => null, 'sku' => 'TD--72',
//            ],
//            'A3151T1TD71' => [
//                'barcode' => null, 'sku' => 'TD--71',
//            ],
//            'CL10845DD80' => [
//                'barcode' => null, 'sku' => 'DD--80',
//            ],
//            'CL10844DD79' => [
//                'barcode' => null, 'sku' => 'DD--79',
//            ],
//            'CL10883DD70' => [
//                'barcode' => null, 'sku' => 'DD--70',
//            ],
//            'CL10882DD69' => [
//                'barcode' => null, 'sku' => 'DD--69',
//            ],
//            '8276300025' => [
//                'barcode' => null, 'sku' => 'Rope01',
//            ],
//            '8276300024' => [
//                'barcode' => null, 'sku' => 'BOX01',
//            ],
//            'X00397WCKX' => [
//                'barcode' => null, 'sku' => 'black128',
//            ],
//            'X00397WEG5' => [
//                'barcode' => null, 'sku' => 'paisley',
//            ],
//            'X00397RARX' => [
//                'barcode' => null, 'sku' => 'number128',
//            ],
//            'X00397UU1V' => [
//                'barcode' => null, 'sku' => 'sweetdream',
//            ],
//            'X00397WEGF' => [
//                'barcode' => null, 'sku' => 'watch128',
//            ],
//            'X00397RAOB' => [
//                'barcode' => null, 'sku' => 'cutefloral',
//            ],
//            'X00397UTZX' => [
//                'barcode' => null, 'sku' => 'stars128',
//            ],
//            'X00396JAA9' => [
//                'barcode' => null, 'sku' => 'vintagefloral',
//            ],
//            'X00396HA97' => [
//                'barcode' => null, 'sku' => 'starmoon',
//            ],
//            'X00396F7HT' => [
//                'barcode' => null, 'sku' => 'blackgel',
//            ],
//            'X00396HA7J' => [
//                'barcode' => null, 'sku' => 'sleeping',
//            ],
//            'X00396JAAJ' => [
//                'barcode' => null, 'sku' => 'snowflakes',
//            ],
//            '8269300094' => [
//                'barcode' => null, 'sku' => '8865566',
//            ],
//            '8264400037' => [
//                'barcode' => null, 'sku' => 'YY-YXXJ',
//            ],
//            '8264400032' => [
//                'barcode' => null, 'sku' => 'YY-M330',
//            ],
//            '8261400010' => [
//                'barcode' => null, 'sku' => 'SSUHK6',
//            ],
//            '8261400007' => [
//                'barcode' => null, 'sku' => 'SSXF01-1',
//            ],
//            '8258500016' => [
//                'barcode' => null, 'sku' => 'HW43OD',
//            ],
//            '8250200031' => [
//                'barcode' => null, 'sku' => 'R800-US',
//            ],
//            '8250200030' => [
//                'barcode' => null, 'sku' => 'B752-US',
//            ],
//            '8250200004' => [
//                'barcode' => null, 'sku' => 'B420-US',
//            ],
//            '8250200012' => [
//                'barcode' => null, 'sku' => 'B417-US',
//            ],
//            '8250200011' => [
//                'barcode' => null, 'sku' => 'LA05-US',
//            ],
//            '8250200010' => [
//                'barcode' => null, 'sku' => 'B450-US',
//            ],
//            '8250200003' => [
//                'barcode' => null, 'sku' => 'B418-US',
//            ],
//            '8235000517' => [
//                'barcode' => null, 'sku' => 'V2SB-Sunmi',
//            ],
//            '8235000516' => [
//                'barcode' => null, 'sku' => 'V2S-Sunmi',
//            ],
//            '8235000509' => [
//                'barcode' => null, 'sku' => 'V2U-Sunmi',
//            ],
//            '8235000508' => [
//                'barcode' => null, 'sku' => 'V2B-Sunmi',
//            ],
//            '8235000505' => [
//                'barcode' => null, 'sku' => 'T2U-Sunmi',
//            ],
//            '8235000486' => [
//                'barcode' => null, 'sku' => 'K3-Host',
//            ],
//            '8232700018' => [
//                'barcode' => null, 'sku' => 'R180A',
//            ],
//            '8232700017' => [
//                'barcode' => null, 'sku' => 'xbox360',
//            ],
//            '8232700014' => [
//                'barcode' => null, 'sku' => '730Black',
//            ],
//            '8232700013' => [
//                'barcode' => null, 'sku' => '615White',
//            ],
//            'X002QFX38T' => [
//                'barcode' => null, 'sku' => '508Black',
//            ],
//            'X002QG3SXD' => [
//                'barcode' => null, 'sku' => '508Red',
//            ],
//            'X002Q9VD7N' => [
//                'barcode' => null, 'sku' => 'KT511',
//            ],
//            '8229900337' => [
//                'barcode' => null, 'sku' => 'GENE-BKLT',
//            ],
//            '8229900319' => [
//                'barcode' => null, 'sku' => 'ZOLA-BKLT',
//            ],
//            '8229900315' => [
//                'barcode' => null, 'sku' => 'ANDY-BKLT',
//            ],
//            '8229900314' => [
//                'barcode' => null, 'sku' => 'IAN-BKLT',
//            ],
//            '8229900313' => [
//                'barcode' => null, 'sku' => 'RON-BKLT',
//            ],
//            '8229900306' => [
//                'barcode' => null, 'sku' => 'JAIR-BKLT',
//            ],
//            '8229900280' => [
//                'barcode' => null, 'sku' => 'LEON-BKLT',
//            ],
//            '8229900279' => [
//                'barcode' => null, 'sku' => 'CARY-BKLT',
//            ],
//            '8229900275' => [
//                'barcode' => null, 'sku' => 'HESS-BKLT',
//            ],
//            '8229900273' => [
//                'barcode' => null, 'sku' => 'AUBE-BKLT',
//            ],
//            '8229900270' => [
//                'barcode' => null, 'sku' => 'RYAN-BKLT',
//            ],
//            '8229900269' => [
//                'barcode' => null, 'sku' => 'GLEN-BKLT',
//            ],
//            '8229900266' => [
//                'barcode' => null, 'sku' => 'BOZI-BKLT',
//            ],
//            '8229900261' => [
//                'barcode' => null, 'sku' => 'Karl-BKLT',
//            ],
//            '8229900056' => [
//                'barcode' => null, 'sku' => 'Rain-BKLT',
//            ],
//            '8229900054' => [
//                'barcode' => null, 'sku' => 'Snow-BKLT',
//            ],
//            '8229900053' => [
//                'barcode' => null, 'sku' => 'Fog-BKLT',
//            ],
//            '8229900050' => [
//                'barcode' => null, 'sku' => 'Flax-BKLT',
//            ],
//            '8229900049' => [
//                'barcode' => null, 'sku' => 'Wind-BKLT',
//            ],
//            'B08T655D51' => [
//                'barcode' => null, 'sku' => 'B08T655D51',
//            ],
//            'X002TJ7ZSB' => [
//                'barcode' => null, 'sku' => 'SOLARIONIZER',
//            ],
//            'PT' => [
//                'barcode' => 'BWPCT', 'sku' => 'BWPCT',
//            ],
//            'pump' => [
//                'barcode' => 'vspump', 'sku' => 'vspump',
//            ],
//            '8224700209' => [
//                'barcode' => null, 'sku' => 'ORC199',
//            ],
//            '8224700208' => [
//                'barcode' => null, 'sku' => 'ORC208',
//            ],
//            '8224700172' => [
//                'barcode' => null, 'sku' => 'ORC190',
//            ],
//            '8224700169' => [
//                'barcode' => null, 'sku' => 'ORC198',
//            ],
//            '8224700146' => [
//                'barcode' => null, 'sku' => 'ORG095',
//            ],
//            '8224700145' => [
//                'barcode' => null, 'sku' => 'ORG094',
//            ],
//            '8224700139' => [
//                'barcode' => null, 'sku' => 'ORG088',
//            ],
//            '8224700138' => [
//                'barcode' => null, 'sku' => 'ORA110',
//            ],
//            '8224700127' => [
//                'barcode' => null, 'sku' => 'ORA109',
//            ],
//            '8224700126' => [
//                'barcode' => null, 'sku' => 'ORC191',
//            ],
//            '8224700125' => [
//                'barcode' => null, 'sku' => 'ORG086',
//            ],
//            '8224700121' => [
//                'barcode' => null, 'sku' => 'ORC151',
//            ],
//            '8224700118' => [
//                'barcode' => null, 'sku' => 'ORA062',
//            ],
//            '8224700115' => [
//                'barcode' => null, 'sku' => 'ORG087',
//            ],
//            '8224700110' => [
//                'barcode' => null, 'sku' => 'ORC185',
//            ],
//            '8224700104' => [
//                'barcode' => null, 'sku' => 'ORA038',
//            ],
//            '8224700099' => [
//                'barcode' => null, 'sku' => 'ORC182',
//            ],
//            '8224700098' => [
//                'barcode' => null, 'sku' => 'ORG085',
//            ],
//            '8224700097' => [
//                'barcode' => null, 'sku' => 'ORB089',
//            ],
//            '8224700096' => [
//                'barcode' => null, 'sku' => 'ORB034',
//            ],
//            '8224700085' => [
//                'barcode' => null, 'sku' => 'ORM005',
//            ],
//            '8224700084' => [
//                'barcode' => null, 'sku' => 'ORM004',
//            ],
//            '8224700083' => [
//                'barcode' => null, 'sku' => 'ORM003',
//            ],
//            '8224700082' => [
//                'barcode' => null, 'sku' => 'ORM002',
//            ],
//            '8224700081' => [
//                'barcode' => null, 'sku' => 'ORM001',
//            ],
//            '8224700080' => [
//                'barcode' => null, 'sku' => 'ORA078',
//            ],
//            '8224700079' => [
//                'barcode' => null, 'sku' => 'ORA077',
//            ],
//            '8224700078' => [
//                'barcode' => null, 'sku' => 'ORA053',
//            ],
//            '8224700077' => [
//                'barcode' => null, 'sku' => 'ORA047',
//            ],
//            '8224700076' => [
//                'barcode' => null, 'sku' => 'ORA103',
//            ],
//            '8224700075' => [
//                'barcode' => null, 'sku' => 'ORB088',
//            ],
//            '8224700074' => [
//                'barcode' => null, 'sku' => 'ORB087',
//            ],
//            '8224700071' => [
//                'barcode' => null, 'sku' => 'ORC171',
//            ],
//            '8224700070' => [
//                'barcode' => null, 'sku' => 'ORC133',
//            ],
//            '8224700069' => [
//                'barcode' => null, 'sku' => 'ORG070',
//            ],
//            '8224700068' => [
//                'barcode' => null, 'sku' => 'ORG044',
//            ],
//            '8224700067' => [
//                'barcode' => null, 'sku' => 'ORG043',
//            ],
//            '8224700066' => [
//                'barcode' => null, 'sku' => 'ORG042',
//            ],
//            '8224700065' => [
//                'barcode' => null, 'sku' => 'ORG081',
//            ],
//            '8224700064' => [
//                'barcode' => null, 'sku' => 'ORB085',
//            ],
//            '8224700063' => [
//                'barcode' => null, 'sku' => 'ORB053',
//            ],
//            '8224700062' => [
//                'barcode' => null, 'sku' => 'ORB051',
//            ],
//            '8224700061' => [
//                'barcode' => null, 'sku' => 'ORC124',
//            ],
//            '8224700060' => [
//                'barcode' => null, 'sku' => 'ORC111',
//            ],
//            '8224700049' => [
//                'barcode' => null, 'sku' => 'ORB079',
//            ],
//            '8224700048' => [
//                'barcode' => null, 'sku' => 'ORA073',
//            ],
//            '8224700039' => [
//                'barcode' => null, 'sku' => 'ORG077',
//            ],
//            '8224700038' => [
//                'barcode' => null, 'sku' => 'ORG076',
//            ],
//            '8224700034' => [
//                'barcode' => null, 'sku' => 'ORC176',
//            ],
//            '8224700033' => [
//                'barcode' => null, 'sku' => 'ORC174',
//            ],
//            '8224700032' => [
//                'barcode' => null, 'sku' => 'ORC169',
//            ],
//            '8224700031' => [
//                'barcode' => null, 'sku' => 'ORC164',
//            ],
//            '8224700020' => [
//                'barcode' => null, 'sku' => 'ORC149',
//            ],
//            '8224700016' => [
//                'barcode' => null, 'sku' => 'ORB078',
//            ],
//            '8224700015' => [
//                'barcode' => null, 'sku' => 'ORB077',
//            ],
//            '8224700005' => [
//                'barcode' => null, 'sku' => 'ORA102',
//            ],
//            '8224700004' => [
//                'barcode' => null, 'sku' => 'ORA101',
//            ],
//            '8224700001' => [
//                'barcode' => null, 'sku' => 'ORA055',
//            ],
//            '8222700142' => [
//                'barcode' => null, 'sku' => 'WH7001',
//            ],
//            '8222700140' => [
//                'barcode' => null, 'sku' => 'WH5040',
//            ],
//            '8222700132' => [
//                'barcode' => null, 'sku' => 'WHZG09',
//            ],
//            '8222700131' => [
//                'barcode' => null, 'sku' => 'WHZG07',
//            ],
//            '8222700130' => [
//                'barcode' => null, 'sku' => 'WHZG06',
//            ],
//            '8222700129' => [
//                'barcode' => null, 'sku' => 'WHZG05',
//            ],
//            '8222700128' => [
//                'barcode' => null, 'sku' => 'WHZG04',
//            ],
//            '8222700127' => [
//                'barcode' => null, 'sku' => 'WHZG03',
//            ],
//            '8222700126' => [
//                'barcode' => null, 'sku' => 'WHZG02',
//            ],
//            '8222700125' => [
//                'barcode' => null, 'sku' => 'WHZG01',
//            ],
//            '8222700115' => [
//                'barcode' => null, 'sku' => 'WH5005',
//            ],
//            '8222700097' => [
//                'barcode' => null, 'sku' => 'WH5070',
//            ],
//            '8222700096' => [
//                'barcode' => null, 'sku' => 'WHZG08',
//            ],
//            '8222700027' => [
//                'barcode' => null, 'sku' => 'WH30DZ',
//            ],
//            '8222700026' => [
//                'barcode' => null, 'sku' => 'WH30GZ',
//            ],
//            '8222700025' => [
//                'barcode' => null, 'sku' => 'WH30DK',
//            ],
//            '8222700024' => [
//                'barcode' => null, 'sku' => 'WH30GK',
//            ],
//            '8222700010' => [
//                'barcode' => null, 'sku' => '20WTDK',
//            ],
//            '8222700009' => [
//                'barcode' => null, 'sku' => '20WTGK',
//            ],
//            '8222700008' => [
//                'barcode' => null, 'sku' => '11WTDZ',
//            ],
//            '8222700007' => [
//                'barcode' => null, 'sku' => '11WTGZ',
//            ],
//            'X002OGOWLH' => [
//                'barcode' => null, 'sku' => 'JZ-1-1',
//            ],
//            'LS02' => [
//                'barcode' => 'ABLS02', 'sku' => 'ABLS02',
//            ],
//            'LS06' => [
//                'barcode' => 'ABLS06', 'sku' => 'ABLS06',
//            ],
//            'LS07' => [
//                'barcode' => 'ABLS07', 'sku' => 'ABLS07',
//            ],
//            'LS09' => [
//                'barcode' => 'ABLS09', 'sku' => 'ABLS09',
//            ],
//            'LS08' => [
//                'barcode' => 'ABLS08', 'sku' => 'ABLS08',
//            ],
//            'LS03' => [
//                'barcode' => 'ABLS03', 'sku' => 'ABLS03',
//            ],
//            'XMBB' => [
//                'barcode' => 'XMBB1', 'sku' => 'XMBB1',
//            ],
//            'HPSJ' => [
//                'barcode' => 'HPSJ1', 'sku' => 'HPSJ1',
//            ],
//            '8169500009' => [
//                'barcode' => null, 'sku' => 'TBMFBE',
//            ],
//            '8169500008' => [
//                'barcode' => null, 'sku' => 'TBMFGN',
//            ],
//            '8169500007' => [
//                'barcode' => null, 'sku' => 'TBMFPK',
//            ],
//            '8167202304' => [
//                'barcode' => null, 'sku' => '4MLJMG',
//            ],
//            '8167202070' => [
//                'barcode' => null, 'sku' => 'XJ71-001',
//            ],
//            '8164700212' => [
//                'barcode' => null, 'sku' => 'A-011',
//            ],
//            '8164700190' => [
//                'barcode' => null, 'sku' => 'A-010',
//            ],
//            '8164700189' => [
//                'barcode' => null, 'sku' => 'A-009',
//            ],
//            '8164700188' => [
//                'barcode' => null, 'sku' => 'A-008',
//            ],
//            '8164700187' => [
//                'barcode' => null, 'sku' => 'A-007',
//            ],
//            '8164700186' => [
//                'barcode' => null, 'sku' => 'A-006',
//            ],
//            '8164700185' => [
//                'barcode' => null, 'sku' => 'SPBK01',
//            ],
//            '8164700184' => [
//                'barcode' => null, 'sku' => 'SPBW01',
//            ],
//            '8164700183' => [
//                'barcode' => null, 'sku' => 'RBTK01',
//            ],
//            '8164700182' => [
//                'barcode' => null, 'sku' => 'PPA01',
//            ],
//            '8164700181' => [
//                'barcode' => null, 'sku' => 'PPB01',
//            ],
//            '8164700180' => [
//                'barcode' => null, 'sku' => 'DM1T01',
//            ],
//            '8164700179' => [
//                'barcode' => null, 'sku' => 'DM1C01',
//            ],
//            '8164700176' => [
//                'barcode' => null, 'sku' => 'RGB01',
//            ],
//            '8164700175' => [
//                'barcode' => null, 'sku' => 'RGA01',
//            ],
//            '8164700174' => [
//                'barcode' => null, 'sku' => 'SEM01',
//            ],
//            '8164700173' => [
//                'barcode' => null, 'sku' => 'SEL01',
//            ],
//            '8164700172' => [
//                'barcode' => null, 'sku' => 'SED01',
//            ],
//            '8164700171' => [
//                'barcode' => null, 'sku' => 'SEC01',
//            ],
//            '8164700170' => [
//                'barcode' => null, 'sku' => 'RBAK01',
//            ],
//            '8164700169' => [
//                'barcode' => null, 'sku' => 'RBMZ01',
//            ],
//            '8164700167' => [
//                'barcode' => null, 'sku' => 'RBRK01',
//            ],
//            '8164700165' => [
//                'barcode' => null, 'sku' => 'RBCK01',
//            ],
//            '8164700164' => [
//                'barcode' => null, 'sku' => 'RBSS01',
//            ],
//            '8164700157' => [
//                'barcode' => null, 'sku' => 'A-005',
//            ],
//            '8150500189' => [
//                'barcode' => null, 'sku' => 'oh-ZJZX',
//            ],
//            '8150500154' => [
//                'barcode' => null, 'sku' => 'oh-2BZG',
//            ],
//            '8150500153' => [
//                'barcode' => null, 'sku' => 'oh-2BZR',
//            ],
//            '8150500091' => [
//                'barcode' => null, 'sku' => 'oh-5BZG',
//            ],
//            '8150500082' => [
//                'barcode' => null, 'sku' => 'oh-5060',
//            ],
//            '8150500064' => [
//                'barcode' => null, 'sku' => 'oh-5054',
//            ],
//            '8150500063' => [
//                'barcode' => null, 'sku' => 'oh-5055',
//            ],
//            '8150500046' => [
//                'barcode' => null, 'sku' => 'oh-6BZG',
//            ],
//            '8150500045' => [
//                'barcode' => null, 'sku' => 'oh-6BZR',
//            ],
//            '8150500044' => [
//                'barcode' => null, 'sku' => 'oh-PJ03',
//            ],
//            '8150500042' => [
//                'barcode' => null, 'sku' => 'oh-PJ05',
//            ],
//            '8150500040' => [
//                'barcode' => null, 'sku' => 'oh-DQK',
//            ],
//            '8150500039' => [
//                'barcode' => null, 'sku' => 'oh-PJ02',
//            ],
//            '8119700161' => [
//                'barcode' => null, 'sku' => 'T20Y-RT',
//            ],
//            '8119700142' => [
//                'barcode' => null, 'sku' => 'T16-RT',
//            ],
//            '8119700139' => [
//                'barcode' => null, 'sku' => 'T15-RT',
//            ],
//            '8119700137' => [
//                'barcode' => null, 'sku' => 'T05-RT',
//            ],
//            '8119700133' => [
//                'barcode' => null, 'sku' => 'T20-RT',
//            ],
//            '8119700131' => [
//                'barcode' => null, 'sku' => 'T10-RT',
//            ],
//            '8119700814' => [
//                'barcode' => null, 'sku' => 'T03B-RT',
//            ],
//            '8119700813' => [
//                'barcode' => null, 'sku' => 'T03W-RT',
//            ],
//            '8119700801' => [
//                'barcode' => null, 'sku' => 'T32-RT',
//            ],
//            '8119700800' => [
//                'barcode' => null, 'sku' => 'A09-RT',
//            ],
//            '8119700799' => [
//                'barcode' => null, 'sku' => 'T37-RT',
//            ],
//            '8119700795' => [
//                'barcode' => null, 'sku' => 'T03K-RT',
//            ],
//            '8119700778' => [
//                'barcode' => null, 'sku' => 'T35-RT',
//            ],
//            '8119700774' => [
//                'barcode' => null, 'sku' => 'ST06-RT',
//            ],
//            '8119700772' => [
//                'barcode' => null, 'sku' => 'ST09-RT',
//            ],
//            '8119700771' => [
//                'barcode' => null, 'sku' => 'T36-RT',
//            ],
//            '8119700697' => [
//                'barcode' => null, 'sku' => 'J32R-RT',
//            ],
//            '8119700696' => [
//                'barcode' => null, 'sku' => 'J24R-RT',
//            ],
//            '8119700578' => [
//                'barcode' => null, 'sku' => 'T20A-RT',
//            ],
//            '8119700577' => [
//                'barcode' => null, 'sku' => 'T16A-RT',
//            ],
//            '8119700576' => [
//                'barcode' => null, 'sku' => 'T15A-RT',
//            ],
//            '8119700575' => [
//                'barcode' => null, 'sku' => 'T10A-RT',
//            ],
//            '8119700497' => [
//                'barcode' => null, 'sku' => 'T03G-RT',
//            ],
//            '8119700301' => [
//                'barcode' => null, 'sku' => 'T03-RT',
//            ],
//            '8119700297' => [
//                'barcode' => null, 'sku' => 'TB01-RT',
//            ],
//            '8119700292' => [
//                'barcode' => null, 'sku' => 'T227-RT',
//            ],
//            '8119700291' => [
//                'barcode' => null, 'sku' => 'T257-RT',
//            ],
//            '8119700290' => [
//                'barcode' => null, 'sku' => 'T256-RT',
//            ],
//            '8119700165' => [
//                'barcode' => null, 'sku' => 'G10-RT',
//            ],
//            '8119700144' => [
//                'barcode' => null, 'sku' => 'T05C-RT',
//            ],
//            'B07RHYDZKC' => [
//                'barcode' => null, 'sku' => 'WindshieldWiperArm',
//            ],
//        ];
        $dataArray = [
            '8303300117' => [
                'barcode' => null, 'sku' => 'XHM12345678',
            ],
            '8303300116' => [
                'barcode' => null, 'sku' => 'XLZG12345678',
            ],
            '8303300114' => [
                'barcode' => null, 'sku' => 'TBJN12345678',
            ],
            '8303300113' => [
                'barcode' => null, 'sku' => 'Htjn12345678',
            ],
            '8303300112' => [
                'barcode' => null, 'sku' => 'Hfs12345678',
            ],
            '8303300107' => [
                'barcode' => null, 'sku' => 'FKJ12345678',
            ],
            '8303300111' => [
                'barcode' => null, 'sku' => 'CXB12345678',
            ],
            '8223600007' => [
                'barcode' => null, 'sku' => 'AMM55',
            ],
        ];
        $bar = $this->output->createProgressBar(count($dataArray));

        foreach ($dataArray as $barcode => $data) {
            $commodity = Commodity::query()->where('barCode', $barcode)->first();
            $newBarcode = $data['barcode'];
            $newSku = $data['sku'];
            if (!empty($newSku)) {
                $commodity->SKU = $newSku;
            }
            if (!empty($newBarcode)) {
                $commodity->barCode = $newBarcode;
            }
            if ($commodity->isDirty()) {
                $commodity->save();
            }
            $bar->advance();
        }
        echo PHP_EOL;
        $bar->finish();
    }

    public function deleteHandle()
    {
//        $dataArray = [
//            '8000300832',
//            '8000300818',
//            '8000300778',
//            '8000300748',
//            '8000300747',
//            '8000300746',
//            '8000300745',
//            '8000300524',
//            '8000300523',
//            '8000300521',
//            '8000300520',
//            '8000300519',
//            '8000300518',
//            '8000300498',
//            '8000300497',
//            '8000300496',
//            '8000300495',
//            '8000300494',
//            '8000300493',
//            '8000300487',
//            '8000300486',
//            '8000300485',
//            '8000300216',
//            '8000300214',
//            '8000300213',
//            '8000300212',
//            '8000300165',
//            '8000300164',
//            '8000300163',
//            '8000300162',
//            '8000300161',
//            '8000300160',
//            '8000300123',
//            '8000300122',
//            '8000300121',
//            '8000300119',
//            '8000300118',
//            '8000300116',
//            '8000300115',
//            '8000300114',
//            '8000300043',
//            '8000300034',
//            '8000300001',
//            '0003-000283',
//            '0003-000281',
//            '0003-000280',
//            '0003-000279',
//            '0003-000278',
//            '0003-000246',
//            '0003-000221',
//            '0003-000262',
//            '0003-000594',
//            '0003-000396',
//            '0003-000338',
//            '0003-000007',
//            '0003-000271',
//            '0003-000287',
//            '0003-000282',
//            '0003-000268',
//            '0003-000288',
//            '0003-000176',
//            '0003-000178',
//            '0003-000175',
//            '0003-000177',
//            '0003-000179',
//            '0003-000074',
//            '0003-000685',
//            '0003-000401',
//            '0003-000501',
//            '0003-000592',
//            '0003-000079',
//            '0003-000266',
//            '0003-000095',
//            '0003-000256',
//            '0003-000087',
//            '0003-000069',
//            '0003-000089',
//            '0003-000085',
//            '0003-000083',
//            '0003-000091',
//            '0003-000097',
//            '0003-000068',
//            '0003-000037',
//            '0003-000036',
//            '0003-000393',
//            '0003-000064',
//            '0003-000395',
//            '0003-000099',
//            '0003-000031',
//            '0003-000029',
//            '0003-000093',
//            '0003-000260',
//            '0003-000077',
//            '0003-000028',
//            '0003-000081',
//            '0003-000101',
//            '0003-000102',
//            '0003-000103',
//            '0003-000104',
//            '0003-000105',
//            '0003-000100',
//            '0003-000098',
//            '0003-000020',
//            '0003-000272',
//            '0003-000269',
//            '0003-000023',
//            '0003-000285',
//            '0003-000001',
//            '0003-000006',
//            '0003-000021',
//            '0003-000284',
//            '0003-000286',
//            '8316500001',
//            'X0039BH8Z3',
//            '8304600001',
//            '8304600008',
//            '8304600006',
//            'B0BYXHRZRR',
//            'X003P3J029',
//            'X003WOTYCH',
//            'X003P3H92H',
//            'X003GS29BH',
//            'X003S43KSF',
//            '8271200035',
//            '8271200007',
//            '8271200010',
//            '8271200003',
//            '8271200037',
//            '8271200036',
//            '8271200033',
//            '8271200032',
//            '8271200031',
//            '8271200030',
//            '8271200029',
//            '8271200028',
//            '8271200027',
//            '8271200026',
//            '8271200025',
//            '8271200024',
//            '8271200023',
//            '8271200022',
//            '8271200021',
//            '8271200020',
//            '8271200019',
//            '8271200018',
//            '8271200017',
//            '8271200016',
//            '8271200015',
//            '8271200014',
//            '8271200013',
//            '8271200012',
//            '8271200011',
//            '8271200009',
//            '8271200008',
//            '8271200006',
//            '8271200005',
//            '8271200004',
//            '8271200002',
//            '8271200001',
//            '8269300120',
//            '8269300077',
//            'X0046ETRJR',
//            '8269300035',
//            '8269300034',
//            '8258600052',
//            '8258600047',
//            '8253900021',
//            '8253900007',
//            '8253900030',
//            '8253900027',
//            '8253900026',
//            '8253900025',
//            '8253900024',
//            '8253900019',
//            '8253900016',
//            '8188200020',
//            '8188200019',
//            '8188200018',
//            '8188200017',
//            '8188200013',
//            '8188200012',
//            '8167202069',
//            '8167202067',
//            '8167201806',
//            '8167201805',
//            '8167201643',
//            '8167201455',
//            '8167201454',
//            '8167201453',
//            '8167201452',
//            '8167201451',
//            '8167201450',
//            '8167201449',
//            '8167201448',
//            '8167201447',
//            '8167201443',
//            '8167201440',
//            '8167201372',
//            '8167201371',
//            '8167201370',
//            '8167201369',
//            '8167201272',
//            '8167201271',
//            '8167201270',
//            '8167201269',
//            '8167201268',
//            '8167201267',
//            '8167201240',
//            '8167201238',
//            '8167201235',
//            '8167201227',
//            '8167201226',
//            '8167201225',
//            '8167201224',
//            '8167201223',
//            '8167201219',
//            '8167201096',
//            '8167201093',
//            '8167200098',
//            '8167200085',
//            '8167200060',
//            '8167200052',
//            '8005000489',
//            '8002900327',
//            '8000000099',
//            '8000000070',
//            '8000000069',
//            '8000000068',
//        ];
        $dataArray = [
            'X002WN6PIP',
            'X001R9G4JZ',
            '8000300818',
            '8000300216',
            '8000300213',
            '0003-000594',
            '0003-000007',
            '0003-000031',
            '0003-000001',
            '8271200037',
            '8269300034',
            '8253900007',
            '8188200013',
            '8000000099',
            '8000000068',
        ];
        $bar = $this->output->createProgressBar(count($dataArray));
        foreach ($dataArray as $barcode) {
            // 回滚删除代码
//            $commodity = Commodity::query()->withTrashed()->where('barCode', $barcode)->first();
//            $commodity->deleted_at = null;
//            if ($commodity->isDirty()) {
//                $commodity->save();
//            }
            $commodity = Commodity::query()->withTrashed()->where('barCode', $barcode)->first();

            if (empty($commodity)) {
                echo PHP_EOL;
                $this->warn('没有查找到产品信息：' . $barcode);
                continue;
            }
            // 首先查看这些产品 有没有 业务占用， 有业务占用的提醒之后 跳过
            $queryManager = new CheckBuCommodityStatus($commodity->id);
            // 使用同步查询
            $queryManager->setAsync(false);
            // 检查业务占用情况
            $queryManager->checkAll();
            $result = $queryManager->result;
            $log = $queryManager->log;
            if (count($result) == 0) {
                // 查一下是否有库存占用
                $storageExists = WarehouseStorageBoxCommodity::query()
                    ->where('commodity_id', $commodity->id)
                    ->where('mounted_count', '>', 0)
                    ->exists();

                // 没有库存的话可以删除
                if ($storageExists) {
                    echo PHP_EOL;
                    $this->warn('存在库存占用：产品条码：' . $barcode);
                } else {
                    $commodity->delete();
                }
            } else {
                echo PHP_EOL;
                // 有冲突，提醒出来
                $this->warn('存在冲突：产品条码：' . $barcode);
                print_r($log);
            }
            $bar->advance();
        }
        echo PHP_EOL;
        $bar->finish();
    }
}
