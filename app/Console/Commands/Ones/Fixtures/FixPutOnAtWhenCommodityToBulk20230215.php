<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Helper;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FixPutOnAtWhenCommodityToBulk20230215 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:fix-put-on-at-when-commodity-to-bulk {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复小转大时原小包最早上架时间查询不正确的数据';

    /**
     * 查询总数
     * @var int
     */
    private $total = 0;

    /**
     * 修复总数
     * @var int
     */
    private $fixed = 0;

    /**
     * 找不到对应小包商品的数量
     * @var int
     */
    private $cantFindCommodity = 0;

    /**
     * 前后时间一样，无需修复的数量
     * @var int
     */
    private $notNeed = 0;

    /**
     * 未释放批次数量
     * @var int
     */
    private $unRelease = 0;

    /**
     * 已释放批次数量
     * @var int
     */
    private $released = 0;

    /**
     * 大宗批次创建时间数量
     * @var int
     */
    private $bulkCreated = 0;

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
        if (!$this->confirmToProceed()) {
            return;
        }

        self::handelMsg('开始修复');
        if ($this->option('save')) {
           self::handelMsg('保存数据');
        } else {
           self::handelMsg('不保存数据');
        }

        try {
            // 查询「大宗上架批次商品」
            BulkStorageBoxItem::query()
                ->dontCache()
                ->with('batch')
                ->whereHas('batch', function (Builder $query)
                {
                    $query->where('source', BulkWarehouseStorage::SOURCE_FROM_COMMODITY);
                })
                ->where('created_at', '>', '2022-04-19')
                ->where('mounted_count', '>', 0)
                ->chunkById(100, function ($items)
                {
                    foreach ($items as $item) {
                        $this->total++;
                        self::handelMsg($item->id.'-'.$item->commodity->barCode.'-开始修复');
                        self::handelMsg($item->id.'-修复前上架时间：'.$item->put_on_at);

                        // 查询大宗商品对应的小包商品
                        $commodity = Commodity::query()
                            ->dontCache()
                            ->where('SKU', $item->commodity->SKU)
                            ->orWhere('barCode', $item->commodity->barCode)
                            ->first();

                        if (!$commodity) {
                            $this->cantFindCommodity++;
                            self::handelMsg($item->id.'-未找到 SKU 为：'.$item->commodity->SKU.'或者 barCode 为：'.$item->commodity->barCode.'的小包商品');
                            continue;
                        }

                        // 先查未释放的，在大宗批次创建之前的小包批次
                        $storageCommodity = WarehousesStorageCommodity::query()
                            ->whereNull('released_at')
                            ->where('mounted_count', '>', 0)
                            ->where('created_at', '<', $item->created_at)
                            ->where('commodity_id', $commodity->id)
                            ->where('warehouse_id', $item->batch->warehouse_id)
                            ->orderBy('put_on_at')
                            ->first();

                        if (!$storageCommodity) {

                            // 不存在未释放的，则查询在大宗批次创建之前的，在大宗批次创建之后释放的小包批次
                            $storageCommodity = WarehousesStorageCommodity::query()
                                ->whereNotNull('released_at')
                                ->where('created_at', '<', $item->created_at)
                                ->where('released_at', '>=', $item->created_at->addSeconds(-1))
                                ->where('commodity_id', $commodity->id)
                                ->where('warehouse_id', $item->batch->warehouse_id)
                                ->orderBy('put_on_at')
                                ->first();

                            if (!$storageCommodity) {
                                $this->bulkCreated++;

                                // 不存在已释放批次，则使用大宗批次创建时间
                                self::handelMsg($item->id.'-修复后上架时间为大宗批次创建时间');
                                $put_on_at = $item->batch->created_at;
                            } else {
                                $this->released++;

                                self::handelMsg($item->id.'-修复后上架时间为已释放的批次：'.$storageCommodity->id);
                                $put_on_at = $storageCommodity->put_on_at;
                            }

                        } else {
                            $this->unRelease++;

                            self::handelMsg($item->id.'-修复后上架时间为未释放的批次：'.$storageCommodity->id);
                            $put_on_at = $storageCommodity->put_on_at;
                        }

                        self::handelMsg($item->id.'-修复后上架时间：'.$put_on_at);

                        // 时间一样无需修复
                        if ($item->put_on_at == $put_on_at) {
                            $this->notNeed++;
                            self::handelMsg($item->id.'-前后时间一样无需修复');
                            continue;
                        }

                        if ($this->option('save')) {
                            DB::transaction(function () use($item, $put_on_at)
                            {
                                // 更新「大宗上架批次商品」上架时间
                                $item->put_on_at =  $put_on_at;
                                $item->save();

                                // 更新「大宗上架批次」上架时间
                                $item->batch->put_at = $put_on_at;
                                $item->batch->save();
                            });

                            self::handelMsg($item->id.'-修复完成');
                        }
                        $this->fixed++;
                    }
                });

            $isMatch = $this->total == $this->fixed + $this->cantFindCommodity + $this->notNeed ? '匹配' : '不匹配';

            self::handelMsg('修复完成');
            self::handelMsg('总数：'.$this->total);
            self::handelMsg('找不到对应的小包商品：'.$this->cantFindCommodity);
            self::handelMsg('未释放批次数量：'.$this->unRelease);
            self::handelMsg('已释放批次数量：'.$this->released);
            self::handelMsg('大宗批次创建时间数量：'.$this->bulkCreated);
            self::handelMsg('前后时间相等无需修复：'.$this->notNeed);
            self::handelMsg('已修复：'.$this->fixed);
            self::handelMsg('校验数量是否匹配：'.$isMatch);
            return;

        } catch (\Throwable $th) {
            self::handelMsg($th->getMessage());
            throw $th;
        }
    }

    private function handelMsg(string $msg)
    {
        $this->info($msg);
        Helper::WriteLog('fix-put-on-at-when-commodity-to-bulk', $msg);
    }
}
