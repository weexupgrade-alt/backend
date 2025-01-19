<?php

namespace App\Console\Commands\Ones\Release\Message;

use App\Message;
use Illuminate\Console\Command;

class HandleMessageOrderOnHistoryData extends Command
{
    protected $signature = 'one:release:message:handle-message-order-on-history-data {--type=1}';

    protected $description = '处理站内信数据库字段，订单、sku、barcode、tracking 等字段';

    public function handle()
    {
        // 要处理多个历史字段，首先来进行一个筛选
        // 此处不包含事务了，每次的数据处理都能实时的写入到数据库内
        // 先处理最近一年的数据，一年之前以及更久的数据，慢慢来跑
        $type = $this->option('type');

        if (!in_array($type, ["1", "2"])) {
            $this->error('请传递正确的 type');
            return 0;
        }
        $query = Message::query();
        if ($type == '1') {
            // 拿出来近一月的数据
            $query->where('created_at', '>=', now()->subMonth()->startOfDay());
        } else {
            $query->where('created_at', '<=', now()->subMonth()->startOfDay());
        }
//        $query->whereIn('template', [
//            'insufficient_balance_delivery',
//            'sku_insufficient',
//            'setting_sku_insufficient',
//            'new_transfer_log',
//            'transfer_log',
//            'entry_received',
//            'return_plan_processed',
//            'bulk_order_sub_box_processed',
//            'bulk_order_shipped',
//            'user_create_entry',
//            'user_create_bulk_entry',
//            'user_create_return_plan',
//            'bulk_to_common',
//            'commodity_to_bulk',
//            'user_bulk_discard',
//            'user_commodity_discard',
//            'return_plan_logged_entry_created',
//            'return_plan_error_created',
//            'user_create_count_request',
//            'user_create_return_plan_commodity',
//            'user_claim_return_plan',
//            'shipping_channel_changed',
//            'container_expire',
//            'bulk_order_reay_to_shipping',
//            'bulk_order_wait_to_shipping',
//            'client_commodity_change_type',
//        ]);
//        $query->where(function ($query) {
//            return $query->whereNull('order_no')
//                ->whereNull('tracking_no')
//                ->whereNull('SKU')
//                ->whereNull('barcode')
//                ->whereNull('original_barcode');
//        });
        $count = $query->count();

        $bar = $this->output->createProgressBar($count);
        $query->chunkById(1500, function ($items) use (&$bar) {
            foreach ($items as $item) {
                try {
                    $content = $item['content'];
                    $template = $item['template'];

                    // 修改分组
                    $config = config('message_template.' . $template);
                    if (!empty($config['group'])) {
                        $item->namespace = $config['group'];
                    } else {
                        $item->namespace = 'main';
                    }

                    $params = config('message_template.' . $template . '.params');
                    foreach ($params as $key => $value) {
                        // 如果为null，则不用处理
                        if ($value === null) {
                            continue;
                        }
                        $item->$key = $content[$value];
                    }
                    // 如果模型值有变动，那么则进行保存
                    if ($item->isDirty()) {
                        $item->save();
                    }
                    $bar->advance();
                } catch (\Exception $e) {
                    $this->warn('id：' . $item->id . '；错误内容：' . $e->getMessage() . '；line：' . $e->getLine());
                }
            }
        });
        $bar->finish();
        echo PHP_EOL;

        return 1;
    }
}
