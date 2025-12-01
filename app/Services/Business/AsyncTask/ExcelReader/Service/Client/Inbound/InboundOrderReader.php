<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class InboundOrderReader extends ExcelReader
{
    private $warehouseEntry = null;
    public array $map;

    public function __construct()
    {
        $this->map = [
            (string)__('warehouse-commodities.tracking-number') => 'trackingNumber',
            (string)__('warehouse-commodities.warehouse-code') => 'warehouse_id',
            (string)__('warehouse-commodities.is-official-shipper') => 'is_official_shipper',
            (string)__('warehouse-commodities.shipping-type') => 'entry_type',
            (string)__('warehouse-commodities.container-loading-type') => 'load_type',
            (string)__('warehouse-commodities.remark') => 'remark',
            (string)__('warehouse-commodities.box-identifier') => 'box_identifier',
            (string)__('warehouse-commodities.box-count') => 'box_count',
            'SKU' => 'SKU',
            (string)__('warehouse-commodities.quantity') => 'count',
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return InboundOrderExcelReader::class;
    }

    public function newEntry()
    {
        return InboundOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    /**
     * 获取产品 SKU / barCode 校验集合
     *
     * @param int $userId 当前用户ID（用于数据隔离）
     * @param array $data 包含 SKUs 和 barCodes 的数据
     * @return array ['warehouseList' => [], 'skus' => [], 'hash' => '']
     */
    public function checkData(int $userId, array $data): array
    {
        $skus = [];
        $warehouseList = [];
        if (!empty($data['warehouses'])) {
            $warehouseList = Warehouse::query()
                ->whereIn('code', $data['warehouses'])
                ->select(['id', 'code'])
                ->get();
            $warehouseList = collect($warehouseList)->pluck('id', 'code')->toArray();
        }
        if (!empty($data['skus'])) {
            $skus = Commodity::query()
                ->withoutDisabled()
                ->whereIn('SKU', $data['skus'])
                ->where('user_id', $userId)
                ->select(['id', 'SKU'])
                ->get();
            $skus = collect($skus)->pluck('id', 'SKU')->toArray();
        }
        $result = [
            'skus' => $skus,
            'warehouseList' => $warehouseList,
        ];
        $hashInput = array_merge($skus, $warehouseList);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }

    /**
     * User: Yan
     * @param array $data // 异步回调excel数据
     * @param int $userId // 用户id
     * @param int $id // 异步任务id
     * @return bool
     * @throws Exception|Throwable
     * 异步导入插入数据库方法
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$id}:" . $data['trackingNumber'];
        $entry = Redis::get($redisKey);
        if (isset($data['delete']) && $data['delete'] === true) {
            $this->errorDelOrder($entry, $redisKey);
            return true;
        }
        try {
            DB::beginTransaction();
            // 创建入库单主表成功时，写入 Redis 状态记录，如果 Redis 中有 entry，则表示该主单已存在
            if (!empty($data['trackingNumber']) && !$entry) {
                $data['user_id'] = $userId;
                $modelName = $this->newEntry();
                $this->warehouseEntry = new $modelName($data);
                $isTransport = $data['is_transport'] ?? false;
                $this->warehouseEntry->is_transport = $isTransport;
                // 把该订单改为导入中状态（列表查询不可看） - 订单导入成功之后导入中状态修正为导入完成
                $this->warehouseEntry->import_status = self::$importStatusIng;
                $this->warehouseEntry->import_start_time = now();
                $this->warehouseEntry->save();
                // 仅在新建主单时记录 Redis 状态
                Redis::set($redisKey, $this->warehouseEntry->id);
                // 新增在导入中状态的 Key list
                Redis::lpush($this->warehouseEntry::IMPORT_ING_ID_LIST_REDIS_KEY, $this->warehouseEntry->id);
            } else {
                $this->warehouseEntry = InboundOrder::query()
                    // 查询包括软删的记录
                    ->withTrashed()
                    ->where('id', $entry)
                    ->first();
                if (!$this->warehouseEntry) {
                    DB::rollBack();
                    throw new LogicException(__('outbound-orders.order-save-failed'));
                }
            }

            $item_count = 0;

            $this->warehouseEntry->boxes()->each(function ($box) {
                $box->delete();
            });

            $boxId = 0;

            // 提交过来的 boxes 会是这样：
            // 'boxes'  => [
            //     [
            //         'box_count'     => 2,
            //         'items' => [
            //             [
            //                 'SKU'         => $commodity->SKU,
            //                 'count'       => 50,
            //                 'commodity_id' => $commodity->id,
            //             ],
            //         ],
            //     ],
            //     [
            //         'box_count'     => 2,
            //         'items' => [
            //             [
            //                 'SKU'         => $commodity2->SKU,
            //                 'count'       => 60,
            //                 'commodity_id' => $commodity2->id,
            //             ],
            //         ],
            //     ]
            // ],

            foreach ($data['boxes'] as $boxData) {
                $boxCount = $boxData['box_count'] ?? 0;
                for ($index = 0; $index < $boxCount; $index++) {
                    $boxId += 1;
                    $box = $this->warehouseEntry->boxes()->create(['boxId' => $boxId]);
                    foreach ($boxData['items'] as $item) {
                        $box->items()->create([
                            'commodity_id' => $item['commodity_id'],
                            'count'        => $item['count'],
                        ]);
                        //更新入库单商品的总数量
                        $item_count += $item['count'];
                    }
                }
            }
            // 更新入库单商品的总数量
            $this->warehouseEntry->item_count += $item_count;
            $this->warehouseEntry->save();
            // 如果end为true，则表示这一个入库单结束
            if (isset($data['end']) && $data['end'] === true) {
                $proJob = $service->processJob($data['identifier']);
                if (!$proJob) {
                    DB::rollBack();
                    return false;
                }
                // 订单导出成功 解除软删状态
                $this->warehouseEntry->import_status = self::$importStatusEd;
                $this->warehouseEntry->import_end_time = now();
                $this->warehouseEntry->save();
                Redis::del($redisKey);
                // 从正在进行导入的订单ID列表中移除当前订单ID
                Redis::lrem(
                    $this->warehouseEntry::IMPORT_ING_ID_LIST_REDIS_KEY,
                    0,
                    $this->warehouseEntry->id
                );
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $this->errorDelOrder($entry, $redisKey);
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    /**
     * @param $entry
     * @param $redisKey
     * @return bool
     * 正常异常情况，清理脏数据方法
     */
    public function errorDelOrder($entry, $redisKey): bool
    {
        if (!$entry) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('async_excel_writer_log', ['msg' => '回滚失败：Redis 无记录' . $redisKey]);
            return false;
        }
        // 回滚数据
        $inboundOrder = InboundOrder::query()
            ->withTrashed()
            ->where('id', $entry)
            ->first();
        if ($inboundOrder) {
            DB::transaction(function () use ($inboundOrder) {
                $inboundOrder->boxes()->each(function ($box) {
                    $box->items()->delete();
                    $box->delete();
                });
                $inboundOrder->delete();
            });
        }
        Redis::del($redisKey);
        // 从正在进行导入的订单ID列表中移除当前订单ID
        Redis::lrem(
            InboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY,
            0,
            $entry
        );
        return true;
    }
}
