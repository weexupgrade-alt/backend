<?php

namespace App\Services\ExcelReader;

use App\Helper;
use App\OutboundOrder;
use App\Warehouse;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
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

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'tracking_no',
                '产品条码' => 'barCode',
                '数量' => 'count',
                '仓库代码' => 'warehouse_id',
                '是否添加包材' => 'package_type',
                '参考号' => 'reference_1',
            ];
            return $map[$value] ?? null;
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
        return BulkCommodity::query();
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
            $this->order->save();

            $this->delivery = new BulkOutboundOrderDelivery([
                'reference_1' => $row['reference_1']
            ]);
            $this->order->deliveries()->save($this->delivery);
            $this->box = new BulkOutboundOrderDeliveryBox();
            $this->box->type = 'box';
            $this->box->tracking_no = Helper::removeBlank($row['tracking_no']);
            $this->box->package_type = $this->setPackageType($row, $rowIndex);

            $this->delivery->boxes()->save($this->box);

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

        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        /** @psalm-suppress InvalidArgument */
        $this->delivery->items()->save($deliveryItem);

        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $row['count'];
        /** @psalm-suppress InvalidArgument */
        $this->box->items()->save($boxItem);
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
}
