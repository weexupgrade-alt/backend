<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OutboundOrderBillToThirdReader extends ExcelReader
{
    private $order = null;

    public array $map;

    public function __construct()
    {
        $this->map = [
            (string)Helper::trans('outbound-orders.reference_id_1')                    => 'reference_1',//参考号1
            (string)Helper::trans('outbound-orders.reference_id_2')                    => 'reference_2',//参考号2
            (string)Helper::trans('outbound-orders.warehouse_id')                      => 'warehouse_id',//仓库代码
            (string)Helper::trans('outbound-orders.recipient_name')                    => 'shipto|contact_man',//收件姓名
            (string)Helper::trans('outbound-orders.contact_phone')                     => 'shipto|phone',//收件电话
            (string)Helper::trans('outbound-orders.e-mail')                            => 'shipto|email',//收件邮箱
            (string)Helper::trans('outbound-orders.shiptostreet1_t')                   => 'shipto|street1',//收件地址1
            (string)Helper::trans('outbound-orders.shipto|street2_t')                  => 'shipto|street2',//收件地址2
            (string)Helper::trans('outbound-orders.shipto|city_t')                     => 'shipto|city',//收件城市
            (string)Helper::trans('outbound-orders.state_t')                           => 'shipto|state',//收件州
            (string)Helper::trans('outbound-orders.country_t')                         => 'shipto|country',//收件国家
            (string)Helper::trans('outbound-orders.postal_code_t')                     => 'shipto|postal_code',//收件邮编
            (string)Helper::trans('outbound-orders.package_type')                      => 'package_type',//是否添加包材
            (string)Helper::trans('outbound-orders.barCode_t')                         => 'barCode',//产品条码
            (string)Helper::trans('outbound-orders.count_t')                           => 'count',//数量
            (string)Helper::trans('outbound-orders.bill_channel_t')                    => 'shipping_channel_key',//渠道
            (string)Helper::trans('outbound-orders.third-party_account_t')             => 'bill_third_party_account',//三方账号
            (string)Helper::trans('outbound-orders.third-party_account_postal_code_t') => 'bill_third_party_postal_code',//三方账号邮编
            (string)Helper::trans('outbound-orders.shipper_name')                      => 'shipfrom|contact_man',//发件姓名
            (string)Helper::trans('outbound-orders.shipper_contact_phone_number')      => 'shipfrom|phone',//发件电话
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return OutboundOrderBillToThirdExcelReader::class;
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
     * 1. warehouse_id 存在
     * 2. barCode 有效
     * @param int $userId 当前用户ID（用于数据隔离）
     * @param array $data 包含 SKUs 和 barCodes 的数据
     * @return array
     */
    public function checkData(int $userId, array $data): array
    {
        $barCodes = [];
        $warehouseList = [];
        if (!empty($data['warehouses'])) {
            $warehouseList = Warehouse::query()
                ->whereIn('code', $data['warehouses'])
                ->select(['id', 'code'])
                ->get();
            $warehouseList = collect($warehouseList)->pluck('id', 'code')->toArray();
        }
        if (!empty($data['barCodes'])) {
            $barCodes = Commodity::query()
                ->withoutDisabled()
                ->whereIn('barCode', $data['barCodes'])
                ->where('user_id', $userId)
                ->select(['id', 'barCode'])
                ->get();
            $barCodes = collect($barCodes)->pluck('id', 'barCode')->toArray();
        }
        $result = [
            'barCodes' => $barCodes,
            'warehouseList' => $warehouseList,
        ];
        $hashInput = array_merge($barCodes, $warehouseList);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }
    /**
     * @throws Exception
     * @throws LogicException
     * @throws Throwable
     * 异步回调插入数据
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound-bill-to-third:{$id}:" . $data['identifier'];
        $orderId = Redis::get($redisKey);
        if (isset($data['delete']) && $data['delete'] === true) {
            $this->errorDelOrder($orderId, $redisKey);
            return true;
        }
        try {
            DB::beginTransaction();
            if (!empty($data['identifier']) && !$orderId) {
                $modelName = $this->newOrder();
                $data['user_id'] = $userId;
                $data['order_type'] = OutboundOrder::TYPE_BILL_TO_THIRD;
                $this->order = new $modelName($data);

                $this->order->setBillThirdPartyInOrder([
                    'bill_third_party_account'     => $data['bill_third_party_account'],
                    'bill_third_party_postal_code' => $data['bill_third_party_postal_code'],
                ]);

                $shipFrom = [];
                if (isset($data['shipfrom|contact_man']) || isset($data['shipfrom|phone'])) {
                    $shipFrom = [
                        'contact_name' => $data['shipfrom|contact_man'] ?? null,
                        'phone'        => $data['shipfrom|phone'] ?? null,
                    ];
                }
                $this->order->ship_from = $shipFrom;
                $this->order->save();
                $this->createAddress($data);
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
            // 每次创建新订单， 清空订单商品数据
            foreach ($data['commodities'] as $commodity) {
                $orderItem = new OrderItem([
                    'commodity_id' => $commodity['commodity_id'],
                    'count' => $commodity['count']
                ]);
                $this->order->items()->save($orderItem);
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
            $service->dealFailedJobs($data['identifier'], $e);
            $this->errorDelOrder($orderId, $redisKey);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (\Throwable $e) {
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

    private function createAddress($row)
    {
        $addressData = [
            'street1' => $row['shipto|street1'],
            'street2' => $row['shipto|street2'] ?: null,
            'country' => $row['shipto|country'],
            'postal_code' => $row['shipto|postal_code'],
            'state' => $row['shipto|state'],
            'city' => $row['shipto|city'],
            'phone' => $row['shipto|phone'] ?: null,
            'contact_name' => $row['shipto|contact_man'],
        ];
        $address = new OrderAddress($addressData);
        $this->order->shipTo()->save($address);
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
                'msg' => '出库单-三方面单-三方直连回滚失败：Redis 无记录 ' . $redisKey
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
