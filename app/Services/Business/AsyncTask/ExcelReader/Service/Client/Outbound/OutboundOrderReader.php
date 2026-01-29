<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\ShippingChannel;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OutboundOrderReader extends ExcelReader
{
    private $order = null;

    public array $map;

    public function __construct()
    {
        $this->map = [
            (string)__('outbound-orders.ref_no') => 'ref_no',
            (string)__('outbound-orders.warehouse_id') => 'warehouse_id',
            (string)__('outbound-orders.SKU') => 'SKU',
            (string)__('outbound-orders.count') => 'count',
            (string)__('outbound-orders.shop_name') => 'shop_name',
            (string)__('outbound-orders.postal_code') => 'postal_code',
            (string)__('outbound-orders.street1') => 'street1',
            (string)__('outbound-orders.street2') => 'street2',
            (string)__('outbound-orders.street3') => 'street3',
            (string)__('outbound-orders.contact_name') => 'contact_name',
            (string)__('outbound-orders.country-im') => 'country',
            (string)__('outbound-orders.state-im') => 'state',
            (string)__('outbound-orders.city-im') => 'city',
            (string)__('outbound-orders.phone') => 'phone',
            (string)__('outbound-orders.package_type') => 'package_type',
            (string)__('outbound-orders.shipping_channel_key') => 'shipping_channel_key',
            (string)__('outbound-orders.is_sigcon') => 'is_sigcon',
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return OutboundOrdersExcelReader::class;
    }

    public function newOrder()
    {
        return OutboundOrder::class;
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
        $shippingChannelList = [];
        if (!empty($data['shippingChannelKeys'])) {
            // 获取物流渠道
            foreach ($data['shippingChannelKeys'] as $shippingChannelValue) {
                $shippingChannelKey = Warehouse::byCode($shippingChannelValue['warehouse_id']);
                if (!$shippingChannelKey) {
                    $shippingChannelList[$shippingChannelValue['warehouse_id'] . $shippingChannelValue['shipping_channel_key']] = [];
                    continue;
                }
                $shippingChannelKey = $shippingChannelKey->id;
                $shippingChannel = ShippingChannel::get(
                    $shippingChannelValue['shipping_channel_key'],
                    $userId,
                    $shippingChannelKey,
                    true
                );
                if (!$shippingChannel) {
                    $shippingChannelList[$shippingChannelValue['warehouse_id'] . $shippingChannelValue['shipping_channel_key']] = [];
                    continue;
                }
                $warehouseShippingChannel = WarehouseShippingChannel::checkWarehouseBindChannelValid(
                    $shippingChannelKey,
                    $shippingChannel->getAttribute('key'),
                    true
                );
                $getSigconPrice = $shippingChannel->getSigconPrice();

                $shippingChannelList[$shippingChannelKey . $shippingChannelValue['shipping_channel_key']] = [
                    'sigconPrice' => $getSigconPrice,
                    'warehouseShippingChannel' => $warehouseShippingChannel,
                    'shippingChannel' => $shippingChannel->toArray(),
                ];
            }
        }
        $result = [
            'skus' => $skus,
            'warehouseList' => $warehouseList,
            'shippingChannelList' => $shippingChannelList,
        ];
        $hashInput = array_merge($skus, $warehouseList);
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
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound:{$id}:" . $data['identifier'];
        $orderId = Redis::get($redisKey);
        if (isset($data['delete']) && $data['delete'] === true) {
            $this->errorDelOrder($orderId, $redisKey);
            return true;
        }
        try {
            DB::beginTransaction();
            // 1. 创建主订单
            if (!empty($data['identifier']) && !$orderId) {
                $modelName = $this->newOrder();
                $data['user_id'] = $userId;
                $data['order_type'] = OutboundOrder::TYPE_OUTBOUND_ORDER;
                $this->order = new $modelName($data);
                $this->order->save();
                $res = $this->order->shipTo()->create([
                    'street1'      => $data['street1'],
                    'street2'      => $data['street2'] ?: null,
                    'street3'      => $data['street3'] ?: null,
                    'country'      => $data['country'],
                    'postal_code'  => $data['postal_code'],
                    'state'        => $data['state'],
                    'city'         => $data['city'],
                    'phone'        => $data['phone'] ?: null,
                    'contact_name' => $data['contact_name'],
                ]);
                if (!$res) {
                    DB::rollBack();
                    throw new LogicException(__('outbound-orders.order-save-failed'));
                }
                // 把该订单改为导入中状态（列表查询不可看） - 订单导入成功之后导入中状态修正为导入完成
                $this->order->import_status = self::$importStatusIng;
                $this->order->import_start_time = now();
                $this->order->save();
                Redis::set($redisKey, $this->order->id);
                // 新增在导入中状态的 Key list
                Redis::lpush($this->order::IMPORT_ING_ID_LIST_REDIS_KEY, $this->order->id);
            } else {
                $this->order = OutboundOrder::query()
                    ->withTrashed()
                    ->where('id', $orderId)
                    ->first();
                if (!$this->order) {
                    DB::rollBack();
                    throw new LogicException(__('outbound-orders.order-save-failed'));
                }
            }
            foreach ($data['commodities'] as $row) {
                $this->order->items()->create([
                    'commodity_id' => $row['commodity_id'],
                    'count'        => $row['count']
                ]);
            }
            $shippingChannel = ShippingChannel::get(
                $data['shipping_channel_key'],
                $userId,
                $data['warehouse_id'],
                true
            );
            if (isset($shippingChannel)) {
                $shippingChannel->verifyOrderShippingLimits($this->order);
            } else {
                throw new LogicException(
                    Helper::trans(
                        "exceptions.invalid-shipping-channel",
                        ['key' => $data['shipping_channel_key']]
                    )
                );
            }
            // 如果end为true，则表示这一个单结束
            if (isset($data['end']) && $data['end'] === true) {
                $proJob = $service->processJob($data['identifier']);
                if (!$proJob) {
                    DB::rollBack();
                    return false;
                }
                // 订单导出成功 修正状态为导入完成
                $this->order->import_status = self::$importStatusEd;
                $this->order->import_end_time = now();
                $this->order->save();
                Redis::del($redisKey);
                // 从正在进行导入的订单ID列表中移除当前订单ID
                Redis::lrem(
                    $this->order::IMPORT_ING_ID_LIST_REDIS_KEY,
                    0,
                    $this->order->id
                );
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $this->errorDelOrder($orderId, $redisKey);
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            $this->errorDelOrder($orderId, $redisKey);
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    /**
     * @param array $row
     * @param int $rowIndex
     * @return array
     * @throws LogicException
     * 校验和设置包材
     */
    public function setPackageType(array $row, int $rowIndex): array
    {
        if (!isset($row['package_type'])) {
            throw new LogicException(__('outbound-orders.package_type-string', ['rowIndex' => $rowIndex]));
        }

        if (
            !in_array($row['package_type'], [
            __('outbound-orders.warehouse-self-selected-packaging-material'),
            __('outbound-orders.add-plastic-bag'),
            __('outbound-orders.add-bubble-bag'),
            __('outbound-orders.add-carton'),
            __('outbound-orders.not-add-packaging-material'),
            ])
        ) {
            //'package_type-in' => 'Line: :rowIndex The packaging material is filled in incorrectly',
            throw new LogicException(__('outbound-orders.package_type-in', ['rowIndex' => $rowIndex]));
        }

        if ($row['package_type'] == __('outbound-orders.warehouse-self-selected-packaging-material')) {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_CUSTOM;
        } elseif ($row['package_type'] == __('outbound-orders.add-plastic-bag')) {//添加塑料袋
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_PLASTIC;
        } elseif ($row['package_type'] == __('outbound-orders.add-bubble-bag')) {//添加气泡袋
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        } elseif ($row['package_type'] == __('outbound-orders.add-carton')) {//添加纸箱
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BOX;
        } elseif ($row['package_type'] == __('outbound-orders.not-add-packaging-material')) {//不添加包材
            $row['package_type'] = null;
        }
        return $row;
    }

    /**
     * @param $orderId
     * @param $redisKey
     * @return bool
     * 正常异常情况，清理脏数据方法
     */
    public function errorDelOrder($orderId, $redisKey): bool
    {
        if (!$orderId) {
            Helper::writeLog('async_excel_writer_log', [
                // @codingStandardsIgnoreLine
                'msg' => '出库单-一件代发回滚失败：Redis 无记录 ' . $redisKey
            ]);
            return false;
        }
        $order = OutboundOrder::query()
            ->withTrashed()
            ->where('id', $orderId)
            ->first();
        DB::transaction(function () use ($order) {
            if ($order) {
                try {
                    $order->shipTo()->delete();
                } catch (Throwable $e) {
                    Helper::writeLog('async_excel_writer_log', [
                        // @codingStandardsIgnoreLine
                        'msg' => "删除 shipTo 失败: {$order->id}",
                        'error' => $e->getMessage(),
                    ]);
                }
                $order->items()->each(function ($item) use ($order) {
                    try {
                        $item->delete();
                    } catch (Throwable $e) {
                        Helper::writeLog('async_excel_writer_log', [
                            // @codingStandardsIgnoreLine
                            'msg' => "删除 OrderItem 失败: {$order->id}-{$item->id}",
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
                $order->delete();
            }
        });
        Redis::del($redisKey);
        // 从正在进行导入的订单ID列表中移除当前订单ID
        Redis::lrem(
            OutboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY,
            0,
            $orderId
        );
        return true;
    }
}
