<?php

namespace App\Services\ExcelReader;

use App\Exceptions\LogicException;
use Illuminate\Support\Collection;
use App\Models\TruckOutboundOrder;
use Maatwebsite\Excel\Events\BeforeSheet;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class TruckInboundOrderReader extends DefaultValueBinder implements ToCollection, WithHeadingRow, WithCustomValueBinder, WithEvents, WithValidation, SkipsEmptyRows
{
    private $sheetData = [];
    private $container_number = '';
    private $zipto_warehouse = '';
    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '外箱唛*' => 'shipping_mark',
                '至美通入库单号' => 'zipto_ref',
                '亚马逊仓库代码' => 'warehouse_code',
                'SHIPMENT ID' => 'shipment_id',
                'REF ID' => 'amazon_ref',
                '箱数*' => 'count',
                '体积*' => 'volume',
                '重量*' => 'actual_weight',
                '国家*' => 'country',
                '省份/州*' => 'state',
                '城市*' => 'city',
                '地址1*' => 'street1',
                '地址2' => 'street2',
                '邮编*' => 'postal_code',
                '联系电话' => 'phone',
                '联系邮箱'=> 'email',
                '是否自提(是/否)*' => 'is_custom',
                '派送方式(卡派/快递/海柜直送/暂存/其他)*' => 'outbound_type',
                '快递单号' => 'express_ref',
                '备注' => 'remark'
            ];
            return $map[$value] ?? null;
        });
    }
    public function headingRow(): int
    {
        return 4;
    }
    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }
    public function collection(Collection $collection)
    {
        foreach ($collection->toArray() as $item) {
            $item['outbound_dest'] = $this->outboundDestMap($item);
            $item['outbound_type'] = $this->outhboundTypeMap($item['outbound_type']);
            $item['is_custom'] = $this->isCustomMap($item['is_custom']);
            $item['warehouse_code'] = strtoupper($item['warehouse_code']);
            $this->logicValidation($item);
            $this->sheetData[] = $item;
        }
    }
    public function rules(): array
    {
        return [
            'shipping_mark' => 'required|alpha_num',
            'zipto_ref' => 'nullable|alpha_num',
            'warehouse_code' => 'nullable|alpha_num|min:4|max:4',
            'shipment_id' => 'nullable|alpha_num',
            'amazon_ref' => 'nullable|alpha_num',
            'count' => 'required|numeric|gt:0',
            'volume' => 'required|numeric|gt:0',
            'actual_weight' => 'required|numeric|gt:0',
            'country' => 'nullable|string',
            'state' => 'nullable|string',
            'city' => 'nullable|string',
            'street1' => 'nullable|string',
            'street2' => 'nullable|string',
            'postal_code' => 'nullable|numeric',
            'phone' => 'nullable|numeric|string',
            'email' => 'nullable|email',
            'is_custom' => 'required|string|in:是,否',
            'outbound_type' => 'required|string|in:卡派,快递,海柜直送,暂存,其他',
            'express_ref' => 'nullable|string',
            'remark' => 'nullable|string',
        ];
    }
    public function isEmptyWhen(array $row): bool
    {
        return empty($row['count']);
    }
    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                // 获取仓库代码和柜号
                $h3_val = $event->sheet->getCell('H3')->getValue();
                if (!ctype_alnum($h3_val) || strlen($h3_val) !== 3) {
                    throw new LogicException("入库仓库代码填写不正确");
                }
                $this->zipto_warehouse = strtoupper($h3_val);
                $k3_val = $event->sheet->getCell('K3')->getValue();
                if (!ctype_alnum($k3_val)) {
                    throw new LogicException("柜号填写不正确");
                }
                $this->container_number = strtoupper($k3_val);
            },
        ];
    }
    private function outhboundTypeMap(string $key): string
    {
        $map = [
            '卡派' => TruckOutboundOrder::TYPE_TRUCK,
            '快递' => TruckOutboundOrder::TYPE_EXPRESS,
            '海柜直送' => TruckOutboundOrder::TYPE_SHIP,
            '暂存' => TruckOutboundOrder::TYPE_HOLD,
            '其他' => TruckOutboundOrder::TYPE_OTHER,
        ];
        return $map[$key];
    }
    private function isCustomMap(string $key): bool
    {
        // 上面的 Validation rules 中校验了传入的key 只能为 “是” 或 “否”
        return $key === '是';
    }
    private function outboundDestMap(array $data): string
    {
        if (!empty($data['amazon_ref']) || !empty($data['warehouse_code'])) {
            return TruckOutboundOrder::DEST_AMAZON;
        }
        if (!empty($data['zipto_ref'])) {
            return TruckOutboundOrder::DEST_ZIPTO;
        }
        return TruckOutboundOrder::DEST_PRIVATE;
    }
    private function logicValidation(array $data): void
    {
        if ($data['is_custom'] === false && $data['outbound_dest'] === TruckOutboundOrder::DEST_PRIVATE) {
            $vali = validator($data, [
                'country' => 'required',
                'state' => 'required',
                'city' => 'required',
                'street1' => 'required',
                'postal_code' => 'required',
            ], [
                '*.required' => "外箱唛：{$data['shipping_mark']}，非自提且配送至私人地址时，收货地址详情必须填写",
            ]);
            if ($vali->fails()) {
                throw new LogicException($vali->errors()->first());
            }
        }
        if ($data['outbound_dest'] === TruckOutboundOrder::DEST_AMAZON
            && (empty($data['warehouse_code']) || empty($data['amazon_ref']))
        ) {
            throw new LogicException("外箱唛：{$data['shipping_mark']}，配送至亚马逊时，亚马逊仓库代码和REF ID必须填写");
        }
    }
    public function getSheetData(): array
    {
        return $this->sheetData;
    }
    public function getZiptoWarehouse(): string
    {
        return $this->zipto_warehouse;
    }
    public function getContainerNumber(): string
    {
        return $this->container_number;
    }
}
