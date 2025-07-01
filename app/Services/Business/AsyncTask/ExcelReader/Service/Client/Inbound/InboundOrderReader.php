<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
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
            'SKU' => 'SKU',
            (string)__('warehouse-commodities.quantity') => 'count',
            (string)__('warehouse-commodities.box-number') => 'box_id',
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
        try {
            DB::beginTransaction();
            if (!empty($data['trackingNumber'])) {
                $data['user_id'] = $userId;
                $modelName = $this->newEntry();
                $this->warehouseEntry = new $modelName($data);
                $isTransport = $data['is_transport'] ?? false;
                $this->warehouseEntry->is_transport = $isTransport;
                $this->warehouseEntry->save();
            }

            foreach ($data['commodities'] as $row) {
                $boxId = $row['box_id'];
                $box = $this->warehouseEntry->boxes()->updateOrCreate(['boxId' => $boxId], ['boxId' => $boxId]);
                $box->items()->create([
                    'commodity_id' => $row['commodity_id'],
                    'count' => $row['count']
                ]);
                //每次更新入库单商品的总数量
                $this->warehouseEntry->item_count += $row['count'];
                $this->warehouseEntry->save();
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
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }
}
