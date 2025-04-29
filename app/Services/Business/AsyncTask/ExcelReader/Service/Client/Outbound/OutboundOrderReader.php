<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\ShippingChannel;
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

class OutboundOrderReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private string $orderType;

    private array $map = [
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

    public function __construct()
    {
        $this->orderType = 'outbound_order';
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
        return OutboundOrdersExcelReader::class;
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

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    /**
     * @throws LogicException
     */
    public function onRow(Row $row)
    {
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
            $warehouse = Warehouse::byCode($row['warehouse_id']);
            if (!$warehouse) {
                throw new LogicException(Helper::trans("outbound-order-reader.set-row.warehouse-not-exist", ['code' => $row['warehouse_id']]));
            }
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
                if (
                    !$shippingChannel ||
                    !WarehouseShippingChannel::checkWarehouseBindChannelValid(
                        $row['warehouse_id'],
                        $shippingChannel->getAttribute('key'),
                        true
                    )
                ) {
                    throw new LogicException(Helper::trans("exceptions.invalid-shipping-channel", ['key' => $data['identifier']]));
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
                if (!$commodity) {
                    throw new LogicException(Helper::trans("outbound-order-reader.set-row.sku-not-exist", ['sku' => $row['SKU']]));
                }

                $this->order->items()->create([
                    'commodity_id' => $commodity->id,
                    'count'        => $row['count']
                ]);
            }

            if (isset($shippingChannel)) {
                $shippingChannel->verifyOrderShippingLimits($this->order);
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
            throw new LogicException(Helper::trans("outbound-order-reader.set-package-type.package-type-required", ['line' => $rowIndex]));
        }
        if (!in_array($row['package_type'], ['仓库自选包材', '添加塑料袋', '添加气泡袋', '添加纸箱', '不添加包材'])) {
            throw new LogicException(Helper::trans("outbound-order-reader.set-package-type.package-type-invalid", ['line' => $rowIndex]));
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
}
