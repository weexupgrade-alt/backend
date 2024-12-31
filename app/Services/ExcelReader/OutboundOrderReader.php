<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\OutboundOrdersExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class OutboundOrderReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $userId;
    private $excelReader;
    private $rowsCount = 0;
    private $dataRedis;
    private string $orderType;

    private $map = [
        '订单号' => 'ref_no',
        '仓库代码' => 'warehouse_id',
        '产品SKU' => 'SKU',
        '数量' => 'count',
        '店铺名' => 'shop_name',
        '收货邮编' => 'postal_code',
        '收货地址1' => 'street1',
        '收货地址2' => 'street2',
        '收货地址3' => 'street3',
        '收货人名称' => 'contact_name',
        '收货国家代码' => 'country',
        '收货省州' => 'state',
        '收货城市' => 'city',
        '联系电话' => 'phone',
        '是否添加包材' => 'package_type',
        '物流渠道' => 'shipping_channel_key',
        '是否需要签名' => 'is_sigcon',
    ];

    public function __construct($userId)
    {
        $this->orderType = 'outbound_order';
        $this->userId = $userId;
        $this->excelReader = OutboundOrdersExcelReader::class;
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
        return OutboundOrder::class;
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

    /**
     * @throws LogicException
     */
    public function onRow(Row $row)
    {
        ++$this->rowsCount;
        $rowIndex = $row->getIndex();
        $originalRow = $row->toArray(null, false, true, $this->endColumn());
        $row = [];
        array_walk($originalRow, function ($value, $key) use (&$row) {
            $indexes = array_values($this->map);
            if (in_array($key, $indexes)) {
                $row[$key] = $value;
            }
        });
        Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));
        /** @var User|null $user */
        $user = \Auth::user();
        $userId = $user->id;
        /** @psalm-suppress NoInterfaceProperties */
        $warehouseId = $user->default_warehouse;
        if (!isset($row['SKU'])) {
            throw new LogicException("Line: $rowIndex 产品SKU必填");
        }
        if (!isset($row['count'])) {
            throw new LogicException("Line: $rowIndex 数量必填");
        }
        if (!is_numeric($row['count'])) {
            throw new LogicException("Line: $rowIndex 数量必须是数字");
        }
        //第二行必须填写street1
        if ($rowIndex == 2 && empty($row['street1'])) {
            throw new LogicException("Line: $rowIndex 必须填写收货地址1");
        }
        if (!empty($row['street1'])) {
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }
            if (!Warehouse::byCode($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
            }
            if (!isset($row['country'])) {
                throw new LogicException("Line: $rowIndex 收货国家代码必填，如US");
            }

            $row = $this->setPackageType($row, $rowIndex);

            if (!empty($row['shipping_channel_key'])) {
                $shippingChannel = ShippingChannel::get(
                    $row['shipping_channel_key'],
                    $userId,
                    $warehouseId,
                    true
                );

                if (
                    !$shippingChannel ||
                    !WarehouseShippingChannel::checkWarehouseBindChannelValid(
                        $warehouseId,
                        $shippingChannel->getAttribute('key'),
                        true
                    )
                ) {
                    throw new LogicException(__("exceptions.invalid-shipping-channel", ['key' => $rowIndex]));
                }

                // 如果渠道没有配置签收费，是否签收填了是也会被忽略
                if ($shippingChannel->getSigconPrice() == null) {
                    unset($row['is_sigcon']);
                } else {
                    if (isset($row['is_sigcon']) && $row['is_sigcon'] == '是') {
                        $row['is_sigcon'] = true;
                        $row['shipping_channel_meta'] = ['service' => ShippingChannel::SERVICE_SIGCON];
                    } else {
                        $row['is_sigcon'] = false;
                        $row['shipping_channel_meta'] = ['service' => ShippingChannel::SERVICE_DELCON];
                    }
                }
            }

            $row['user_id'] = $userId;
            if (isset($row['is_package']) && $row['is_package'] == '是') {
                $row['is_package'] = true;
            } else {
                $row['is_package'] = false;
            }
//start 添加数据库操作
//            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;
//
//            $modelName = $this->newOrder();
//
//            $this->order = new $modelName($row);
//            $this->order->save();
//
//            $this->order->shipTo()->create([
//                'street1' => $row['street1'],
//                'street2' => $row['street2'] ?: null,
//                'street3' => $row['street3'] ?: null,
//                'country' => $row['country'],
//                'postal_code' => $row['postal_code'],
//                'state' => $row['state'],
//                'city' => $row['city'],
//                'phone' => $row['phone'] ?: null,
//                'contact_name' => $row['contact_name'],
//            ]);
//end
            // $errors = $shippingChannel->available(
            //     $this->order->weight,
            //     $this->order->length,
            //     $this->order->width,
            //     $this->order->height
            // );

            // if (count($errors) > 0) {
            //     throw new LogicException("Line: " . ($rowIndex) . " 物流渠道" . $row['shipping_channel_key'] . "限制：\n" . $this->order->shippingChannelErrorsToString($errors));
            // }
        }

        if (!$this->hasItems()) {
            return;
        }

        if (!isset($row['SKU'])) {
            throw new LogicException("Line: $rowIndex 产品SKU必填");
        }

        /** @psalm-suppress NoInterfaceProperties */
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('SKU', $row['SKU'])
            ->where('user_id', $user->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);

        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的数量无效, 请检查后重新上传");
        }

//        $this->order->items()->create([
//            'commodity_id' => $commodity->id,
//            'count' => $row['count']
//        ]);
    }
    /**
     * User: Yan
     * DateTime: 2024/9/29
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

            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;
            $row['user_id'] = $userId;
            $row['order_type'] = $this->orderType;
            $row['is_package'] = $data['is_package'];
            if (!empty($row['shipping_channel_key'])) {
                $shippingChannel = ShippingChannel::get(
                    $row['shipping_channel_key'],
                    $userId,
                    $row['warehouse_id'],
                    true
                );
                // 如果渠道没有配置签收费，是否签收填了是也会被忽略
                if ($shippingChannel->getSigconPrice() == null) {
                    unset($row['is_sigcon']);
                } else {
                    if (isset($row['is_sigcon']) && $row['is_sigcon'] == '是') {
                        $row['is_sigcon'] = true;
                        $row['shipping_channel_meta'] = ['service' => ShippingChannel::SERVICE_SIGCON];
                    } else {
                        $row['is_sigcon'] = false;
                        $row['shipping_channel_meta'] = ['service' => ShippingChannel::SERVICE_DELCON];
                    }
                }
            }
            $modelName = $this->newOrder();
            $this->order = new $modelName($row);
            $this->order->save();

            $res = $this->order->shipTo()->create([
                'street1'      => $row['street1'],
                'street2'      => $row['street2'] ?: null,
                'street3'      => $row['street3'] ?: null,
                'country'      => $row['country'],
                'postal_code'  => $row['postal_code'],
                'state'        => $row['state'],
                'city'         => $row['city'],
                'phone'        => $row['phone'] ?: null,
                'contact_name' => $row['contact_name'],
            ]);
            if (!$res) {
                DB::rollBack();
                throw new Exception("订单保存失败");
            }
            foreach ($data['commodities'] as $row) {
                $commodity = $this->commodityQuery()
                    ->withoutDisabled()
                    ->where('SKU', $row['SKU'])
                    ->where('user_id', $userId)
                    ->first();
                $this->order->items()->create([
                    'commodity_id' => $commodity->id,
                    'count'        => $row['count']
                ]);
            }

            if (isset($shippingChannel)) {
                $shippingChannel->verifyOrderShippingLimits($this->order);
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
    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    /**
     * @param array $row
     * @param int $rowIndex
     * @return array
     * @throws LogicException
     * 校验和设置包材
     */
    public function setPackageType(array $row, int $rowIndex): array
    {
        if (!isset($row['package_type'])) {
            throw new LogicException("Line: $rowIndex 是否添加包材必填");
        }
        if (!in_array($row['package_type'], ['仓库自选包材', '添加塑料袋', '添加气泡袋', '添加纸箱', '不添加包材'])) {
            throw new LogicException("Line: $rowIndex 是否添加包材填写错误");
        }

        $row['is_package'] = true;
        if ($row['package_type'] == "仓库自选包材") {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_CUSTOM;
        } elseif ($row['package_type'] == "添加塑料袋") {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_PLASTIC;
        } elseif ($row['package_type'] == "添加气泡袋") {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        } elseif ($row['package_type'] == "添加纸箱") {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BOX;
        } elseif ($row['package_type'] == "不添加包材") {
            $row['package_type'] = null;
            $row['is_package'] = false;
        }
        return $row;
    }
    /**
     * User: Yan
     * DateTime: 2024/9/27
     * @param Collection $collection
     * @return Collection
     */
    public function structureData(Collection $collection): Collection
    {
        $ordersData = [];
        foreach ($collection as $k => $v) {
            $v = $v->toArray();
            if ($v['street1']) {
                $v = $this->setPackageType($v, $k + 2);
                $v['identifier'] = (int)$k + 2;
                $ordersData[] = $v;
            }
            if ($v['SKU']) {
                $ordersData[\array_key_last($ordersData)]['commodities'][] = [
                    'SKU'    => $v['SKU'],
                    'count'  => $v['count'],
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
            /** @var User|null $user */
            $user = \Auth::user();
            $makeData = $this->excelReader::makeNew(
                $arrOrderNo,
                $user,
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
