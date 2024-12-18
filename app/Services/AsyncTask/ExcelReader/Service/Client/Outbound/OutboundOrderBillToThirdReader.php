<?php

namespace App\Services\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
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

class OutboundOrderBillToThirdReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $delivery = null;
    private $box = null;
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
        return OutboundOrderBillToThirdExcelReader::class;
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

    /**
     * @throws Exception
     * @throws LogicException
     * @throws \Throwable
     * 异步回调插入数据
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
            if (empty($row['shipping_channel_key'])) {
                throw new LogicException(__("exceptions.shipping-channel-required"));
            } else {
                if (!in_array($row['shipping_channel_key'], OutboundOrderDelivery::supportShippingChannels())) {
                    throw new LogicException('Unknown shipping channel key.');
                }
            }
            $modelName = $this->newOrder();
            $this->order = new $modelName();
            if (!Warehouse::byCode($row['warehouse_id'])) {
                throw new LogicException("仓库代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
            }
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
    /**
     * @throws LogicException
     * 创建箱子
     */
    private function createBoxes($delivery, $row, $rowIndex)
    {
        $newBox = new OutboundOrderDeliveryBox();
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
        $delivery = new OutboundOrderDelivery($deliveryData);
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

    /**
     * User: Yan
     * DateTime: 2024/12/16
     * @param $delivery
     * @param $box
     * @param $row
     * @param $rowIndex
     * @param $userId
     * @return void
     * @throws LogicException
     * 添加商品
     */
    private function addCommodity($delivery, $box, $row, $rowIndex, $userId)
    {
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', $userId)
            ->first();
        if (!$commodity) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }
        $deliveryItem = new OutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        $delivery->items()->save($deliveryItem);


        $boxItem = new OutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $row['count'];
        /** @psalm-suppress InvalidArgument */
        $box->items()->save($boxItem);
    }


    /**
     * @param array $row
     * @return string|null
     * 包材设置
     */
    public function setPackageType(array $row)
    {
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
}
