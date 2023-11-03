<?php

namespace App\Console\Commands\Ones\Temp\Export;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use Illuminate\Console\Command;

class ExportOutboundOrderHandleData extends Command
{
    protected $signature = 'ones:temp:export:outbound-order-handle-data';

    protected $description = '根据订单条件导出订单，加个查询出来的订单数据，包括但不限于订单费用，订单收货地址信息，具体导出信息查看$header表头信息，导出数据为输出到屏幕上，复制粘贴手动制作csv文件，所以大批量的查询要么修改脚本输出到一个文件，要么分批次查询';

    public function handle()
    {
        $orderList = OutboundOrder::query()
            ->where([
                'shipping_channel_key' => 'FedEx_GRD',
                'state' => 'finished',
            ])
            ->whereBetween('created_at', ['2022-01-01 00:00:00', '2022-12-31 23:59:59'])
            ->get();

        $header = '仓库ID,用户ID,订单ID,追踪号,收件邮编,收件城市,收件省份,长,宽,高,重量,费用总金额,运费,签收费,处理费,超长附加费,旺季附加费,超大件附加费,偏远地址附加费,包材费,超重附加费,运费附加费';
        echo $header . PHP_EOL;
        $data = [];
        foreach ($orderList as $order) {
            // 拼接数据，
            $tempData = [
                'warehouseId' => $order->warehouse_id,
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
            $tempData['city'] = $city;
            $tempData['state'] = $state;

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
            $data[] = $tempData['warehouseId'] . ',' . $tempData['userId'] . ',' . $tempData['orderId'] . ',' . $tempData['trackingNo'] . ',' . $tempData['postalCode'] . ',' . $tempData['city'] . ',' . $tempData['state'] . ',' . $tempData['actualLength'] . ',' . $tempData['actualWidth'] . ',' . $tempData['actualHeight'] . ',' . $tempData['actualWeight'] . ',' . $tempData['sum'] . ',' . $tempData['yunfei'] . ',' . $tempData['qianshou'] . ',' . $tempData['chuli'] . ',' . $tempData['chaochang'] . ',' . $tempData['wangji'] . ',' . $tempData['chaoda'] . ',' . $tempData['pianyuan'] . ',' . $tempData['baocai'] . ',' . $tempData['chaozhong'] . ',' . $tempData['yunfeifujia'];
        }

        $data = implode(PHP_EOL, $data);
        echo $data;
        echo PHP_EOL;
    }
}
