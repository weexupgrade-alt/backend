<?php

namespace App\Console\Commands\Ones\BulkSmallMerge\OutboundOrder;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * 检查小包和大宗bulk_outbound_orders表数据到outbound_orders表
 */
class MergeBulkOutboundOrdersToOutboundTable extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:bulk-small-merge:merge-bulk-outbound-orders-to-outbound-table';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '一次性检查 bulk_outbound_orders表数据合并到outbound_orders表数据和关联数据';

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
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }

        //-- 创建tmp_bulk_outbound_order_ids新旧id临时表
        DB::statement("CREATE TEMPORARY TABLE tmp_bulk_outbound_order_ids as (
                select cast(meta ->>'originId' as bigint) as oid,id as nid from bulk_outbound_orders where meta ->>'originId' is not null);");
        DB::statement("create index idx_tmp_bulk_outbound_order_nid on tmp_bulk_outbound_order_ids(nid);");
        DB::statement("create index idx_tmp_bulk_outbound_order_oid on tmp_bulk_outbound_order_ids(oid);");
        $this->info('tmp_bulk_outbound_order_ids 临时表创建成功');

        $allStartTime = microtime(true);
        try {
            // -- 检查bulk_outbound_orders是否存在小于100000的id
            $count = DB::selectOne("
                select count(*) as totalcount from bulk_outbound_orders where id <100000000;
            ");
            if ($count->totalcount <= 0) {
                $this->info('bulk_outbound_orders 表检查存在小于100000的id正常');
            } else {
                $this->error('bulk_outbound_orders 表检查存在小于100000的id不正常', 'error');
            }

            // -- -- 检查 bulk_outbound_orders 的每一条数据，都已经写入 outbound_orders 表了 =>对比总数
            $oldCount = DB::selectOne("select count(*) as totalcount from bulk_outbound_orders;");
            $newCount = DB::selectOne("
               select count(*) as totalcount from outbound_orders where id in (select id from bulk_outbound_orders);
            ");
            if ($oldCount->totalcount == $newCount->totalcount) {
                $this->info('bulk_outbound_orders总数合并到outbound_orders总数 相等，before:' . $oldCount->totalcount . ' - after:' . $newCount->totalcount);
            } else {
                $this->error('bulk_outbound_orders总数合并到outbound_orders总数 不相等 fail:' . $oldCount->totalcount . ' - after:' . $newCount->totalcount, 'error');
            }

            //-- 检查outbound_orders里雪花新ID的数量
            $oldCount = DB::selectOne("select count(*) as totalcount from tmp_bulk_outbound_order_ids;");
            $newCount = DB::selectOne("
               select count(*) as totalcount from outbound_orders where id in (select nid from tmp_bulk_outbound_order_ids);
            ");
            if ($oldCount->totalcount == $newCount->totalcount) {
                $this->info('bulk_outbound_order和outbound_orders里雪花新ID的数量相等，before:' . $oldCount->totalcount . ' - after:' . $newCount->totalcount);
            } else {
                $this->error('bulk_outbound_order和outbound_orders里雪花新ID的数量相等 fail:' . $oldCount->totalcount . ' - after:' . $newCount->totalcount, 'error');
            }

            //关联表bulk_outbound_order_deliveries检查
            $count = DB::selectOne("
              select count(*) as totalcount from bulk_outbound_order_deliveries where order_id in (select oid from tmp_bulk_outbound_order_ids);
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表bulk_outbound_order_deliveries检查 正常');
            } else {
                $this->error('关联表bulk_outbound_order_deliveries检查不正常 fail:' . $count->totalcount, 'error');
            }

            //-- 关联表charge_details检查
            $count = DB::selectOne("
                select count(*) as totalcount from charge_details where chargeable_id in (select oid from tmp_bulk_outbound_order_ids)
                       and chargeable_type = 'App\BulkOutboundOrder';
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表charge_details检查 正常');
            } else {
                $this->error('关联表charge_details检查不正常 fail:' . $count->totalcount, 'error');
            }

            //-- 关联表state_machine_logs检查
            $count = DB::selectOne("
                select count(*) as totalcount from state_machine_logs where logable_id in (select oid from tmp_bulk_outbound_order_ids)
                        and logable_type = 'App\BulkOutboundOrder';
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表state_machine_logs检查 正常');
            } else {
                $this->error('关联表state_machine_logs检查不正常 fail:' . $count->totalcount, 'error');
            }

            //-- 关联表v2_warehouse_inventory_log_histories检查
            $count = DB::selectOne("
              select count(*) as totalcount from v2_warehouse_inventory_log_histories where order_id in (select oid from tmp_bulk_outbound_order_ids)
                                                            and data_type = 'bulk_commodity';
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表v2_warehouse_inventory_log_histories检查 正常');
            } else {
                $this->error('关联表v2_warehouse_inventory_log_histories检查不正常 fail:' . $count->totalcount, 'error');
            }

            // -- 关联表v2_warehouse_entry_boxes检查
            $count = DB::selectOne("
                select count(*) as totalcount from v2_warehouse_entry_boxes where order_id in (select oid from tmp_bulk_outbound_order_ids)
                                                and data_type = 'bulk_commodity';
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表v2_warehouse_entry_boxes检查 正常');
            } else {
                $this->error('关联表v2_warehouse_entry_boxes检查不正常 fail:' . $count->totalcount, 'error');
            }

            // -- 关联表user_bills检查
            $count = DB::selectOne("
                select count(*) as totalcount from  user_bills where order_id in (select oid from tmp_bulk_outbound_order_ids) and remark like '%大宗订单%';
            ");
            if ($count->totalcount <= 0) {
                $this->info('关联表user_bills检查 正常');
            } else {
                $this->error('关联表user_bills检查不正常 fail:' . $count->totalcount, 'error');
            }

            $this->info('总执行时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            $this->error('something error:' . $th->getMessage(), 'error');
        }

        DB::statement("drop table tmp_bulk_outbound_order_ids;");
        DB::statement("drop index IF EXISTS public.idx_tmp_bulk_outbound_order_nid;");
        DB::statement("drop index IF EXISTS public.idx_tmp_bulk_outbound_order_oid;");
        $this->info('tmp_bulk_outbound_order_ids 临时表清除成功');
    }
}
