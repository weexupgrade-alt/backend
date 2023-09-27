<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class InitStorageAreaField extends Command
{
    protected $signature = 'ones:warehouse3:init-storage-area-field';

    protected $description = '储位3.0上线后，所有涉及到区域的字段，都设置为流通区';

    public $chunkCount = 1000;
    public function handle()
    {
        // 先看下哪些表新增了 storage_area 字段
        $tables = [
            WarehouseInventoryLog::class,
            WarehousesStorageCommodity::class,
        ];

        foreach ($tables as $table) {
            // 开始处理表
            $this->info('开始处理：' . $table);
            $count = $table::query()->count();
            $bar = $this->output->createProgressBar($count);
            // 每个变单独处理
            $table::query()->chunkById($this->chunkCount, function ($rows) use ($bar) {
                foreach ($rows as $row) {
                    $row->storage_area = Warehouse::AREA_RACK;
                    $row->save();
                    $bar->advance();
                }
            });
            echo PHP_EOL;
        }
    }
}
