<?php

namespace App\Console\Commands\Ones\Temp\Export;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Console\Command;

class ExportOutboundOrderHandleData extends Command
{
    protected $signature = 'ones:temp:export:outbound-order-handle-data';

    // docker cp 命令
    // docker cp zipto_php_fpm_1:/var/www/webapp/storage/23-11-16-23-11-30_FedEx_GRD_LARGE_2.csv /tmp/temp_zpc_1.csv
    protected $description = '根据订单条件导出订单，加个查询出来的订单数据，包括但不限于订单费用，订单收货地址信息，具体导出路径在文件27行设置，后续使用docker cp 复制出来，通过堡垒机下载';

    public function handle()
    {
        try {
            // 获取所有仓库
            $warehouses = Warehouse::all();
            // 将仓库id 作为key重新整理数组
            $warehouses = $warehouses->keyBy('id')->toArray();

            $header = "仓库,用户ID,订单ID,追踪号,收件邮编,收件城市,收件省份,长,宽,高,重量,费用总金额,运费,签收费,处理费,超长附加费,旺季附加费,超大件附加费,偏远地址附加费,包材费,超重附加费,运费附加费,住宅地址附加费\n";
            $filePath = storage_path() . '/23-11-16-23-11-30_FedEx_GRD_LARGE_2.csv';

            file_put_contents($filePath, $header, FILE_APPEND);

            $timeBetween = ['2023-11-16 00:00:00', '2023-11-30 23:59:59'];
            $shippingChannelKey = 'FedEx_GRD_LARGE';

            $orderCount = OutboundOrder::query()
                ->where([
                    'shipping_channel_key' => $shippingChannelKey,
                    'state' => 'finished',
                ])
                ->whereBetween('scan_order_at', $timeBetween)
                ->count();

            // 创建进度条
            $bar = $this->output->createProgressBar($orderCount);

            OutboundOrder::query()
                ->where([
                    'shipping_channel_key' => $shippingChannelKey,
                    'state' => 'finished',
                ])
                ->whereBetween('scan_order_at', $timeBetween)
                ->with('shipTo')
                ->chunkById(1000, function ($rows) use ($bar, $filePath, $warehouses) {
                    foreach ($rows as $order) {
                        $bar->advance();
                        // 拼接数据，
                        $tempData = [
                            'warehouseId' => $warehouses[$order->warehouse_id]['code'],
                            'orderId' => $order->orderId,
                            'userId' => $order->user_id,
                            'trackingNo' => $order->tracking_no,
                            'actualLength' => $order->charged_meta['length'],
                            'actualWidth' => $order->charged_meta['width'],
                            'actualHeight' => $order->charged_meta['height'],
                            'actualWeight' => $order->charged_meta['weight'],
                            'yunfei' => 0,
                            'qianshou' => 0,
                            'chuli' => 0,
                            'chaochang' => 0,
                            'wangji' => 0,
                            'chaoda' => 0,
                            'pianyuan' => 0,
                            'baocai' => 0,
                            'chaozhong' => 0,
                            'yunfeifujia' => 0,
                            'zhuzhaidizhi' => 0,
                        ];
                        // 查找收件地址
                        $shipTo = $order->shipTo;
                        // 邮编
//            $postalCode = $shipTo->postal_code;
                        // 城市
                        $city = $shipTo->city;
                        // 省份
                        $state = $shipTo->state;

                        $tempData['postalCode'] = $shipTo->postal_code;
                        $tempData['city'] = str_replace(",", "", $city);
                        $tempData['state'] = $state ?: '';

                        $priceNameList = [
                            '运费' => 'yunfei',
                            '签收费' => 'qianshou',
                            '处理费' => 'chuli',
                             '超长附加费' => 'chaochang',
                            '旺季附加费' => 'wangji',
                            '超大件附加费' => 'chaoda',
                            '偏远地址附加费' => 'pianyuan',
                            '包材费' => 'baocai',
                            '超重附加费' => 'chaozhong',
                            '运费附加费' => 'yunfeifujia',
                            '住宅地址附加费' => 'zhuzhaidizhi',
                        ];
                        // 拿取订单费用条目
                        $pricesTable = $order->prices_table;
                        // 总额
                        $sum = $pricesTable['sum'];
                        $tempData['sum'] = $sum;
                        foreach ($pricesTable['items'] as $priceItem) {
                            $name = $priceItem['name'];
                            if (!in_array($name, array_keys($priceNameList))) {
                                throw new LogicException($name . '不在费用对照表');
                            }
                            $price = $priceItem['price'];
                            $key = $priceNameList[$name];
                            $tempData[$key] = $price;
                        }
                        $str = $tempData['warehouseId'] . ',' . $tempData['userId'] . ',' . $tempData['orderId'] . ',' . $tempData['trackingNo'] . "\t" . ',' . $tempData['postalCode'] . ',' . $tempData['city'] . ',' . $tempData['state'] . ',' . $tempData['actualLength'] . ',' . $tempData['actualWidth'] . ',' . $tempData['actualHeight'] . ',' . $tempData['actualWeight'] . ',' . $tempData['sum'] . ',' . $tempData['yunfei'] . ',' . $tempData['qianshou'] . ',' . $tempData['chuli'] . ',' . $tempData['chaochang'] . ',' . $tempData['wangji'] . ',' . $tempData['chaoda'] . ',' . $tempData['pianyuan'] . ',' . $tempData['baocai'] . ',' . $tempData['chaozhong'] . ',' . $tempData['yunfeifujia'] . ',' . $tempData['zhuzhaidizhi'] . "\n";
                        file_put_contents($filePath, $str, FILE_APPEND);
                    }
                });

            $bar->finish();
        } catch (\Throwable $e) {
            echo $e->getMessage();
            echo PHP_EOL;
            print_r($e->getTraceAsString());
        }


//        $data = [];
//        foreach ($orderList as $order) {
//            // 拼接数据，
//            $tempData = [
//                'warehouseId' => $order->warehouse_id,
//                'orderId' => $order->orderId,
//                'userId' => $order->user_id,
//                'trackingNo' => $order->tracking_no,
//                'actualLength' => $order->charged_meta['length'],
//                'actualWidth' => $order->charged_meta['width'],
//                'actualHeight' => $order->charged_meta['height'],
//                'actualWeight' => $order->charged_meta['weight'],
//                'yunfei' => 0,
//                'qianshou' => 0,
//                'chuli' => 0,
//                'chaochang' => 0,
//                'wangji' => 0,
//                'chaoda' => 0,
//                'pianyuan' => 0,
//                'baocai' => 0,
//                'chaozhong' => 0,
//                'yunfeifujia' => 0,
//                'zhuzhaidizhi' => 0,
//            ];
//            // 查找收件地址
//            $shipTo = $order->shipTo;
//            // 邮编
////            $postalCode = $shipTo->postal_code;
//            // 城市
//            $city = $shipTo->city;
//            // 省份
//            $state = $shipTo->state;
//
//            $tempData['postalCode'] = $shipTo->postal_code;
//            $tempData['city'] = str_replace(",", "", $city);
//            $tempData['state'] = $state ? : '';
//
//            $priceNameList = [
//                '运费' => 'yunfei',
//                '签收费' => 'qianshou',
//                '处理费' => 'chuli',
//                '超长附加费' => 'chaochang',
//                '旺季附加费' => 'wangji',
//                '超大件附加费' => 'chaoda',
//                '偏远地址附加费' => 'pianyuan',
//                '包材费' => 'baocai',
//                '超重附加费' => 'chaozhong',
//                '运费附加费' => 'yunfeifujia',
//                '住宅地址附加费' => 'zhuzhaidizhi',
//            ];
//            // 拿取订单费用条目
//            $pricesTable = $order->prices_table;
//            // 总额
//            $sum = $pricesTable['sum'];
//            $tempData['sum'] = $sum;
//            foreach ($pricesTable['items'] as $priceItem) {
//                $name = $priceItem['name'];
//                if (!in_array($name, array_keys($priceNameList))) {
//                    throw new LogicException($name . '不在费用对照表');
//                }
//                $price = $priceItem['price'];
//                $key = $priceNameList[$name];
//                $tempData[$key] = $price;
//            }
//            $data[] = $tempData['warehouseId'] . ',' . $tempData['userId'] . ',' . $tempData['orderId'] . ',' . $tempData['trackingNo'] . ',' . $tempData['postalCode'] . ',' . $tempData['city'] . ',' . $tempData['state'] . ',' . $tempData['actualLength'] . ',' . $tempData['actualWidth'] . ',' . $tempData['actualHeight'] . ',' . $tempData['actualWeight'] . ',' . $tempData['sum'] . ',' . $tempData['yunfei'] . ',' . $tempData['qianshou'] . ',' . $tempData['chuli'] . ',' . $tempData['chaochang'] . ',' . $tempData['wangji'] . ',' . $tempData['chaoda'] . ',' . $tempData['pianyuan'] . ',' . $tempData['baocai'] . ',' . $tempData['chaozhong'] . ',' . $tempData['yunfeifujia'] . ',' . $tempData['zhuzhaidizhi'];
//        }
//
//        $data = implode(PHP_EOL, $data);
//        echo $data;
//        echo PHP_EOL;
    }
}
