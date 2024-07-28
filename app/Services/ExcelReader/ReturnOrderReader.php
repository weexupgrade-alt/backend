<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Warehouse;
use App\ReturnOrder;
use App\ShippingChannel;
use App\Exceptions\LogicException;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class ReturnOrderReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $rowsCount = 0;

    public function __construct()
    {
        //  物流渠道
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '仓库代码' => 'warehouse_id',
                '产品SKU' => 'SKU',
                '数量' => 'count',
                '发货地址1' => 'street1',
                '发货地址2' => 'street2',
                '发货地址3' => 'street3',
                '发货邮编' => 'postal_code',
                '发货人名称' => 'contact_name',
                '发货国家代码' => 'country',
                '发货省州' => 'state',
                '发货城市' => 'city',
                '联系电话' => 'phone',
                '物流渠道' => 'shippingChannelKey',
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
        return ReturnOrder::class;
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
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        $shippingChannelKey = $row['shippingChannelKey'];

        if (!in_array($shippingChannelKey, ['USPS_PM', 'USPS_FC_PACKAGE', 'PAC_SS'])) {
            throw new LogicException("Line: $rowIndex 不允许的退件物流渠道, 请检查后重新上传");
        }

        $modelName = $this->newOrder();
        $this->order = new $modelName();
        $this->order->user_id = \Auth::user()->id;
        $this->order->shipping_channel_key = $shippingChannelKey;
        $this->order->save();

        $this->order->shipFrom()->create([
            'street1' => $row['street1'],
            'street2' => $row['street2'] ?? null,
            'street3' => $row['street3'] ?? null,
            'country' => $row['country'],
            'postal_code' => $row['postal_code'],
            'state' => $row['state'],
            'city' => $row['city'],
            'phone' => $row['phone'] ?? null,
            'contact_name' => $row['contact_name'],
        ]);

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('SKU', $row['SKU'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (is_null($commodity)) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的数量无效, 请检查后重新上传");
        }

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => $itemCount
        ]);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
