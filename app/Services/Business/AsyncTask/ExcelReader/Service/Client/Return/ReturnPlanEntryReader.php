<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntry;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;

class ReturnPlanEntryReader extends ExcelReader
{
    private $returnPlanEntry = null;
    public array $map;

    public function __construct()
    {
        // 初始化映射关系
        $this->map = [
            (string)Helper::trans('return-plan-entries.warehouse_id') => 'warehouse_id',//仓库代码
            (string)Helper::trans('return-plan-entries.is_truck') => 'is_truck',//是否为卡车发货
            (string)Helper::trans('return-plan-entries.is_check_repair') => 'is_check_repair',//是否为维修检测
            (string)Helper::trans('return-plan-entries.note_t') => 'remark',//备注
            (string)Helper::trans('return-plan-entries.boxes_count_t') => 'boxes_count',//总箱数
            (string)Helper::trans('return-plan-entries.sender_t') => 'sender',//发件人
            (string)Helper::trans('return-plan-entries.address') => 'address',//地址
            (string)Helper::trans('return-plan-entries.postal-code') => 'zipCode',//邮编
            (string)Helper::trans('return-plan-entries.contact') => 'contact',//联系方式
            (string)Helper::trans('return-plan-entries.shipping-order-number_t') => 'trackingNumber',//运单号
            (string)Helper::trans('outbound-orders.barCode_r') => 'barCode',//产品条码
            (string)Helper::trans('outbound-orders.count_t') => 'count',//数量
        ];
    }
    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return ReturnPlanEntryExcelReader::class;
    }


    public function newEntry()
    {
        return ReturnPlanEntry::class;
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
                ->select(['id', 'barCode', 'image'])
                ->get();
            // key 为 barCode，value 为 ['id', 'image']
            $barCodes   = collect($barCodes)->keyBy('barCode')->map(function ($item) {
                return ['id' => $item['id'], 'image' => $item['image']];
            })->toArray();
        }
        // 获取用户can_use_check_repair
        $canUseCheckRepair =
            User::query()->where('id', $userId)
                ->value('can_use_check_repair');
        $result = [
            'barCodes' => $barCodes,
            'warehouseList' => $warehouseList,
            'canUseCheckRepair' => $canUseCheckRepair
        ];
        $hashInput = array_merge($barCodes, $warehouseList, (array)$canUseCheckRepair);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }
    /**
     * User: Yan
     * DateTime: 2024/9/6
     * @param array $orderData
     * @param int $userId
     * @param int $id //异步任务id
     * @return bool
     * @throws Exception
     * //异步回调插入数据
     */
    public function setRow(array $orderData, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        try {
            DB::beginTransaction();
            $orderData['user_id'] = $userId;
            $modelName = $this->newEntry();
            $this->returnPlanEntry = new $modelName($orderData);
            $this->returnPlanEntry->save();

            foreach ($orderData['commodities'] as $row) {
                $boxData = [
                    'boxId' => $orderData['identifier'],
                    'trackingNumber' => $row['trackingNumber'],
                ];
                $box = $this->returnPlanEntry->boxes()->create($boxData);
                $box->items()->create([
                    'commodity_id' => $row['commodity_id'],
                    'count' => $row['count']
                ]);
            }
            $proJob = $service->processJob($orderData['identifier']);
            if (!$proJob) {
                DB::rollBack();
                return false;
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $service->dealFailedJobs($orderData['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                "异步导入异常信息 {$message}",
                Feishu::LEVEL_WARN
            );
            Helper::writeLog(
                'async_excel_writer_log',
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }
}
