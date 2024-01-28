<?php

namespace App\Console\Commands\Ones\Temp\Export;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\OrderAddress;
use App\OutboundOrder;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ExportBulkOutboundOrderHandleData extends Command
{
    protected $signature = 'ones:temp:export:bulk-outbound-order-handle-data';

    // docker cp 命令
    // docker cp zipto_php_fpm_1:/var/www/webapp/storage/24-01-01-24-01-22_BULK_FedEx_GRD.csv /tmp/24-01-01-24-01-22_BULK_FedEx_GRD.csv
    // docker cp php_main:/var/www/webapp/storage/24-01-01-24-01-22_BULK_FedEx_GRD.csv /tmp/24-01-01-24-01-22_BULK_FedEx_GRD.csv
    protected $description = '根据订单条件导出大宗订单，加个查询出来的订单数据，包括但不限于订单费用，订单收货地址信息，具体导出路径在文件27行设置，后续使用docker cp 复制出来，通过堡垒机下载';

    public function handle()
    {
        try {
            // 获取所有仓库
            $warehouses = Warehouse::all();
            // 将仓库id 作为key重新整理数组
            $warehouses = $warehouses->keyBy('id')->toArray();

            $header = "仓库,用户ID,订单ID,追踪号,收件邮编,收件城市,收件省份,长,宽,高,重量,费用总金额,运费,签收费,处理费,超长附加费,旺季附加费,超大件附加费,偏远地址附加费,包材费,超重附加费,运费附加费,住宅地址附加费,自提费,换标费,品类费\n";
            $filePath = storage_path() . '/24-01-01-24-01-22_BULK_FedEx_GRD.csv';

            file_put_contents($filePath, $header, FILE_APPEND);

            $timeBetween = ['2024-01-01 00:00:00', '2024-01-22 23:59:59'];
            $shippingChannelKey = 'FedEx_GRD';

            // 拿取总数量
            // 创建进度条
            $count = BulkOutboundOrderDelivery::query()
                ->whereBetween('created_at', $timeBetween)
                ->where('shipping_channel_key', $shippingChannelKey)
                ->count();
            $bar = $this->output->createProgressBar($count);

            BulkOutboundOrderDelivery::query()
                ->whereBetween('created_at', $timeBetween)
                ->where('shipping_channel_key', $shippingChannelKey)
                ->with('shipTo')
                ->chunkById(1000, function ($rows) use ($filePath, $warehouses, $bar) {
                    /** @var BulkOutboundOrderDelivery $row */
                    foreach ($rows as $row) {
                        // 拿取对应大宗订单
                        $order = BulkOutboundOrder::query()->find($row->order_id);
                        if (is_null($order)) {
                            continue;
                        }
                        if ($order->state != BulkOutboundOrder::STATE_FINISHED) {
                            continue;
                        }

                        // 拼接数据，
                        $tempData = [
                            'warehouseId' => $warehouses[$order->warehouse_id]['code'],
                            'orderId' => $order->orderId,
                            'userId' => $order->user_id,
                            'trackingNo' => '',
                            'actualLength' => 0,
                            'actualWidth' => 0,
                            'actualHeight' => 0,
                            'actualWeight' => 0,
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
                            'ziti' => 0,
                            'huanbiao' => 0,
                            'pinlei' => 0,
                        ];
                        // 查找收件地址
                        /** @var OrderAddress $shipTo */
                        $shipTo = $row->shipTo;
                        // 城市
                        $city = '';
                        // 省份
                        $state = '';
                        $postal_code = '';

                        if (!is_null($shipTo)) {
                            // 城市
                            $city = $shipTo->city;
                            // 省份
                            $state = $shipTo->state;
                            $postal_code = $shipTo->postal_code;
                        }

                        $tempData['postalCode'] = $postal_code;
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
                            '自提费' => 'ziti',
                            '换标费' => 'huanbiao',
                            '品类费' => 'pinlei',
                        ];
                        // 拿取订单费用条目
                        $pricesTable = $order->price_table;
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
                        $str = $tempData['warehouseId'] . ',' . $tempData['userId'] . ',' . $tempData['orderId'] . ',' . $tempData['trackingNo'] . "\t" . ',' . $tempData['postalCode'] . ',' . $tempData['city'] . ',' . $tempData['state'] . ',' . $tempData['actualLength'] . ',' . $tempData['actualWidth'] . ',' . $tempData['actualHeight'] . ',' . $tempData['actualWeight'] . ',' . $tempData['sum'] . ',' . $tempData['yunfei'] . ',' . $tempData['qianshou'] . ',' . $tempData['chuli'] . ',' . $tempData['chaochang'] . ',' . $tempData['wangji'] . ',' . $tempData['chaoda'] . ',' . $tempData['pianyuan'] . ',' . $tempData['baocai'] . ',' . $tempData['chaozhong'] . ',' . $tempData['yunfeifujia'] . ',' . $tempData['zhuzhaidizhi'] . ',' . $tempData['ziti'] . ',' . $tempData['huanbiao'] . ',' . $tempData['pinlei'] . "\n";
                        file_put_contents($filePath, $str, FILE_APPEND);

                        // 拿取箱子内数据，拼接追踪号和尺寸规格数据
                        foreach ($row->boxes as $box) {
                            $packingMaterial = $box->packing_material;
                            $length = 0;
                            $width = 0;
                            $height = 0;
                            if (!is_null($packingMaterial)) {
                                $length = $packingMaterial->length;
                                $width = $packingMaterial->width;
                                $height = $packingMaterial->height;
                            }

                            $str = ',,,' . $box->tracking_no . "\t,,,," . $length . ',' . $width . ',' . $height . ',' . $box->weight . ",,,,,,,,,,,,,,,,\n";
                            file_put_contents($filePath, $str, FILE_APPEND);
                        }

                        $bar->advance();
                    }
                });
            $bar->finish();
            echo PHP_EOL;
        } catch (\Throwable $e) {
            echo $e->getMessage();
            echo PHP_EOL;
            print_r($e->getTraceAsString());
        }
    }
}
