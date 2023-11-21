<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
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
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class BulkOutboundOrderCustomerLabelReader extends DefaultValueBinder implements OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $rowsCount = 0;

    private $sameOrderList = [];

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'tracking_no',
                '产品条码' => 'barCode',
                '数量' => 'count',
                '仓库代码' => 'warehouse_id',
                '参考号' => 'reference_1',
            ];
            return $map[$value] ?? null;
        });
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }

    /**
     * 验证商品相关信息是否正确 返回商品数据
     * @param string $barCode 商品条码
     * @param integer $count 商品数量
     * @param integer $rowIndex 当前处理行数
     * @return Commodity
     * @throws LogicException
     */
    public function validateCommodityAndReturn($barCode, $count, $rowIndex)
    {
        $commodity = $this->commodityQuery()
            ->where('barCode', $barCode)
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex 条码为「" . $barCode . "」的产品不存在, 请检查后重新上传");
        }
        if ($commodity->state !== 'enabled') {
            throw new LogicException("Line: $rowIndex 条码为「" . $barCode . "」的产品已禁用, 请检查后重新上传");
        }

        if ($count < 1) {
            throw new LogicException("Line: $rowIndex 条码为「" . $barCode . "」的数量无效, 请检查后重新上传");
        }

        return $commodity;
    }

    /**
     * 保存商品数据到箱子和delivery里面
     * @return void
     */
    public function saveCommodityToBox($box, $delivery, $commodity, $count)
    {
        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $count,
        ]);
        /** @psalm-suppress InvalidArgument */
        $delivery->items()->save($deliveryItem);

        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $count;
        /** @psalm-suppress InvalidArgument */
        $box->items()->save($boxItem);
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        // 这里多行记录可能是同一个订单，所以废除之前计数的功能
//        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray();

        Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        // 拿取导入的基本属性
        $warehouseId = $row['warehouse_id'];
        $reference1 = $row['reference_1'];
        $barCode = $row['barCode'];
        $count = intval($row['count']);
        $trackingNo = $row['tracking_no'];

        // 验证商品信息是否正确， 并且拿取商品数据
        $commodity = $this->validateCommodityAndReturn($barCode, $count, $rowIndex);

        // 如果 tracking_no，warehouse_id， reference_1 三者一致则认为是一个订单
        $tempRow = $row;
        unset($tempRow['barCode'], $tempRow['count']);
        $tempRow = array_sort($tempRow);
        $orderInfoMd5 = md5(implode(',', $tempRow));
        // 查看此订单本次是否存在
        if (in_array($orderInfoMd5, array_keys($this->sameOrderList))) {
            $sameOrder = $this->sameOrderList[$orderInfoMd5];
            // 如果数据相同，那么说明本订单在本次导入的时候已经创建过来， 那么本次只需将商品信息添加进去即可
            // 那么进行一次查看， 查看是否已经存储过此商品了
            if (in_array($barCode, $sameOrder['commodity_barcode_list'])) {
                // 那么一个箱子里面的商品分为多次上传这种情况是不允许出现的，
                throw new LogicException('运单号：' . $trackingNo . '；相同运单号的相同商品请不要写在多行');
            }
            $deliveryId = $sameOrder['delivery_id'];
            $boxId = $sameOrder['box_id'];
            $delivery = BulkOutboundOrderDelivery::query()->where('id', $deliveryId)->first();
            $box = BulkOutboundOrderDeliveryBox::query()->where('id', $boxId)->first();

            // 保存商品相关信息到订单内
            $this->saveCommodityToBox($box, $delivery, $commodity, $count);

            // 更新已经存在订单的商品数据
            $this->sameOrderList[$orderInfoMd5]['commodity_barcode_list'][] = $barCode;
            return;
        }

        // 以下逻辑为订单首次创建，那么进行创建订单相关数据的流程
        $modelName = $this->newOrder();
        $order = new $modelName();
        if (strlen($warehouseId) < 1) {
            throw new LogicException("Line: $rowIndex 仓库代码不能为空, 请检查后重新上传");
        }
        $warehouse = Warehouse::byCode($warehouseId);
        if (!$warehouse) {
            throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
        }
        $order->warehouse_id = $warehouse->id;
        $order->user_id = \Auth::user()->id;
        $order->type = BulkOutboundOrder::TYPE_CUSTOMER_LABEL;
        $order->save();

        $delivery = new BulkOutboundOrderDelivery([
            'reference_1' => $reference1,
        ]);
        $order->deliveries()->save($delivery);

        if (empty($trackingNo)) {
            throw new LogicException("Line: $rowIndex 运单号不能为空, 请检查后重新上传");
        }
        $box = new BulkOutboundOrderDeliveryBox();
        $box->type = 'box';
        $box->tracking_no = Helper::removeBlank($trackingNo);
        $delivery->boxes()->save($box);

        // 处理商品保存相关逻辑
        $this->saveCommodityToBox($box, $delivery, $commodity, $count);

        // 记录数据
        $this->sameOrderList[$orderInfoMd5] = [
            'commodity_barcode_list' => [$barCode],
            'box_id' => $box->id,
            'delivery_id' => $delivery->id,
        ];
    }

    public function getRowCount(): int
    {
        return count($this->sameOrderList);
//        return $this->rowsCount;
    }
}
