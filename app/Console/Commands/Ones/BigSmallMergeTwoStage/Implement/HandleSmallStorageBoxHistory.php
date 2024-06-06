<?php

namespace App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement;

use App\WarehousesStorage;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HandleSmallStorageBoxHistory extends Command
{
    protected $signature = 'ones:big-small-merge-two-stage:implement:handle-small-storage-box-history';

    protected $description = '处理小包储位箱子历史数据';

    public $chunkNum = 2000;
    public function handle()
    {
        DB::transaction(function () {
            // 防止超时
            DB::statement('set statement_timeout=0 ');
            $this->info('开始准备小包储位箱子处理历史数据');

            // 直接插入会导致自增字段的冲突，在这里全部都查询一遍，生成雪花id，在重新插入到数据表
            $query = WarehousesStorage::query()
                ->whereNotNull('commodity_id');

            $count = $query->count();

            $bar = $this->output->createProgressBar($count);

            $insertData = [];

            // 每次2000条数据，小火烹饪
            $query->chunkById($this->chunkNum, function ($rows) use (&$bar, &$insertData) {
                foreach ($rows as $row) {
                    // 生成雪花 id
                    $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                    $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                    $insertData[] = [
                        'id' => $snowflake->id(),
                        'data_type' => $row->data_type,
                        'container_id' => $row->id,
                        'tracking_no' => 'commodity-' . $row->commodity_id,
                        'storage_area' => $row->storage_area,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                        'commodity_id' => $row->commodity_id,
                        'warehouse_id' => $row->warehouse_id,
                        'container_id2' => $row->container_id,
                        'model' => $row,
                    ];
                    $bar->advance();
                }
            });

            echo PHP_EOL;
            // 这里要循环插入，直接插入会导致超时
            $insertNum = 500;
            collect($insertData)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                // 去除干扰字段
                $datas = $chunk->toArray();
                foreach ($datas as $key => $value) {
                    unset(
                        $datas[$key]['warehouse_id'],
                        $datas[$key]['commodity_id'],
                        $datas[$key]['container_id2'],
                        $datas[$key]['model']
                    );
                }
                DB::table('v2_warehouses_storage_boxes')->insert($datas);
            });

            $this->info('数据批量插入映射表完毕');

            $this->info('现在开始批量去更新小包批次表（储位箱子商品表）里面对应的小包 box_id');

            // 第二个进度条
            $bar2 = $this->output->createProgressBar(count($insertData));
            foreach ($insertData as $item) {
                // 储位model，去拿取对应批次。
                $model = $item['model'];
            }
            // 放弃 直接sql 的方案，改为程序执行

            $sql2 = <<<SQL
update  v2_warehouses_storage_box_commodities as box_commodity set box_id=box.id
from 
    (
        select 
            b.id,
            a.commodity_id,
            a.warehouse_id,
            a.storage_area 
        from
            v2_warehouses_storages as a
        left join
                v2_warehouses_storage_boxes as b on a.data_type=b.data_type and a.id=b.container_id
        where 
            a.data_type='commodity' and a.commodity_id is not null and a.release_at is null
    ) as box
where box_commodity.data_type='commodity' and box_commodity.mounted_count >0
  and box_commodity.commodity_id=box.commodity_id and box_commodity.warehouse_id=box.warehouse_id and box_commodity.storage_area=box.storage_area;
SQL;
            // 执行sql
            $this->line('执行sql为：' . $sql2);
            DB::unprepared($sql2);
            $this->info('sql 执行完毕');
            $this->info('小包批次表box_id 更新完毕');
        });
    }
}
