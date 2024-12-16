<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\ReturnPlanEntryExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Notify\Feishu;
use App\User;
use App\Warehouse;
use App\ReturnPlanEntry;
use App\Exceptions\LogicException;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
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
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $orderData, int $userId, int $id): bool
    {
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
                        "Line: " . $orderData['identifier'] . " 代码为「" . $orderData['warehouse_id'] . "」的仓库不存在, 请检查后重新上传"
                    );
                }
                $returnPlanEntryAdd['warehouse_id'] = Warehouse::byCode($returnPlanEntryAdd['warehouse_id'])->id;
                $returnPlanEntryAdd['is_truck'] = $returnPlanEntryAdd['is_truck'] == '是';
                if (!empty($returnPlanEntryAdd['is_truck']) && !empty($returnPlanEntryAdd['is_check_repair'])) {
                    $row['is_truck'] = $returnPlanEntryAdd['is_truck'] == '是';
                    $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] == '是';
                    $user = User::query()->where('id', $userId)->first();
                    if ($this->isCheckRepair && !$user->can_use_check_repair) {
                        throw new LogicException("无维修检测业务权限，请联系客服开通");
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
                    throw new LogicException("条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
                }
                if ($this->isCheckRepair && !$commodity->image) {
                    throw new LogicException("维修检测退仓计划每箱货物都必须包含图片，请补充条码 {$row['barCode']} 的图片");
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
            $service = BackendTaskService::makeFromExisted($id);
            $proJob = $service->processJob($orderData['identifier']);
            if (!$proJob) {
                DB::rollBack();
                return false;
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            throw new LogicException($e->getMessage());
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN
            );
            Helper::writeLog('async_excel_writer_log', $message);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }
}
