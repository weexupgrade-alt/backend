<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderCustomerLabelExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Notify\Feishu;
use App\User;
use App\Warehouse;
use App\BulkOutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryItem;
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

class BulkOutboundOrderCustomerLabelReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $rowsCount = 0;

    private $order;

    private $delivery;

    private $box;

    private $commodity;

    private $userId;
    private $excelReader;
    private $dataRedis;
    private $deliveryIs;

    private array $map = [
        '运单号' => 'tracking_no',
        '产品条码' => 'barCode',
        '数量' => 'count',
        '仓库代码' => 'warehouse_id',
        '是否添加包材' => 'package_type',
        '参考号' => 'reference_1',
    ];

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = BulkOutboundOrderCustomerLabelExcelReader::class;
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

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    protected function hasItems()
    {
        return true;
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        /** @var User|null $user */
        $user = \Auth::user();
        if ($rowIndex == 2 && empty($row['tracking_no'])) {
            throw new LogicException("Line: $rowIndex 必须填写运单号");
        }
        // 如果运单号存在，则新创建订单
        if (!empty($row['tracking_no'])) {
            ++$this->rowsCount;

            $modelName = $this->newOrder();
            $this->order = new $modelName();
            if (strlen($row['warehouse_id']) < 1) {
                throw new LogicException("Line: $rowIndex 仓库代码不能为空, 请检查后重新上传");
            }
            $warehouse = Warehouse::byCode($row['warehouse_id']);
            if (!$warehouse) {
                throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
            }
            $this->order->warehouse_id = $warehouse->id;
            $this->order->user_id = \Auth::user()->id;
            $this->order->order_type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;

            if (!preg_match('/^[a-zA-Z0-9]+$/', $row['tracking_no'])) {
                throw new LogicException("Line: $rowIndex 运单号只能是数字或字母的组合, 请检查后重新上传");
            }
//            // reference_1 是否重复
//            $reference_1 = BulkOutboundOrderDelivery::query()
//                ->where('reference_1', $row['reference_1'])
//                ->exists();
//            if ($reference_1) {
//                throw new LogicException("Line: $rowIndex 参考号为「" . $row['reference_1'] . "」的订单已存在, 请检查后重新上传");
//            }
//

//            $trackingExBoxes = BulkOutboundOrderDeliveryBox::query()
//                ->where('tracking_no', $row['tracking_no'])
//                ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
//                ->whereHas('delivery')
//                ->exists();
//            if ($trackingExBoxes) {
//                throw new LogicException("Line: $rowIndex 运单号为「" . $row['tracking_no'] . "」的订单已存在, 请检查后重新上传");
//            }
//            if (in_array($this->order->order_type, BulkOutboundOrder::typesForScan())) {
//                $trackingExBoxes = BulkOutboundOrderDeliveryBox::query()
//                    ->where('tracking_no', $row['tracking_no'])
//                    ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
//                    ->whereHas('delivery')
//                    ->get();
//                if ($trackingExBoxes->count() > 0) {
//                    $errMsg = 'Tracking ' . $row['tracking_no'] . ' 已存在于以下订单: ';
//                    $errCount = 0;
//                    foreach ($trackingExBoxes as $_box) {
//                        $delivery = $_box->delivery;
//                        $order = BulkOutboundOrder::query()->where("id", $delivery->order_id)->first();
//                        if ($order) {
//                            $errCount++;
//                            $errMsg .= $order->orderId . ', ';
//                        }
//                    }
//                    if ($errCount > 0) {
//                        $errMsg = rtrim(rtrim($errMsg), ',');
//                        throw new LogicException($errMsg);
//                    }
//                }
//            }

            $this->delivery = new OutboundOrderDelivery([
                'reference_1' => $row['reference_1']
            ]);
            $this->box = new OutboundOrderDeliveryBox();
            $this->box->type = 'box';
            $this->box->tracking_no = Helper::removeBlank($row['tracking_no']);
            $this->box->package_type = $this->setPackageType($row, $rowIndex);
            // 每次创建新订单， 清空订单商品数据
            $this->commodity = [];
        }

        if (!$this->hasItems()) {
            return;
        }

        // 查看下如果没有之前处理的数据，那么说明没有创建订单
        if (empty($this->order) || empty($this->delivery) || empty($this->box)) {
            throw new LogicException("Line: $rowIndex 行之前并未创建订单, 请检查后重新上传");
        }

        // 查看当前单商品是否上传重复
        if (in_array($row['barCode'], $this->commodity)) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品重复上传, 请检查后重新上传");
        }
        $this->commodity[] = $row['barCode'];

        $commodity = $this->commodityQuery()
            ->where('barCode', $row['barCode'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }
        if ($commodity->state !== 'enabled') {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品已禁用, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
        }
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
     * DateTime: 2024/9/3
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
                $this->order->warehouse_id = $warehouse->id;
                $this->order->user_id = $userId;
                $this->order->order_type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
                $this->order->save();

                $this->delivery = new OutboundOrderDelivery([
                    'reference_1' => $row['reference_1']
                ]);
                $this->order->deliveries()->save($this->delivery);
                $this->box = new OutboundOrderDeliveryBox();
                $this->box->type = 'box';
                $this->box->tracking_no = Helper::removeBlank($row['tracking_no']);
                $this->box->package_type = $row['package_type'];

                $this->delivery->boxes()->save($this->box);

                // 每次创建新订单， 清空订单商品数据
                $this->commodity = [];
            }

            foreach ($data['commodities'] as $subordinate) {
                $commodity = $this->commodityQuery()
                    ->where('barCode', $subordinate['barCode'])
                    ->where('user_id', $userId)
                    ->first();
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

    /**
     * User: Yan
     * DateTime: 2024/9/27
     * @param Collection $collection
     * @return Collection
     * @throws LogicException
     */
    public function structureData(Collection $collection): Collection
    {
        $ordersData = [];
        foreach ($collection as $k => $v) {
            $v = $v->toArray();
            if ($v['tracking_no']) {
                $v['identifier'] = (int)$k + 2;
                $v['package_type'] = $this->setPackageType($v, $v['identifier']);
                $ordersData[] = $v;
            }
            if ($v['barCode']) {
                $ordersData[\array_key_last($ordersData)]['commodities'][] = [
                    'barCode' => $v['barCode'],
                    'count'   => $v['count'],
                ];
            }
        }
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
