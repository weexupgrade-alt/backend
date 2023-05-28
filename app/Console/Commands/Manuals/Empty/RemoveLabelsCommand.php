<?php

namespace App\Console\Commands\Manuals\Empty;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RemoveLabelsCommand extends Command
{
    protected $signature = 'manuals:empty:remove-labels';

    protected $description = '清理 label 下的文件';

    public function handle()
    {
        //限制使用4G内存
        ini_set('memory_limit', '4G');

        // 遍历 label 目录
        $allFiles = \Storage::disk('labels')->files();
        foreach ($allFiles as $file) {
            \App\Helper::writeLog("remove_labels", "开始遍历，{$file}");

            // 如果是 PDF 文件，并且上次修改时间已有6个月了，移动到 pdf_bak 文件夹

            if (
                Str::contains($file, 'sort-image-of') &&
                (\Storage::disk('labels')->lastModified($file) + 3600 * 24 * 30 * 6) < time()
            ) {
                \Storage::disk('labels')->move($file, 'sort_bak/' . $file);
            }

            // 如果是 PDF 文件，并且上次修改时间已有6个月了，移动到 pdf_bak 文件夹
            if (
                Str::contains($file, '.pdf') &&
                (\Storage::disk('labels')->lastModified($file) + 3600 * 24 * 30 * 6) < time()
            ) {
                \App\Helper::writeLog("remove_labels", "距离上次修改已经6个月了，{$file}");
                \Storage::disk('labels')->delete($file);
            }

            // 如果是 label-image-of 文件，解析出里面的订单号，查询订单是否存在，如果不存在，则移动到 label_bak 文件夹
            if (Str::contains($file, 'label-image-of')) {
                $order_id = $this->getOrderId($file);
                if (Str::startsWith($order_id, "O8") || Str::startsWith($order_id, "V8")) {
                    $order = \DB::table('outbound_orders')->where('orderId', $order_id)->first();
                } elseif (Str::startsWith($order_id, "B8")) {
                    $order = \DB::table('bulk_outbound_orders')->where('orderId', $order_id)->first();
                } else {
                    $order = null;
                    \App\Helper::writeLog("remove_labels", "找不到订单号：" . $order_id);
                }
                //如果订单状态是完成，并且创建时间在6个月以上，则移动到 label_back 下
                if (
                    $order && $order->state == 'finished' &&
                    (strtotime($order->created_at) + 3600 * 24 * 30 * 6) < time()
                ) {
                    \App\Helper::writeLog("remove_labels", "订单已经完成六个月了，{$file}");
                    \Storage::disk('labels')->delete($file);
                }
            }
        }
    }

    private function getOrderId($file)
    {
        $arr = explode("-", $file);
        //最后一个是订单号
        $last = end($arr);
        $last_arr = explode(".", $last);
        $order_id = $last_arr[0];
        return $order_id;
    }
}
