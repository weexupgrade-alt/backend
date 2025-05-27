<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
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

class OutboundOrderCustomerLabelReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $rowsCount = 0;

    private $order;

    private array $map = [
        '运单号'       => 'tracking_no',
        '仓库代码'     => 'warehouse_id',
        '是否添加包材' => 'package_type',
        '产品条码'     => 'barCode',
        '数量'         => 'count',
        '参考号'       => 'reference_1',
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
        return OutboundOrderCustomerLabelExcelReader::class;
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

    public function newOrder()
    {
        return BulkOutboundOrder::class;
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

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    /**
     * @param array $row
     * @param int $rowIndex
     * @return string|null
     * @throws LogicException 校验和设置包材
     */
    public function setPackageType(array $row, int $rowIndex)
    {
        if (!isset($row['package_type'])) {
            throw new LogicException(Helper::trans('outbound-order-customer-label-reader.set-package-type.package-type-required', ['line' => $rowIndex]));
        }
        if (!in_array($row['package_type'], ['仓库自选包材', '添加塑料袋', '添加气泡袋', '添加纸箱', '不添加包材'])) {
            throw new LogicException(Helper::trans('outbound-order-customer-label-reader.set-package-type.package-type-invalid', ['line' => $rowIndex]));
        }

        if ($row['package_type'] == "仓库自选包材") {
            return OutboundOrder::PACKAGE_TYPE_CUSTOM;
        } elseif ($row['package_type'] == "添加塑料袋") {
            return OutboundOrder::PACKAGE_TYPE_PLASTIC;
        } elseif ($row['package_type'] == "添加气泡袋") {
            return OutboundOrder::PACKAGE_TYPE_BUBBLE;
        } elseif ($row['package_type'] == "添加纸箱") {
            return OutboundOrder::PACKAGE_TYPE_BOX;
        } elseif ($row['package_type'] == "不添加包材") {
            return null;
        }
        return null;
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
        try {
            DB::beginTransaction();
            $row = [];
            array_walk($data, function ($value, $key) use (&$row) {
                $indexes = array_values($this->map);
                if (in_array($key, $indexes)) {
                    $row[$key] = $value;
                }
            });
            // 如果运单号存在，则新创建订单
            if (!empty($row['tracking_no'])) {
                $modelName = $this->newOrder();
                $this->order = new $modelName();
                $warehouse = Warehouse::byCode($row['warehouse_id']);
                if (!$warehouse) {
                    throw new LogicException(Helper::trans('outbound-order-customer-label-reader.set-row.warehouse-not-exist', ['code' => $row['warehouse_id']]));
                }

                // tracking 重复校验
                $existsTracking = OutboundOrder::query()
                    ->where('tracking_no', $row['tracking_no'])
                    ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                    ->exists();
                if ($existsTracking) {
                    throw new LogicException("「" . $row['tracking_no'] . "」的运单号已存在, 请检查后重新上传");
                }

                $warehouse = Warehouse::byCode($row['warehouse_id']);
                $this->order->warehouse_id = $warehouse->id;
                $this->order->user_id = $userId;
                $this->order->package_type = $this->setPackageType($row, $data['identifier']);
                $this->order->order_type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
                $this->order->reference_1 = $row['reference_1'];
                $this->order->tracking_no = Helper::removeBlank($row['tracking_no']);
                $this->order->save();
            }

            foreach ($data['commodities'] as $subordinate) {
                $commodity = $this->commodityQuery()
                    ->where('barCode', $subordinate['barCode'])
                    ->where('state', 'enabled')
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    throw new LogicException(Helper::trans('outbound-order-customer-label-reader.set-row.commodity-not-exist', ['barcode' => $subordinate['barCode']]));
                }
                $orderItem = new OrderItem([
                    'commodity_id' => $commodity->id,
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
