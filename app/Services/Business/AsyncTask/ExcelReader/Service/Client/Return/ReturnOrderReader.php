<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReturnOrderReader extends ExcelReader
{
    private $order = null;
    public array $map;

    public function __construct()
    {
        // 初始化映射关系
        $this->map = [
            (string)Helper::trans('outbound-orders.warehouse_id') => 'warehouse_id',//仓库代码
            (string)Helper::trans('outbound-orders.SKU') => 'SKU',//产品SKU
            (string)Helper::trans('outbound-orders.reference_id') => 'ref_no',//参考号
            (string)Helper::trans('outbound-orders.count') => 'count',//数量
            (string)Helper::trans('return-orders.street1') => 'street1',//发货地址1
            (string)Helper::trans('return-orders.street2') => 'street2',//发货地址2
            (string)Helper::trans('return-orders.street3') => 'street3',//发货地址3
            (string)Helper::trans('return-orders.postal_code') => 'postal_code',//发货邮编
            (string)Helper::trans('return-orders.contact_name') => 'contact_name',//发货人名称
            (string)Helper::trans('return-orders.country_t') => 'country',//发货国家代码
            (string)Helper::trans('return-orders.state_t') => 'state',//发货省州
            (string)Helper::trans('return-orders.city_t') => 'city',//发货城市
            (string)Helper::trans('return-orders.phone_t') => 'phone',//联系电话
            (string)Helper::trans('return-orders.shipping-method_t') => 'shippingChannelKey',//物流渠道
            (string)Helper::trans('outbound-orders.tracking') => 'tracking_no',//运单号
        ];
    }
    public function header(): array
    {
        return $this->map;
    }
    /**
     * 获取产品 SKU 校验集合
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

    public function newOrder()
    {
        return ReturnOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    /**
     * User: Yan
     * DateTime: 2024/8/23
     * @param array $data //回调insetRow的数据
     * @param int $userId //用户id
     * @param int $id //backendTask id
     * @return bool
     * @throws Exception
     * 异步导入插入数据库方法
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        try {
            DB::beginTransaction();
            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->user_id = $userId;
            $this->order->warehouse_id = $data['warehouse_id'];
            $this->order->shipping_channel_key = $data['shippingChannelKey'];
            $this->order->ref_no = $data['ref_no'] ?? null;
            $this->order->tracking_no = $data['tracking_no'] ??  null;
            $this->order->save();

            $this->order->shipFrom()->create([
                'street1'      => $data['street1'],
                'street2'      => $data['street2'] ?? null,
                'street3'      => $data['street3'] ?? null,
                'country'      => $data['country'],
                'postal_code'  => $data['postal_code'],
                'state'        => $data['state'],
                'city'         => $data['city'],
                'phone'        => $data['phone'] ?? null,
                'contact_name' => $data['contact_name'],
            ]);
            $itemCount = intval($data['count']);
            $this->order->items()->create([
                'commodity_id' => $data['commodity_id'],
                'count'        => $itemCount
            ]);
            if (isset($data['identifier'])) {
                $proJob = $service->processJob($data['identifier']);
                if ($proJob) {
                    DB::commit();
                    return true;
                }
            }
            DB::rollBack();
            return false;
        } catch (LogicException $e) {
            DB::rollBack();
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }

    protected function excelReaderClass(): string
    {
        return ReturnOrderExcelReader::class;# 返回异步服务类
    }
}
