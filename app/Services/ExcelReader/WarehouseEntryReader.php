<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\WarehouseEntryExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use App\Warehouse;
use App\WarehouseEntry;
use App\Exceptions\LogicException;
use Exception;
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
use Illuminate\Support\Collection;

use function array_key_last;

class WarehouseEntryReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $warehouseEntry = null;
    private $rowsCount = 0;
    private $userId;
    private $excelReader;
    private $dataRedis;
    private $reader;
    private array $map = [
        '运单号' => 'trackingNumber',
        '仓库代码' => 'warehouse_id',
        '是否至美通承运' => 'is_official_shipper',
        '发货类型' => 'entry_type',
        '备注' => 'remark',
        'SKU' => 'SKU',
        '数量' => 'count',
        '箱号' => 'box_id',
        '是否转运' => 'is_transport',
    ];

    public function __construct($userId, $reader)
    {
        $this->reader = $reader;
        $asyncReader = WarehouseEntryExcelReader::class;
        $this->userId = $userId;
        $this->excelReader = $asyncReader;
        $this->dataRedis = new class {
            public Collection $list;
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
        return WarehouseEntry::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function getEntryType($type)
    {
        $type = trim($type);

        if ($type == '整柜') {
            return WarehouseEntry::TYPE_FULL;
        } elseif ($type == '散卡') {
            return WarehouseEntry::TYPE_PARTLY;
        } elseif ($type == '快递') {
            return WarehouseEntry::TYPE_EXPRESS;
        } else {
            return null;
        }
    }

    public function getIsOfficial($isOfficial)
    {
        return (trim($isOfficial) == '是') ? true : false;
    }

    /**
     * @throws LogicException
     */
    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        //第二行必填trackingNumber
        if ($rowIndex == 2 && empty($row['trackingNumber'])) {
            throw new LogicException("Line: $rowIndex 运单号为必填项，请检查后重新上传");
        }
        if (!empty($row['trackingNumber'])) {
            $row['trackingNumber'] = Helper::removeBlank($row['trackingNumber']);
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }

            $isOfficial = $this->getIsOfficial($row['is_official_shipper']);
            $entryType = $this->getEntryType($row['entry_type']);

            if (!WarehouseEntry::supportEntryType($isOfficial, $entryType)) {
                throw new LogicException('不支持扣费的头程类型2');
            }
            $row['user_id'] = \Auth::user()->id;
            $row['is_official_shipper'] = $isOfficial;
            $row['entry_type'] = $entryType;
            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;
            if (!Warehouse::byCode($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
            }
            $modelName = $this->newEntry();
            $this->warehouseEntry = new $modelName($row);

            $isTransport = isset($row['is_transport']) ? !!$row['is_transport'] : false;
            $this->warehouseEntry->is_transport = $isTransport;

//            $this->warehouseEntry->save();
        }

        if (!$this->warehouseEntry) {
            throw new LogicException("Line: $rowIndex 上传数据有误，请检查后重新上传");
        }
        //count必填
        if (!isset($row['count'])) {
            throw new LogicException("Line: $rowIndex 数量为必填项，请检查后重新上传");
        }
        if (!isset($row['box_id'])) {
            throw new LogicException("Line: $rowIndex 箱号为必填项，请检查后重新上传");
        }


//        $boxId = isset($row['box_id']) ? $row['box_id'] : $rowIndex;
//        $box = $this->warehouseEntry->boxes()->updateOrCreate(['boxId' => $boxId], ['boxId' => $boxId]);
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('SKU', $row['SKU'])
            ->where('user_id', \Auth::user()->id)
            ->orderBy('id', 'asc')
            ->first();
        if (!$commodity) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
        }

//        $box->items()->create([
//            'commodity_id' => $commodity->id,
//            'count' => $row['count']
//        ]);

        // 每次更新入库单商品的总数量
//        $this->warehouseEntry->item_count += $row['count'];
//        $this->warehouseEntry->save();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    /**
     * User: Yan
     * DateTime: 2024/8/31
     * @param array $data
     * @param int $userId
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        try {
            DB::beginTransaction();
            if (!empty($data['trackingNumber'])) {
                $isOfficial = $this->getIsOfficial($data['is_official_shipper']);
                $entryType = $this->getEntryType($data['entry_type']);

                $data['user_id'] = $userId;
                $data['is_official_shipper'] = $isOfficial;
                $data['entry_type'] = $entryType;
                $data['warehouse_id'] = Warehouse::byCode($data['warehouse_id'])->id;

                $modelName = $this->newEntry();
                $this->warehouseEntry = new $modelName($data);

                $isTransport = isset($data['is_transport']) && !!$data['is_transport'];
                $this->warehouseEntry->is_transport = $isTransport;

                $this->warehouseEntry->save();
            }

            foreach ($data['commodities'] as $row) {
                $boxId = $row['box_id'];
                $box = $this->warehouseEntry->boxes()->updateOrCreate(['boxId' => $boxId], ['boxId' => $boxId]);
                $commodity = $this->commodityQuery()
                    ->withoutDisabled()
                    ->where('SKU', $row['SKU'])
                    ->where('user_id', $data['user_id'])
                    ->orderBy('id', 'asc')
                    ->first();
                $box->items()->create([
                    'commodity_id' => $commodity->id,
                    'count' => $row['count']
                ]);

                //每次更新入库单商品的总数量
                $this->warehouseEntry->item_count += $row['count'];
                $this->warehouseEntry->save();
            }
            $service = BackendTaskService::makeFromExisted($id);
            $proJob = $service->processJob($data['identifier']);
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
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/9/27
     * @param Collection $collection
     * @return Collection
     */
    public function structureData(Collection $collection): Collection
    {
        $ordersData = array();
        foreach ($collection as $k => $v) {
            if ($v['trackingNumber']) {
                $ordersData[] = [
                    'trackingNumber'      => $v['trackingNumber'],
                    'warehouse_id'        => $v['warehouse_id'],
                    'is_official_shipper' => $v['is_official_shipper'],
                    'entry_type'          => $v['entry_type'],
                    'remark'              => $v['remark'],
                    'SKU'                 => $v['SKU'],
                    'count'               => $v['count'],
                    'box_id'              => $v['box_id'],
                    'is_transport'        => $v['is_transport'] ?? false,
                    'identifier'          => (int)$k + 2,
                ];
            }

            if ($v['SKU']) {
                $ordersData[array_key_last($ordersData)]['commodities'][] = [
                    'SKU'    => $v['SKU'],
                    'count'  => $v['count'],
                    'box_id' => $v['box_id'],
                ];
            }
        }
        //$ordersData 转对象
        return collect($ordersData);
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
            $arrOrderNo = $this->dataRedis->list->pluck('identifier')->toArray();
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
