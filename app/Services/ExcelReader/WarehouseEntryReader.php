<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\WarehouseEntryExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use App\Warehouse;
use App\InboundOrder;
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

class WarehouseEntryReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $warehouseEntry = null;
    private array $map = [
        '运单号' => 'trackingNumber',
        '仓库代码' => 'warehouse_id',
        '是否至美通承运' => 'is_official_shipper',
        '发货类型' => 'entry_type',
        '备注' => 'remark',
        'SKU' => 'SKU',
        '数量' => 'count',
        '箱号' => 'box_id',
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
        return WarehouseEntryExcelReader::class;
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
        return InboundOrder::class;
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
            return InboundOrder::TYPE_FULL;
        } elseif ($type == '散卡') {
            return InboundOrder::TYPE_PARTLY;
        } elseif ($type == '快递') {
            return InboundOrder::TYPE_EXPRESS;
        } else {
            return null;
        }
    }

    public function getIsOfficial($isOfficial): bool
    {
        return (trim($isOfficial) == '是') ? true : false;
    }

    /**
     * @throws LogicException
     */
    public function onRow(Row $row)
    {
    }


    /**
     * User: Yan
     * @param array $data // 异步回调excel数据
     * @param int $userId // 用户id
     * @param int $id // 异步任务id
     * @return bool
     * @throws Exception
     * 异步导入插入数据库方法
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
                if (!Warehouse::byCode($data['warehouse_id'])) {
                    throw new LogicException("仓库代码为「" . $data['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
                }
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
                if (!$commodity) {
                    throw new LogicException("SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
                }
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
}
