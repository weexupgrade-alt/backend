<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Warehouse;
use App\OutboundOrder;
use App\ShippingChannel;
use App\Exceptions\LogicException;
use App\Models\WarehouseBindChannel;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class OutboundOrderReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $rowsCount = 0;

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
        'SKU信息' => 'sku_info',
        '是否需要签名' => 'is_sigcon',
    ];

    public function __construct()
    {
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
        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        $userId = \Auth::user()->id;
        $warehouseId = \Auth::user()->default_warehouse;
        if (!empty($row['street1'])) {
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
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
                    !WarehouseBindChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'), true)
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
            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;

            $modelName = $this->newOrder();
            $this->order = new $modelName($row);
            $this->order->save();

            $this->order->shipTo()->create([
                'street1' => $row['street1'],
                'street2' => $row['street2'] ?: null,
                'street3' => $row['street3'] ?: null,
                'country' => $row['country'],
                'postal_code' => $row['postal_code'],
                'state' => $row['state'],
                'city' => $row['city'],
                'phone' => $row['phone'] ?: null,
                'contact_name' => $row['contact_name'],
            ]);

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

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('SKU', $row['SKU'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的数量无效, 请检查后重新上传");
        }

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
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
}
