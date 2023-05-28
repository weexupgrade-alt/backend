<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\Commodity;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class UpdateCategoryCommand extends Command
{
    protected $signature = 'update:category {--save=0}';

    protected $description = '根据业务方给定的数据，更新已有产品的分类表';

    private function csvToArr($filename)
    {
        $content = \Storage::disk('temp')->get($filename);
        $lines = explode("\n", $content);
        $result = [];
        foreach ($lines as $line) {
            if (empty($line)) {
                continue;
            }
            $item = explode(',', $line);
            $key = "{$item[0]}_{$item[1]}_{$item[2]}";
            $result[$key] = $item[3];
        }
        return $result;
    }

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('update_category', $message);
    }

    private function deal(Collection $commodities, $save, $correct_data)
    {
        $commodities->each(function ($item) use ($save, $correct_data) {
            $key = "{$item->user_id}_{$item->barCode}_{$item->SKU}";
            if (isset($correct_data[$key])) {
                $this->infoAndLog("准备把商品：{$item['id']} , {$key} 的分类更新为：{$correct_data[$key]}");
                if ($save == 1) {
                    $item->update(['category' => $correct_data[$key]]);
                }
            } else {
                $this->infoAndLog("找不到商品：{$item['id']} {$key} 的分类，将其禁用");
                if ($save == 1) {
                    $item->update([
                        'category' => null, // 如果其有分类，那么肯定和新分类对不上，置为空
                        'state' => 'disabled'
                    ]);
                }
            }
        });
    }

    public function handle(): void
    {
        $save = $this->option('save');

        $bulk_data = $this->csvToArr('bulk_production.csv');
        $commodity_data = $this->csvToArr('commodity_production.csv');

        // 修正大宗
        $bulkCommodities = BulkCommodity::all();
        $commodityies = Commodity::all();

        $this->infoAndLog("准备更新大宗商品的分类");
        $this->deal($bulkCommodities, $save, $bulk_data);

        sleep(20);
        $this->infoAndLog("准备更新小包商品的分类");
        $this->deal($commodityies, $save, $commodity_data);
    }
}
