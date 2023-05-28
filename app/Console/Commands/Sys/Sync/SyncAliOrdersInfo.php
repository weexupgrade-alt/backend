<?php

namespace App\Console\Commands\Sys\Sync;

use App\ReturnOrder;
use App\Services\Sales\AliExpressService;
use Illuminate\Console\Command;

class SyncAliOrdersInfo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:sync:ali-order-info';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步ali订单信息';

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
     * @return void
     */
    public function handle()
    {
        $this->info("[" . date('Y-m-d H:i:s') . "] " . "start script time : " . date('Y-m-d H:i:s'));

        $aliService = new AliExpressService();

        $params = [
            'storeCode'  => 'WMWHSE15',
            'locationID' => 'IL1',
        ];

        $orders = $aliService->getOrders($params);

        //        $json   = '{"asnlist":[{"sender":{"area":"Tennessee,Etowah","address":"1007 Brentwood Dr","zipcode":"37331","province":"Tennessee","linkName":"pler wah","city":"Etowah","mobile":"8326680699"},"orderNo":"test003","receiver":{"area":"New Jersey","address":"57 Industrial Rd, Building B-A, D & B Group","zipcode":" 7922","province":"New Jersey","linkName":"US-RTN-AE","city":"Berkeley Heights","mobile":""},"waybillNo":"794677205730","businessNo":"test003","asndetail":{"totalVolume":"0","volumeUnit":"","weightUnit":"","itemList":[{"volumeSummed":"0","itemQuantity":"1","itemType":"322","unitPrice":"173.35","lineNo":"1","itemDesc":"GKTINOO 2021 Summer New Style Sandals Female Summer With Wedges Open Toe Shoes White Shoes Comfortable Women\'s Shoes","putawayflag":"P1","itemImgUrl":"https://ae01.alicdn.com/kf/H41fddda34560442589747a96fe1cef14n.jpg","weightSummed":"0","itemCode":"10000008101570951"}],"totalWeight":"0","quantity":"1","priceUnit":"","ExpirationDate":"2021-11-20","totalPrice":"33.38"},"deliveryStoreCode":"IL1","asnNo":"P000000250"},{"sender":{"area":"Tennessee,Etowah","address":"1007 Brentwood Dr","zipcode":"37331","province":"Tennessee","linkName":"pler wah","city":"Etowah","mobile":"8326680699"},"orderNo":"test004","receiver":{"area":"New Jersey","address":"57 Industrial Rd, Building B-A, D & B Group","zipcode":" 7922","province":"New Jersey","linkName":"US-RTN-AE","city":"Berkeley Heights","mobile":""},"waybillNo":"794677206140","businessNo":"test004","asndetail":{"totalVolume":"0","volumeUnit":"","weightUnit":"","itemList":[{"volumeSummed":"0","itemQuantity":"1","itemType":"322","unitPrice":"173.35","lineNo":"1","itemDesc":"GKTINOO 2021 Summer New Style Sandals Female Summer With Wedges Open Toe Shoes White Shoes Comfortable Women\'s Shoes","putawayflag":"P1","itemImgUrl":"https://ae01.alicdn.com/kf/H41fddda34560442589747a96fe1cef14n.jpg","weightSummed":"0","itemCode":"10000008101570951"}],"totalWeight":"0","quantity":"1","priceUnit":"","ExpirationDate":"2021-11-20","totalPrice":"33.38"},"deliveryStoreCode":"IL1","asnNo":"P000000251"},{"sender":{"area":"Tennessee,Etowah","address":"1007 Brentwood Dr","zipcode":"37331","province":"Tennessee","linkName":"pler wah","city":"Etowah","mobile":"8326680699"},"orderNo":"8139646612492020_1","receiver":{"area":"New Jersey","address":"57 Industrial Rd, Building B-A, D & B Group","zipcode":" 7922","province":"New Jersey","linkName":"US-RTN-AE","city":"Berkeley Heights","mobile":""},"waybillNo":"794676564443","businessNo":"8139646612502020_1","asndetail":{"totalVolume":"0","volumeUnit":"","weightUnit":"","itemList":[{"volumeSummed":"0","itemQuantity":"1","itemType":"322","unitPrice":"173.35","lineNo":"1","itemDesc":"GKTINOO 2021 Summer New Style Sandals Female Summer With Wedges Open Toe Shoes White Shoes Comfortable Women\'s Shoes","putawayflag":"P1","itemImgUrl":"https://ae01.alicdn.com/kf/H41fddda34560442589747a96fe1cef14n.jpg","weightSummed":"0","itemCode":"10000008101570951"}],"totalWeight":"0","quantity":"1","priceUnit":"","ExpirationDate":"2021-11-20","totalPrice":"33.38"},"deliveryStoreCode":"IL1","asnNo":"P000000247"},{"sender":{"area":"California,Moreno valley","address":"15805 Avenida de Calma","zipcode":"92555","province":"California","linkName":"Chika Chinedu-Obi","city":"Moreno valley","mobile":"9514001505"},"orderNo":"8140151000537971","receiver":{"area":"New Jersey","address":"57 Industrial Rd, Building B-A, D & B Group","zipcode":" 7922","province":"New Jersey","linkName":"US-RTN-AE","city":"Berkeley Heights","mobile":"9514001505"},"waybillNo":"1Z14XF869093249170","businessNo":"8140151000547971","asndetail":{"totalVolume":"0","volumeUnit":"","weightUnit":"","itemList":[{"volumeSummed":"0","itemQuantity":"1","itemType":"36","unitPrice":"85.54","lineNo":"1","itemDesc":"Brass Tennis Bracelet AAA CZ 3mm 4mm 5mm 1 Row Cubic Zirconia Gold Silver Color Bracelet for Men Women Iced Out Hip Hop Jewelry","putawayflag":"P4","itemImgUrl":"https://ae01.alicdn.com/kf/H436aa9cf160745829643d4059e52782ay.jpg","weightSummed":"0","itemCode":"10000013432291683"}],"totalWeight":"0","quantity":"1","priceUnit":"","ExpirationDate":"2021-11-20","totalPrice":"14.22"},"deliveryStoreCode":"IL1","asnNo":"P000000270"},{"sender":{"area":"Tennessee,Etowah","address":"1007 Brentwood Dr","zipcode":"37331","province":"Tennessee","linkName":"pler wah","city":"Etowah","mobile":"8326680699"},"orderNo":"8139646612492020","receiver":{"area":"New Jersey","address":"57 Industrial Rd, Building B-A, D & B Group","zipcode":" 7922","province":"New Jersey","linkName":"US-RTN-AE","city":"Berkeley Heights","mobile":""},"waybillNo":"794676558676","businessNo":"8139646612502020","asndetail":{"totalVolume":"0","volumeUnit":"","weightUnit":"","itemList":[{"volumeSummed":"0","itemQuantity":"1","itemType":"322","unitPrice":"173.35","lineNo":"1","itemDesc":"GKTINOO 2021 Summer New Style Sandals Female Summer With Wedges Open Toe Shoes White Shoes Comfortable Women\'s Shoes","putawayflag":"P1","itemImgUrl":"https://ae01.alicdn.com/kf/H41fddda34560442589747a96fe1cef14n.jpg","weightSummed":"0","itemCode":"10000008101570951"}],"totalWeight":"0","quantity":"1","priceUnit":"","ExpirationDate":"2021-11-20","totalPrice":"33.38"},"deliveryStoreCode":"IL1","asnNo":"P000000246"}],"hasmore":false}';
        //        $orders = json_decode($json, true);
        //        dump($orders);
        if (!key_exists('asnlist', $orders)) {
            $this->info("[" . date('Y-m-d H:i:s') . "] " . "error : get order error!");

            return;
        }

        foreach ($orders['asnlist'] as $order) {
            $this->info("[" . date('Y-m-d H:i:s') . "] " . "get order info success: " . json_encode($order));

            $tracking = $order['waybillNo'];

            $this->info("[" . date('Y-m-d H:i:s') . "] " . "tracking : {$tracking}");

            $returnOrder = ReturnOrder::where('tracking_no', $tracking)->first();

            // 保存ali返回的订单信息
            if ($returnOrder) {
                $info          = $returnOrder->extend_info;
                $info['order'] = $order;

                $returnOrder->extend_info = $info;

                $returnOrder->save();

                $this->info("[" . date('Y-m-d H:i:s') . "] " . "Update tracking {$tracking} success!");

                continue;
            }

            $this->error("[" . date('Y-m-d H:i:s') . "] " . "error: Undefined tracking {$tracking} , please check");
        }
    }
}
