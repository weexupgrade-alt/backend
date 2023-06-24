<?php

namespace App\Console\Commands\Manuals\Scan;

use Illuminate\Console\Command;
use App\Exceptions\LogicException;
use App\Helper;
use App\PackingMaterial;
use App\OutboundOrder;
use Illuminate\Support\Facades\DB;

class ScanOutboundOrder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:scan:outbound-order
    {--pid=0} {--weight=0} {--length=0} {--width=0} {--height=0} {--materialid=0} {--isValidateShippingChannel=1} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '指定出库单至扫描出库完成';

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
        $pid = $this->option('pid');
        $materialId = $this->option('materialid');
        $weight = $this->option('weight');
        $length = $this->option('length');
        $width = $this->option('width');
        $height = $this->option('height');
        $isValidateShippingChannel = (bool)$this->option('isValidateShippingChannel');

        $order = OutboundOrder::find($this->option('pid'));

        if (!$order) {
            $this->warn('订单：' . $pid . '-不存在');
            Helper::writeLog('scan_outbound_order', '订单：' . $pid . '-不存在');
            return;
        }

        if (OutboundOrder::STATE_SORTED != $order->state) {
            $this->warn('订单：' . $pid . '-状态为-' . $order->state . '-不支持扫描出库');
            Helper::writeLog('scan_outbound_order', '订单：' . $pid . '-状态为-' . $order->state . '-不支持扫描出库');
            return;
        }

        // PAC_SS 渠道,未填写价格不允许执行扣费
        if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
            $this->warn("订单：" . $pid . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
            Helper::writeLog('scan_outbound_order', "订单：" . $pid . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
            return false;
        }

        if ($weight == 0) {
            $weight = $order->weight;
            $this->line("未指定重量，使用订单默认重量$weight");
        }
        if ($length == 0) {
            $length = $order->length;
            $this->line("未指定长度，使用订单默认长度$length");
        }
        if ($width == 0) {
            $width = $order->width;
            $this->line("未指定宽度，使用订单默认宽度$width");
        }
        if ($height == 0) {
            $height = $order->height;
            $this->line("未指定高度，使用订单默认高度$height");
        }

        if (!$isValidateShippingChannel) {
            $this->line('不验证渠道限制');
            Helper::writeLog('scan_outbound_order', '订单：' . $pid . '-' . $order->state . '-不验证渠道限制');
        }

        try {
            $res = DB::transaction(function () use ($order, $weight, $length, $width, $height, $materialId, $isValidateShippingChannel, $pid) {
                if ($weight > pow(10, 8) || $height > pow(10, 8) || $width > pow(10, 8) || $length > pow(10, 8)) {
                    throw new LogicException('长宽高、重量的最大值为100,000,000. 请检查是否超出最大值.');
                }

                if ($order->getShippingChannel()->getAttribute('disabled') == 'true') {
                    throw new LogicException($order->shipping_channel_key . '渠道不可用 请选择其他渠道');
                }

                $order->validateOrderItems();
                if ($isValidateShippingChannel) {
                    $order->validateShippingChannel(true, [
                        'width' => $width,
                        'length' => $length,
                        'height' => $height,
                        'weight' => $weight,
                    ]);
                }

                if ($materialId == 0 && $order->is_package) {
                    $this->error('请选择包材');
                    Helper::WriteLog('scan_outbound_order', '订单：' . $pid . '请选择包材');

                    return false;
                }

                if ($this->option('save') == 0) {
                    return;
                }

                $material = PackingMaterial::find($materialId);

                if ($material) {
                    $order->packing_charge = $material->charge;
                    $order->actual_height = $material->height;
                    $order->actual_width = $material->width;
                    $order->actual_length = $material->length;
                    $order->package_id = $material->id;
                } else {
                    $order->packing_charge = 0;
                    $order->package_id = 0;
                }

                $order->actual_weight = $weight;
                $order->actual_length = $length;
                $order->actual_width = $width;
                $order->actual_height = $height;

                // 扫描出库，无法计算运费运费的订单，抛出提示信息
                if (!isset($order->priceTable['sum'])) {
                    throw new LogicException('订单无法计算价格');
                }

                // 保存扫码出库完成时间
                $order->scan_order_at = \Carbon\Carbon::now();
                $order->dimension_unit = 'cm';
                $order->save();

                $order->changeState(Outboundorder::STATE_UNCHARGED);
                $order->checkFinish($isValidateShippingChannel);

                return true;
            });

            if ($res) {
                $this->info('订单：' . $pid . '扫描出库成功');
                Helper::WriteLog('scan_outbound_order', '订单：' . $pid . '扫描出库成功');
            }
        } catch (\Throwable $th) {
            $this->error('订单：' . $pid . '扫描出库失败-' . $th->getMessage());
            Helper::WriteLog('scan_outbound_order', '订单：' . $pid . '扫描出库失败-' . $th->getMessage());
            throw $th;
        }
    }
}
