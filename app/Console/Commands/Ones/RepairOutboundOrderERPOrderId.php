<?php

namespace App\Console\Commands\Ones;

use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class RepairOutboundOrderERPOrderId extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:repair-outbound-Order-erp_order_id {--confirm=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复出库单 erp_order_id 因后台二次修改导致的覆盖为 null';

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
     * @return int
     */
    public function handle()
    {
        // 使用查询构造器查询，避免使用大量内存导致内存溢出
        DB::statement('SET statement_timeout = 0;');
        $confirm = (string)$this->option('confirm') === '1';

        $total = DB::table('outbound_orders')
            ->whereIn('order_type', ['outbound_order', 'customer_label', 'bill_to_third'])
            ->whereNull('deleted_at')
            ->whereNull('erp_name')
            ->whereNull('erp_order_id')
            ->where('created_at', '>', '2025-04-01 00:00:00')
            ->count();

        $bar = $this->output->createProgressBar($total);
        $bar->start();
        $this->line("订单总数 {$total} ");
        $this->line("开始修复出库单 erp_order_id 和 erp_name 字段");
        $count = 0;
        $toRepair = [];
        // 查询符合条件的出库单：4月1号以后，未软删，erp_name 和 erp_order_id 为空
        DB::table('outbound_orders')
            ->whereIn('order_type', ['outbound_order', 'customer_label', 'bill_to_third'])
            ->whereNull('deleted_at')
            ->whereNull('erp_name')
            ->whereNull('erp_order_id')
            ->where('created_at', '>', '2025-04-01 00:00:00')
            ->select(['id', 'erp_name', 'erp_order_id'])
            ->orderBy('id')
            ->chunkById(3000, function ($orders) use (&$count, $confirm, $bar, &$toRepair) {
                $orderIds = array_column($orders->toArray(), 'id');
                // 批量查询审计记录
                $auditsRaw = DB::table('audits_2025')
                    ->select(['auditable_id', 'old_values'])
                    ->whereIn('auditable_id', $orderIds)
                    ->whereIn('auditable_type', ['App\\OutboundOrder', 'App\\BulkOutboundOrder'])
                    ->where('event', 'updated')
                    ->whereNotNull('user_type')
                    ->whereRaw("new_values::jsonb @> '{\"erp_name\": null, \"erp_order_id\": null}'::jsonb")
                    ->orderByDesc('created_at')
                    ->get();

                $audits = [];
                foreach ($auditsRaw as $audit) {
                    if (!isset($audits[$audit->auditable_id])) {
                        $audits[$audit->auditable_id] = $audit;
                    }
                }
                unset($auditsRaw);

                foreach ($orders as $order) {
                    $order = (array)$order;
                    $audit = $audits[$order['id']] ?? null;
                    if (!$audit) {
                        $bar->advance();
                        continue;
                    }

                    $old_values = json_decode($audit->old_values, true);
                    if (!$old_values) {
                        $bar->advance();
                        continue;
                    }
                    // 已存在 erp_order_id 不需要修复
                    if ($order['erp_order_id']) {
                        $bar->advance();
                        continue;
                    }

                    $updated = false;

                    if (isset($old_values['erp_order_id']) && $old_values['erp_order_id'] !== null) {
                        $order['erp_order_id'] = $old_values['erp_order_id'];
                        $updated = true;
                    }
                    if (isset($old_values['erp_name']) && $old_values['erp_name'] !== null) {
                        $order['erp_name'] = $old_values['erp_name'];
                        $updated = true;
                    }

                    if ($updated) {
                        $this->line("修复订单 {$order['id']}：erp_order_id => {$order['erp_order_id']}, erp_name => {$order['erp_name']}");
                        $count++;
                        if ($confirm) {
                            $toRepair[] = ['id' => $order['id'], 'erp_order_id' => $order['erp_order_id'], 'erp_name' => $order['erp_name']];
                        }
                    }
                    unset($audit, $old_values, $audits[$order['id']]);
                    unset($order);
                    gc_collect_cycles();
                    $bar->advance();

                    if ($confirm && count($toRepair) >= 1000) {
                        $ids = array_column($toRepair, 'id');
                        $models = OutboundOrder::query()
                            ->select(['id', 'erp_order_id', 'erp_name'])
                            ->whereIn('id', $ids)
                            ->get()
                            ->keyBy('id');
                        foreach ($toRepair as $item) {
                            if (isset($models[$item['id']])) {
                                $model = $models[$item['id']];
                                $model->erp_order_id = $item['erp_order_id'];
                                $model->erp_name = $item['erp_name'];
                                $model->save();
                                unset($model);
                            }
                        }
                        $toRepair = [];
                        gc_collect_cycles();
                        unset($models, $ids);
                        $this->line("修复订单-1000-------");
                    }
                }
                unset($orders, $orderIds, $audits);
                gc_collect_cycles();
            });

        if ($confirm && count($toRepair) > 0) {
            // 拆分为每 500 条一个小批次，分批查询和更新，降低内存占用
            $chunks = array_chunk($toRepair, 500);
            foreach ($chunks as $batch) {
                $ids = array_column($batch, 'id');
                $models = OutboundOrder::query()
                    ->select(['id', 'erp_order_id', 'erp_name'])
                    ->whereIn('id', $ids)
                    ->get()
                    ->keyBy('id');
                foreach ($batch as $item) {
                    if (isset($models[$item['id']])) {
                        $model = $models[$item['id']];
                        $model->erp_order_id = $item['erp_order_id'];
                        $model->erp_name = $item['erp_name'];
                        $model->save();
                        unset($model);
                    }
                }
                gc_collect_cycles();
                unset($models, $ids);
                $this->line("修复订单-500-------");
            }
            $toRepair = [];
            gc_collect_cycles();
        }

        $bar->finish();
        $this->newLine();

        $this->line("修复完成，共处理 {$count} 个订单");
        return 0;
    }
}
// @codingStandardsIgnoreEnd
