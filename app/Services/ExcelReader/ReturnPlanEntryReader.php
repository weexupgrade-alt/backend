<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\ReturnPlanEntryExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Notify\Feishu;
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

class ReturnPlanEntryReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $returnPlanEntry = null;
    private $truckTrackingCount = 0;
    private $isCheckRepair = false;
    private $rowsCount = 0;
    private $userId;
    private $excelReader;
    private $dataRedis;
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

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = ReturnPlanEntryExcelReader::class;
        $this->dataRedis = new class {
            public array $list;
            public int $user_id;
            public int $id;
        };
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });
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
        return BulkCommodity::query();
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        if (!empty($row['is_truck']) && !empty($row['is_check_repair'])) {
            $row['is_truck'] = $row['is_truck'] == '是';
            $this->isCheckRepair = $row['is_check_repair'] == '是';

            if ($this->isCheckRepair && !\Auth::user()->can_use_check_repair) {
                throw new LogicException("Line: $rowIndex 无维修检测业务权限，请联系客服开通");
            }

//            $modelName = $this->newEntry();
//            $this->returnPlanEntry = new $modelName($row);
//            $this->returnPlanEntry->save();
        }

        if ($row['is_truck'] == '是') {
            $this->truckTrackingCount++;
            if ($this->truckTrackingCount > 1) {
                throw new LogicException("Line: $rowIndex 卡车退仓计划仅能包含一个运单号");
            }
        }

//        $boxData = [
//            'boxId' => $rowIndex,
//            'trackingNumber' => Helper::removeBlank($row['trackingNumber']),
//        ];

//        $validate = Validator::make($boxData, ReturnPlanEntryBox::$rules);
//        if ($validate->fails()) {
//            throw new LogicException("运单号：{$boxData['trackingNumber']}重复，请检查");
//        }
//        $box = $this->returnPlanEntry->boxes()->create($boxData);

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            /** @phpstan-ignore-next-line */
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        // throw new LogicException('维修检测退仓计划每箱货物有且只能有一种SKU');
        if ($this->isCheckRepair && !$commodity->image) {
            throw new LogicException("Line: $rowIndex 维修检测退仓计划每箱货物都必须包含图片，请补充条码 {$row['barCode']} 的图片");
        }

//        $box->items()->create([
//            'commodity_id' => $commodity->id,
//            'count' => $row['count']
//        ]);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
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
                $returnPlanEntryAdd['user_id'] = $userId;
                $returnPlanEntryAdd['warehouse_id'] = Warehouse::byCode($returnPlanEntryAdd['warehouse_id'])->id;
                $returnPlanEntryAdd['is_truck'] = $returnPlanEntryAdd['is_truck'] == '是';
                $this->isCheckRepair = $returnPlanEntryAdd['is_check_repair'] =
                    $returnPlanEntryAdd['is_check_repair'] == '是';
                $this->returnPlanEntry = new $modelName($returnPlanEntryAdd);
                $this->returnPlanEntry->save();
            }

            foreach ($orderData['commodities'] as $row) {
                $boxData = [
                    'boxId' => $orderData['identifier'],
                    'trackingNumber' => Helper::removeBlank($row['trackingNumber']),
                ];

                $box = $this->returnPlanEntry->boxes()->create($boxData);

                $commodity = $this->commodityQuery()
                    ->withoutDisabled()
                    ->where('barCode', $row['barCode'])
                    ->where('user_id', $userId)
                    ->first();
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
    /**
     * User: Yan
     * DateTime: 2024/9/3
     * @param Collection $collection
     * @return array
     * 构造分组
     */
    public function structureData(Collection $collection): array
    {
        // 构造订单数据
        $ordersData = [];
        foreach ($collection as $k => $v) {
            if ($v['warehouse_id']) {
                $ordersData[] = [
                    'warehouse_id'    => $v['warehouse_id'],
                    'is_truck'        => $v['is_truck'],
                    'is_check_repair' => $v['is_check_repair'],
                    'remark'          => $v['remark'],
                    'boxes_count'     => $v['boxes_count'],
                    'sender'          => $v['sender'],
                    'address'         => $v['address'],
                    'zipCode'         => $v['zipCode'],
                    'contact'         => $v['contact'],
                    'trackingNumber'  => $v['trackingNumber'],
                    'barCode'         => $v['barCode'],
                    'count'           => $v['count'],
                    'identifier'      => (int)$k + 2,
                ];
            }

            if ($v['barCode']) {
                $ordersData[\array_key_last($ordersData)]['commodities'][] = [
                    'trackingNumber' => $v['trackingNumber'],
                    'barCode'        => $v['barCode'],
                    'count'          => $v['count'],
                ];
            }
        }
        return $ordersData;
    }
    /**
     * @throws Exception
     */
    public function getCollection($file): array
    {
        try {
            $sheetsReader = new MutipleSheetReader($this);
            Excel::import($sheetsReader, $file);
            $count = $this->getRowCount();
            $this->dataRedis->list = $this->structureData(Excel::toCollection($sheetsReader, $file)['实际填写上传页']);
            $arrOrderNo = array_column($this->dataRedis->list, 'identifier');
            /** @psalm-suppress NoInterfaceProperties */
            $taskHash = [
                'type'    => $this->excelReader::TYPE,
                'user_id' => $this->userId,
            ];
            $makeData = $this->excelReader::makeNew(
                $arrOrderNo,
                Auth::user(),
                [
                    $taskHash,
                    'concurrency' => $this->excelReader::$concurrency
                ],
                date('Y-m-d H:i:s', time())
            );
            $this->dataRedis->id = $makeData->getModelId();
            $this->dataRedis->user_id = $this->userId;
            $res = (new AsyncTaskService())
                ->redisLPush($this->excelReader::TYPE, $this->dataRedis);
            return [
                'res'       => $res,
                'taskCount' => $count,
                'taskName'  => $this->excelReader::$name,
                'id'        => $this->dataRedis->id
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
