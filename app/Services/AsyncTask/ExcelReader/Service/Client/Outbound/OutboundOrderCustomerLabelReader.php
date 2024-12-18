<?php

namespace App\Services\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\BackendTask\BackendTaskService;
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

    private $delivery;

    private $box;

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
            throw new LogicException("Line: $rowIndex 是否添加包材必填");
        }
        if (!in_array($row['package_type'], ['仓库自选包材', '添加塑料袋', '添加气泡袋', '添加纸箱', '不添加包材'])) {
            throw new LogicException("Line: $rowIndex 是否添加包材填写错误");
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
                    throw new LogicException("仓库代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
                }
                $warehouse = Warehouse::byCode($row['warehouse_id']);
                $this->order->warehouse_id = $warehouse->id;
                $this->order->user_id = $userId;
                $this->order->package_type = $this->setPackageType($row, $data['identifier']);
                $this->order->order_type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
                $this->order->save();

                $this->delivery = new OutboundOrderDelivery([
                    'reference_1' => $row['reference_1']
                ]);
                $this->order->deliveries()->save($this->delivery);
                $this->box = new OutboundOrderDeliveryBox();
                $this->box->type = 'box';
                $this->box->tracking_no = Helper::removeBlank($row['tracking_no']);
                $this->box->package_type = $this->setPackageType($row, $data['identifier']);

                // 每次创建新订单， 清空订单商品数据
                $this->commodity = [];
            }

            foreach ($data['commodities'] as $subordinate) {
                $commodity = $this->commodityQuery()
                    ->where('barCode', $subordinate['barCode'])
                    ->where('state', 'enabled')
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    throw new LogicException("条码为「" . $subordinate['barCode'] . "」的产品不存在, 请检查后重新上传");
                }
                $deliveryItem = new OutboundOrderDeliveryItem([
                    'commodity_id' => $commodity->id,
                    'count' => $subordinate['count']
                ]);
                /** @psalm-suppress InvalidArgument */
                $this->delivery->items()->save($deliveryItem);

                $boxItem = new OutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $commodity->id;
                $boxItem->count = $subordinate['count'];
                /** @psalm-suppress InvalidArgument */
                $this->box->items()->save($boxItem);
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
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }
}
