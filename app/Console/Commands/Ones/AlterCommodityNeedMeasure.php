<?php

namespace App\Console\Commands\Ones;

use App\Commodity;
use App\Helper;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AlterCommodityNeedMeasure extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:alter-commodity-need-measure {--confirm=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '批量修改商品need_measure字段';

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
        $confirm = $this->option('confirm') == 1;
        $count = 0;
        DB::transaction(function () use ($confirm, &$count) {
            Commodity::query()->where('need_measure', false)
                ->chunkById(1000, function ($commodities) use ($confirm, &$count) {
                    foreach ($commodities as $commodity) {
                        $stockTakeCount = WarehouseEntriesStocktakeItem::query()->where([
                            'commodity_id' => $commodity->id
                        ])->count();
                        if ($stockTakeCount > 0) {
                            continue; // 有清点数据，有表示已有上架
                        }
                        $itemTableName = (new WarehouseEntryBoxItem())->getTable();
                        $boxTableName = (new WarehouseEntryBox())->getTable();
                        $entryTableName = (new WarehouseEntry())->getTable();
                        $entryBoxItemCount = DB::table($itemTableName)
                            ->join($boxTableName, $itemTableName . '.box_id', '=', $boxTableName . '.id')
                            ->join($entryTableName, $boxTableName . '.entry_id', '=', $entryTableName . '.id')
                            ->where($itemTableName . '.commodity_id', $commodity->id)
                            ->where($entryTableName . '.state', WarehouseEntry::STATE_ON_SHELVES)
                            ->where($entryTableName . '.is_transport', false)
                            ->where(function ($query) use ($itemTableName) {
                                // 头程箱子清点数量是否等于上架数量
                                $query->orWhereRaw("{$itemTableName}.count = {$itemTableName}.mounted_count")
                                    ->orWhereRaw("{$itemTableName}.count = {$itemTableName}.real_count");
                            })
                            ->count();
                        if ($entryBoxItemCount > 0) {
                            continue; // 有历史上架数据
                        }
                        $count++;
                        $commodity->need_measure = true;
                        $this->line('修改商品' . $commodity->barCode);
                        if ($confirm) {
                            Helper::writeLog('alter-commodity-need-measure', '修改商品:' . $commodity->id);
                            $commodity->save();
                        }
                    }
                });
            ;
        });
        $this->line('修改need_measure完成，共修改' . $count . '个商品');
        return 0;
    }
}
