<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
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

class OutboundOrderBillToThirdReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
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
            if (empty($row['shipping_channel_key'])) {
                throw new LogicException(Helper::trans("exceptions.shipping-channel-required"));
            } else {
                if (!in_array($row['shipping_channel_key'], OutboundOrder::supportShippingChannels())) {
                    throw new LogicException(Helper::trans('outbound-order-bill-to-third-reader.set-row.unknown-shipping-channel'));
                }
            }
            $modelName = $this->newOrder();
            $this->order = new $modelName();
            if (!Warehouse::byCode($row['warehouse_id'])) {
                throw new LogicException(Helper::trans('outbound-order-bill-to-third-reader.set-row.warehouse-not-exist', [
                    'warehouse_id' => $row['warehouse_id']
                ]));
            }
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->is_transport = false;
            $this->order->user_id = $userId;
            $this->order->order_type = BulkoutboundOrder::TYPE_BILL_TO_THIRD;
            $this->order->shipping_channel_key = $row['shipping_channel_key'];
            $this->order->reference_1 = $row['reference_1'];
            $this->order->reference_2 = $row['reference_2'];

            $this->order->setBillThirdPartyInOrder([
                'bill_third_party_account'     => $row['bill_third_party_account'],
                'bill_third_party_postal_code' => $row['bill_third_party_postal_code'],
            ]);
            $this->order->package_type = $this->setPackageType($row);

            $this->order->save();

            $this->createAddress($row);

            // 每次创建新订单， 清空订单商品数据
            foreach ($data['commodities'] as $commodity) {
                $this->addCommodity($this->order, $commodity, $data['identifier'], $userId);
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

    private function createAddress($row)
    {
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
        $address = new OrderAddress($addressData);
        $this->order->shipTo()->save($address);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/16
     * @param $order
     * @param $row
     * @param $rowIndex
     * @param $userId
     * @return void
     * @throws LogicException
     * 添加商品
     */
    private function addCommodity($order, $row, $rowIndex, $userId)
    {
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', $userId)
            ->first();
        if (!$commodity) {
            throw new LogicException(Helper::trans('outbound-order-bill-to-third-reader.add-commodity.commodity-not-exist', [
                'row_index' => $rowIndex,
                'bar_code' => $row['barCode']
            ]));
        }
        $orderItem = new OrderItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        $order->items()->save($orderItem);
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
