<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderBillToThirdExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\ShippingChannel;
use App\OrderAddress;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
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

class BulkOutboundOrderBillToThirdReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $delivery = null;
    private $box = null;
    private $commodity = [];
    private $rowsCount = 0;
    private $map = [
        '参考号1' => 'reference_1',
        '参考号2' => 'reference_2',
        '仓库代码' => 'warehouse_id',
        '收件姓名' => 'shipto|contact_man',
        '收件电话' => 'shipto|phone',
        '收件邮箱' => 'shipto|email',
        '收件地址1' => 'shipto|street1',
        '收件地址2' => 'shipto|street2',
        '收件城市' => 'shipto|city',
        '收件州' => 'shipto|state',
        '收件国家' => 'shipto|country',
        '收件邮编' => 'shipto|postal_code',
        '是否添加包材' => 'package_type',
        '产品条码' => 'barCode',
        '数量' => 'count',
        '渠道' => 'shipping_channel_key',
        '三方账号' => 'bill_third_party_account',
        '三方账号邮编' => 'bill_third_party_postal_code',
        '发件姓名' => 'shipfrom|contact_man',
        '发件电话' => 'shipfrom|phone',
    ];
    private $userId;
    private $excelReader;
    private $dataRedis;

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = BulkOutboundOrderBillToThirdExcelReader::class;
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
        if ($rowIndex == 2 && empty($row['shipto|street1'])) {
            throw new LogicException("Line: $rowIndex 必须填写收货地址1");
        }
        if (!empty($row['shipto|street1'])) {
            ++$this->rowsCount;

            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }

            if (empty($row['shipping_channel_key'])) {
                throw new LogicException(__("exceptions.shipping-channel-required"));
            } else {
                if (!in_array($row['shipping_channel_key'], BulkOutboundOrderDelivery::supportShippingChannels())) {
                    throw new LogicException('Unknown shipping channel key.');
                }
            }
            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->is_transport = false;
            $this->order->user_id = $user->id;
            $this->order->order_type = BulkoutboundOrder::TYPE_BILL_TO_THIRD;

            $this->order->setBillThirdPartyInOrder([
                'bill_third_party_account' => $row['bill_third_party_account'],
                'bill_third_party_postal_code' => $row['bill_third_party_postal_code'],
            ]);

//            $this->order->save();
            // 美国邮编必须为纯数字
            if ($row['shipto|country'] == 'US' && !empty($row['shipto|postal_code'])) {
                $postalCode = $row['shipto|postal_code'];
                $regex = preg_match_all('/\d+/', $postalCode, $match);
                if ($regex === 0 || $regex === false || $postalCode != implode('', $match[0])) {
                    throw new LogicException("Postal code in US must be number.");
                }
            }
            // 每次创建新订单， 清空订单商品数据
            $this->commodity = [];
            // 检查包材
            $this->setPackageType($row, $rowIndex);
        }

        if (!$this->hasItems()) {
            return;
        }
        // 查看下如果没有之前处理的数据，那么说明没有创建订单
        if (empty($this->order)) {
            throw new LogicException("Line: $rowIndex 行之前并未创建订单, 请检查后重新上传");
        }

        if (empty($row['barCode'])) {
            throw new LogicException("Line: $rowIndex 产品条码必填");
        }

        // 查看当前单商品是否上传重复
        if (in_array($row['barCode'], $this->commodity)) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品重复上传, 请检查后重新上传");
        }
        $this->commodity[] = $row['barCode'];

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', $user->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
        }
    }

    // 创建箱子
    private function createBoxes($delivery, $row, $rowIndex)
    {
        $newBox = new BulkOutboundOrderDeliveryBox();
        $newBox->type = 'box';
        $newBox->package_type = $this->setPackageType($row, $rowIndex);

        $delivery->boxes()->save($newBox);

        return $newBox;
    }

    private function createDelivery($row)
    {
        $deliveryData = [
            'shipping_channel_key' => $row['shipping_channel_key'],
            'ship_from' => [
                "contact_name" => $row['shipfrom|contact_man'],
                "phone" => $row['shipfrom|phone'],
            ],
            'reference_1' => $row['reference_1'],
            'reference_2' => $row['reference_2'],
        ];
        $delivery = new BulkOutboundOrderDelivery($deliveryData);
        $this->order->deliveries()->save($delivery);

        $addressData = [
            'street1' => $row['shipto|street1'],
            'street2' => $row['shipto|street2'] ?: null,
            'country' => $row['shipto|country'],
            'postal_code' => $row['shipto|postal_code'],
            'state' => $row['shipto|state'],
            'city' => $row['shipto|city'],
            'phone' => $row['shipto|phone'] ?: null,
            'contact_name' => $row['shipto|contact_man'],
        ];
        $deliveryAddress = new OrderAddress($addressData);
        $delivery->shipTo()->save($deliveryAddress);

        return $delivery;
    }

    private function addCommodity($delivery, $box, $row, $rowIndex, $userId)
    {
        /*if ($delivery->order->boxes->count() > 0) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」，一个订单只能上传一个箱子。");
        }*/
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', $userId)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
        }

        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        $delivery->items()->save($deliveryItem);


        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $row['count'];
        /** @psalm-suppress InvalidArgument */
        $box->items()->save($boxItem);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    /**
     * @param array $row
     * @param int $rowIndex
     * @throws LogicException
     * 校验和设置包材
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
     * DateTime: 2024/9/30
     * @param Collection $collection
     * @return Collection
     * 构造分组
     * @throws LogicException
     */
    public function structureData(Collection $collection): Collection
    {
        $ordersData = [];
        foreach ($collection as $k => $v) {
            $v = $v->toArray();
            if ($v['shipto|street1']) {
                $v['identifier'] = (int)$k + 2;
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

    /**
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

            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->is_transport = false;
            $this->order->user_id = $userId;
            $this->order->order_type = BulkoutboundOrder::TYPE_BILL_TO_THIRD;
            $this->order->setBillThirdPartyInOrder([
                'bill_third_party_account'     => $row['bill_third_party_account'],
                'bill_third_party_postal_code' => $row['bill_third_party_postal_code'],
            ]);

            $this->order->save();

            $this->delivery = $this->createDelivery($row);
            // 创建箱子
            $this->box = $this->createBoxes($this->delivery, $row, $data['identifier']);
            // 每次创建新订单， 清空订单商品数据
            $this->commodity = [];

            foreach ($data['commodities'] as $commodity) {
                $this->commodity[] = $commodity['barCode'];
                $this->addCommodity($this->delivery, $this->box, $commodity, $data['identifier'], $userId);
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
