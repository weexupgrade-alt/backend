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
    private $isCheckRepair = false;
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
        try {
            DB::beginTransaction();

            if (!empty($orderData['is_truck']) && !empty($orderData['is_check_repair'])) {
                $modelName = $this->newEntry();
                array_walk($orderData, function ($value, $key) use (&$returnPlanEntryAdd) {
                    $indexes = array_values($this->map);
                    if (in_array($key, $indexes)) {
                        $returnPlanEntryAdd[$key] = $value;
                    }
                });
                $this->isCheckRepair = $orderData['is_check_repair'] == Helper::trans('async.Yes');
                $returnPlanEntryAdd['user_id'] = $userId;
                //检查$returnPlanEntryAdd['warehouse_id']是否存在
                if (!Warehouse::byCode($returnPlanEntryAdd['warehouse_id'])) {
                    throw new LogicException(
                        Helper::trans('return-plan-entry-reader.set-row.warehouse-not-exist', [
                            'line' => $orderData['identifier'],
                            'warehouse' => $orderData['warehouse_id']
                        ])
                    );
                }
                $returnPlanEntryAdd['warehouse_id'] = Warehouse::byCode($returnPlanEntryAdd['warehouse_id'])->id;
                $returnPlanEntryAdd['is_truck'] = $returnPlanEntryAdd['is_truck'] == Helper::trans('async.Yes');
                if (!empty($returnPlanEntryAdd['is_truck']) && !empty($returnPlanEntryAdd['is_check_repair'])) {
                    $row['is_truck'] = $returnPlanEntryAdd['is_truck'] == Helper::trans('async.Yes');
                    $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] == Helper::trans('async.Yes');
                    $user = User::query()->where('id', $userId)->first();
                    /** @var User $user */
                    if ($this->isCheckRepair && !$user->can_use_check_repair) {
                        throw new LogicException(Helper::trans('return-plan-entry-reader.set-row.no-check-repair-permission'));
                    }
                }
                $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] =
                    $returnPlanEntryAdd['is_check_repair'] == Helper::trans('async.Yes');
                $this->returnPlanEntry = new $modelName($returnPlanEntryAdd);
                $this->returnPlanEntry->save();
            }

            foreach ($orderData['commodities'] as $row) {
                $commodity = $this->commodityQuery()
                    ->withoutDisabled()
                    ->where('barCode', $row['barCode'])
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    throw new LogicException(Helper::trans('return-plan-entry-reader.set-row.commodity-not-exist', [
                        'barcode' => $row['barCode']
                    ]));
                }
                if ($this->isCheckRepair && !$commodity->image) {
                    throw new LogicException(Helper::trans('return-plan-entry-reader.set-row.commodity-image-required', [
                        'barcode' => $row['barCode']
                    ]));
                }
                $boxData = [
                    'boxId' => $orderData['identifier'],
                    'trackingNumber' => Helper::removeBlank($row['trackingNumber']),
                ];

                $box = $this->returnPlanEntry->boxes()->create($boxData);
                $box->items()->create([
                    'commodity_id' => $commodity->id,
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
