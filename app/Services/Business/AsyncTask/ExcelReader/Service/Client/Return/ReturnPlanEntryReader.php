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
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class ReturnPlanEntryReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $returnPlanEntry = null;
    private $isCheckRepair = false;
    private array $map = [
        '仓库代码' => 'warehouse_id',
        '是否为卡车发货' => 'is_truck',
        '是否为维修检测' => 'is_check_repair',
        '备注' => 'remark',
        '总箱数' => 'boxes_count',
        '发件人' => 'sender',
        '地址' => 'address',
        '邮编' => 'zipCode',
        '联系方式' => 'contact',
        '运单号' => 'trackingNumber',
        '产品条码' => 'barCode',
        '数量' => 'count',
    ];

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return ReturnPlanEntryExcelReader::class;
    }

    /**
     * 限制读取的最大列，优化导入速度
     * @link https://github.com/zipto/backend-app/issues/2853
     * @return string
     */
    public function endColumn(): string
    {
        return 'Z';
    }


    public function newEntry()
    {
        return ReturnPlanEntry::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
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
                $this->isCheckRepair = $orderData['is_check_repair'] == '是';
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
                $returnPlanEntryAdd['is_truck'] = $returnPlanEntryAdd['is_truck'] == '是';
                if (!empty($returnPlanEntryAdd['is_truck']) && !empty($returnPlanEntryAdd['is_check_repair'])) {
                    $row['is_truck'] = $returnPlanEntryAdd['is_truck'] == '是';
                    $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] == '是';
                    $user = User::query()->where('id', $userId)->first();
                    /** @var User $user */
                    if ($this->isCheckRepair && !$user->can_use_check_repair) {
                        throw new LogicException(Helper::trans('return-plan-entry-reader.set-row.no-check-repair-permission'));
                    }
                }
                $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] =
                    $returnPlanEntryAdd['is_check_repair'] == '是';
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
