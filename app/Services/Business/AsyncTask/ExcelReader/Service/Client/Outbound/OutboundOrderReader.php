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

    private array $map;

    public function __construct()
    {
        $this->orderType = 'outbound_order';
        $this->map = [
            (string)__('outbound-orders.ref_no') => 'ref_no',
            (string)__('outbound-orders.warehouse_id') => 'warehouse_id',
            (string)__('outbound-orders.SKU') => 'SKU',
            (string)__('outbound-orders.count') => 'count',
            (string)__('outbound-orders.shop_name') => 'shop_name',
            (string)__('outbound-orders.postal_code') => 'postal_code',
            (string)__('outbound-orders.street1') => 'street1',
            (string)__('outbound-orders.street2') => 'street2',
            (string)__('outbound-orders.street3') => 'street3',
            (string)__('outbound-orders.contact_name') => 'contact_name',
            (string)__('outbound-orders.country-im') => 'country',
            (string)__('outbound-orders.state-im') => 'state',
            (string)__('outbound-orders.city-im') => 'city',
            (string)__('outbound-orders.phone') => 'phone',
            (string)__('outbound-orders.package_type') => 'package_type',
            (string)__('outbound-orders.shipping_channel_key') => 'shipping_channel_key',
            (string)__('outbound-orders.is_sigcon') => 'is_sigcon',
        ];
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
                //'warehouse-not-found' => '仓库代码为「:warehouse_id」的仓库不存在, 请检查后重新上传',
                throw new LogicException(__('outbound-orders.warehouse-not-found', ['warehouse_id' => $row['warehouse_id']]));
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
                    if (isset($row['is_sigcon']) && $row['is_sigcon'] == __('async.Yes')) {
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
                //'order-save-failed' => '订单保存失败, 请检查后重新上传',
                throw new Exception(__('outbound-orders.order-save-failed'));
            }
            foreach ($data['commodities'] as $row) {
                $commodity = $this->commodityQuery()
                    ->withoutDisabled()
                    ->where('SKU', $row['SKU'])
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    ////'sku-not-found' => 'SKU为「:sku」的产品不存在, 请检查后重新上传',
                    throw new LogicException(__('outbound-orders.sku-not-found', ['sku' => $row['SKU']]));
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
            throw new LogicException(__('outbound-orders.package_type-string', ['rowIndex' => $rowIndex]));
        }

        if (
            !in_array($row['package_type'], [
            __('outbound-orders.warehouse-self-selected-packaging-material'),
            __('outbound-orders.add-plastic-bag'),
            __('outbound-orders.add-bubble-bag'),
            __('outbound-orders.add-carton'),
            __('outbound-orders.not-add-packaging-material'),
            ])
        ) {
            //'package_type-in' => 'Line: :rowIndex The packaging material is filled in incorrectly',
            throw new LogicException(__('outbound-orders.package_type-in', ['rowIndex' => $rowIndex]));
        }

        $row['is_package'] = true;
        if ($row['package_type'] == __('outbound-orders.warehouse-self-selected-packaging-material')) {
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_CUSTOM;
        } elseif ($row['package_type'] == __('outbound-orders.add-plastic-bag')) {//添加塑料袋
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_PLASTIC;
        } elseif ($row['package_type'] == __('outbound-orders.add-bubble-bag')) {//添加气泡袋
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        } elseif ($row['package_type'] == __('outbound-orders.add-carton')) {//添加纸箱
            $row['package_type'] = OutboundOrder::PACKAGE_TYPE_BOX;
        } elseif ($row['package_type'] == __('outbound-orders.not-add-packaging-material')) {//不添加包材
            $row['package_type'] = null;
            $row['is_package'] = false;
        }
        return $row;
    }
}
