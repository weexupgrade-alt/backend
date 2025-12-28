<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction;

use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Support\Arr;
use App\Models\FinancialTransaction;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SurchargeExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SurchargeReader extends ExcelReader
{
    private $order = null;

    public array $map;

    public function __construct()
    {
        $this->map = [
            (string)__('financial-transactions.excel-header.user-id') => 'user_id',
            (string)__('financial-transactions.excel-header.currency') => 'currency',
            (string)__('financial-transactions.excel-header.surcharge-amount') => 'amount',
            (string)__('financial-transactions.excel-header.surcharge-package') => 'package',
            (string)__('financial-transactions.excel-header.surcharge-charge-item') => 'charge_item',
            (string)__('financial-transactions.excel-header.surcharge-remark') => 'remark',
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return SurchargeExcelReader::class;
    }

    public function newOrder()
    {
        return FinancialTransaction::class;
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
        $charge_items = [];
        $users = [];
        if (!empty($data['users'])) {
            foreach ($data['users'] as $user_id) {
                $userData = app('user_panel')->getUser($user_id);
                $users[$user_id]  = $userData;
            }
        }

        if (!empty($data['charge_items'])) {
            $chargeNames = app('user_panel')->getSurchargeNames();
            $chargePackagesMap = config('financial')['charge_packages_map'] ?? [];
            foreach ($data['charge_items'] as $charge_name) {
                list($package, $itemName) = explode("-", $charge_name);
                $packageKey = $chargePackagesMap[$package] ?? null;
                if (!$packageKey) {
                    continue;
                }
                if (isset($chargeNames[$packageKey])) {
                    if ($packageKey == 'custom') {
                        $charge_items[$charge_name] = Arr::first($chargeNames[$packageKey]);
                    } else {
                        foreach ($chargeNames[$packageKey] as $chargeItem) {
                            if ($itemName == $chargeItem['name']) {
                                $charge_items[$charge_name] = $chargeItem;
                            }
                        }
                    }
                }
            }
        }

        $result = [
            'users' => $users,
            'charge_items' => $charge_items,
        ];
        $hashInput = array_merge($users, $charge_items);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }

    /**
     * User: Yan
     * DateTime: 2024/9/29
     * @param array $data
     * @param int $userId
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:{$id}:" . $data['identifier'];
        $orderInfo = Redis::get($redisKey);
        if (isset($data['delete']) && $data['delete'] === true) {
            $this->errorDelOrder($orderInfo, $redisKey);
            return true;
        }
        try {
            DB::beginTransaction();
            // 1. 创建主订单
            if (!empty($data['identifier']) && !$orderInfo) {
                $modelName = $this->newOrder();
                $data['admin_id'] = $userId;
                $data['type'] = FinancialTransaction::TYPE_SURCHARGE;
                $data['amount'] = round($data['total_amount'], 2);
                $this->order = new $modelName($data);
                $this->order->deleted_at = now(); // 软删除状态，表示未完成导入
                $this->order->save();
                // 仅在新建主单时记录 Redis 状态
                Redis::set($redisKey, $this->order->id);
            } else {
                $this->order = FinancialTransaction::query()
                    ->withTrashed()
                    ->where('id', $orderInfo)
                    ->first();
                if (!$this->order) {
                    DB::rollBack();
                    throw new LogicException(__('outbound-orders.order-save-failed'));
                }
            }
            if (isset($data['charge_items'])) {
                $this->order->charge_items = $data['charge_items'];
                $this->order->save();
            }
            // 如果end为true，则表示这一个单结束
            if (isset($data['end']) && $data['end'] === true) {
                $proJob = $service->processJob($data['identifier']);
                if (!$proJob) {
                    DB::rollBack();
                    return false;
                }
                // 订单导出成功 解除软删状态
                $this->order->deleted_at = null;
                $this->order->save();
                $this->order->runEvent('submit');
                Redis::del($redisKey);
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $this->errorDelOrder($orderInfo, $redisKey);
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            $this->errorDelOrder($orderInfo, $redisKey);
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }


    /**
     * @param $orderInfo
     * @param $redisKey
     * @return bool
     * 正常异常情况，清理脏数据方法
     */
    public function errorDelOrder($orderInfo, $redisKey): bool
    {
        if (!$orderInfo) {
            Helper::writeLog('async_excel_writer_log', [
                // @codingStandardsIgnoreLine
                'msg' => '导入-批量扣费回滚失败：Redis 无记录 ' . $redisKey
            ]);
            return false;
        }
        DB::transaction(function () use ($orderInfo) {
            $order = FinancialTransaction::query()
                ->withTrashed()
                ->where('id', $orderInfo)
                ->first();
            if ($order) {
                $order->delete();
            }
        });
        Redis::del($redisKey);
        return true;
    }
}
