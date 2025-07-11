<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\ShippingChannel;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;

class OutboundOrderCustomerLabelReader extends ExcelReader
{
    private $order;

    public array $map;

    /**
     * 包材类型
     */
    public array $inPackageType;

    public function __construct()
    {
        $this->map = [
            (string)Helper::trans('outbound-orders.tracking') => 'tracking_no',//运单号
            (string)Helper::trans('outbound-orders.warehouse_id') => 'warehouse_id',//仓库代码
            (string)Helper::trans('outbound-orders.package_type') => 'package_type',//是否添加包材
            (string)Helper::trans('outbound-orders.barCode_t') => 'barCode',//产品条码
            (string)Helper::trans('outbound-orders.count_t') => 'count',//数量
            (string)Helper::trans('outbound-orders.reference_id') => 'reference_1',//参考号
        ];

        $this->inPackageType = [
            (string)Helper::trans('outbound-orders.warehouse-self-selected-packaging-material'), // 仓库自选包材
            (string)Helper::trans('outbound-orders.add-plastic-bag'), // 添加塑料袋
            (string)Helper::trans('outbound-orders.add-bubble-bag'), // 添加气泡袋
            (string)Helper::trans('outbound-orders.add-carton'), // 添加纸箱
            (string)Helper::trans('outbound-orders.not-add-packaging-material'), // 不添加包材
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return OutboundOrderCustomerLabelExcelReader::class;
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }
    /**
     *  1. warehouse_id 存在
     *  2. 设定 order_type
     *  3. tracking 重复校验，tracking_no格式化
     *  4. 处理 package_type
     *  5. barCode 有效
     *
     * @param int $userId 当前用户ID（用于数据隔离）
     * @param array $data 包含 SKUs 和 barCodes 的数据
     * @return array ['warehouseList' => [], 'skus' => [], 'hash' => '']
     */
    public function checkData(int $userId, array $data): array
    {
        $barCodes = [];
        $warehouseList = [];
        $trackingList = [];
        if (!empty($data['warehouses'])) {
            $warehouseList = Warehouse::query()
                ->whereIn('code', $data['warehouses'])
                ->select(['id', 'code'])
                ->get();
            $warehouseList = collect($warehouseList)->pluck('id', 'code')->toArray();
        }
        if (!empty($data['barCodes'])) {
            $barCodes = Commodity::query()
                ->where('state', 'enabled')
                ->whereIn('barCode', $data['barCodes'])
                ->where('user_id', $userId)
                ->select(['id', 'barCode'])
                ->get();
            $barCodes = collect($barCodes)->pluck('id', 'barCode')->toArray();
        }
        if (!empty($data['trackingNos'])) {
            $trackingList = OutboundOrder::query()
                ->whereIn('tracking_no', $data['trackingNos'])
                ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                ->pluck('tracking_no')->toArray();
        }
        $result = [
            'barCodes' => $barCodes,
            'warehouseList' => $warehouseList,
            'trackingList' => $trackingList,
        ];
        $hashInput = array_merge($barCodes, $warehouseList);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }

    /**
     * User: Yan
     * @param array $data // 异步回调excel数据
     * @param int $userId
     * @param int $id // 异步任务id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        try {
            DB::beginTransaction();
            $data['user_id'] = $userId;
            $data['order_type'] = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
            // 如果运单号存在，则新创建订单
            if (!empty($data['tracking_no'])) {
                $modelName = $this->newOrder();
                $this->order = new $modelName($data);
                $this->order->save();
            }

            foreach ($data['commodities'] as $subordinate) {
                $orderItem = new OrderItem([
                    'commodity_id' => $subordinate['commodity_id'],
                    'count'        => $subordinate['count']
                ]);
                /** @psalm-suppress InvalidArgument */
                $this->order->items()->save($orderItem);
            }
            $proJob = $service->processJob($data['identifier']);
            if (!$proJob) {
                DB::rollBack();
                return false;
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }
}
