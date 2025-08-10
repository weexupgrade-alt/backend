<?php

namespace App\Console\Commands\Ones\Release\InboundOrder;

use App\InboundOrderBox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class HandleInboundBoxTrackingAt extends Command
{
    protected $signature = 'one:release:handle-inbound-box-tracking-at {--save=0}';

    protected $description = '处理头程箱子签收时间';

    public function handle()
    {
        $query = InboundOrderBox::query()
            ->whereNotNull('tracking_no');
        $count = $query->count();
        $bar = $this->output->createProgressBar($count);

        // 这里分两种情况处理，如果当前箱子还是签收状态的话，那么tracking签收时间就是当前updated_at的时间
        $query->chunkById(1000, function ($boxes) use ($bar) {
            /** @var InboundOrderBox $box */
            foreach ($boxes as $box) {
                $bar->advance();

                if ($box->state == InboundOrderBox::STATE_RECEIVED) {
                    $box->tracking_at = $box->updated_at;
                    if ($box->isDirty()) {
                        $box->save();
                    }
                    continue;
                }
                // 如果是已经上架了的话，那么就要去查找审计记录，找到当时箱子签收的时间。
                $id = $box->id;
                $modelName = 'App\InboundOrderBox';
                // 使用sql 语句去查询 aaudits_2025 表
                $sql = "select * from audits_2025 where auditable_id = '{$id}' and auditable_type = '{$modelName}' order by created_at desc";
                $audits = DB::select($sql);
                // 开始挨着查看
                foreach ($audits as $audit) {
                    $oldValues = json_decode($audit->old_values, true);
                    $newValues = json_decode($audit->new_values, true);
                    if (in_array('tracking_no', array_keys($oldValues)) && in_array('tracking_no', array_keys($newValues))) {
                        // 找到的时候，那么就获取这个时间
                        $box->tracking_at = $audit->created_at;
                        if ($box->isDirty()) {
                            $box->save();
                            break;
                        }
                    }
                }
            }
        });

        $bar->finish();
        echo PHP_EOL;
    }
}
// @codingStandardsIgnoreEnd
