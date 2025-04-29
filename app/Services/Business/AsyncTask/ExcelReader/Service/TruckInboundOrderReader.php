<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\TruckOutboundOrder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Events\BeforeSheet;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class TruckInboundOrderReader extends DefaultValueBinder implements WithColumnLimit, ToCollection, WithHeadingRow, WithCustomValueBinder, WithEvents, WithValidation, SkipsEmptyRows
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
                '联系邮箱' => 'email',
                '是否自提(是/否)*' => 'is_custom',
                '派送方式(卡派/快递/暂存)*' => 'outbound_type',
                '快递单号' => 'tracking_number',
                '备注' => 'remark'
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
            'shipment_id' => 'nullable|alpha_num|max:12',
            'amazon_ref' => 'nullable|alpha_num|max:8',
            'count' => 'required|numeric|gt:0',
            'volume' => 'required|numeric|gt:0',
            'actual_weight' => 'required|numeric|gt:0',
            'country' => 'nullable|string|max:2',
            'state' => 'nullable|string|max:2',
            'city' => 'nullable|string|max:30',
            'street1' => 'nullable|string|max:255',
            'street2' => 'nullable|string|max:255',
            'postal_code' => 'nullable|alpha_num|between:5,10',
            'phone' => 'nullable|regex:/.*/|max:15',
            'email' => 'nullable|email',
            'is_custom' => 'required|string|in:是,否',
            'outbound_type' => 'required|string|in:卡派,快递,暂存',
            'tracking_number' => 'nullable|string|max:1024',
            'remark' => 'nullable|string|max:1024',
        ];
    }

    public function customValidationMessages(): array
    {
        return [
            'count.gt' => '箱数必须是数字且大于0',
            'volume.gt' => '体积必须是数字且大于0',
            'actual_weight.gt' => '重量必须是数字且大于0',
        ];
    }

    public function isEmptyWhen(array $row): bool
    {
        return (empty($row['shipping_mark']) || starts_with($row['shipping_mark'], '#')) && empty($row['count']);
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event) {
                // 获取仓库代码和柜号
                $h3_val = $event->sheet->getCell('H3')->getValue();
                if (!ctype_alnum($h3_val) || strlen($h3_val) !== 3) {
                    throw new LogicException(Helper::trans('truck-inbound-order-reader.register-events.warehouse-code-invalid'));
                }
                $this->zipto_warehouse = strtoupper($h3_val);
                $k3_val = $event->sheet->getCell('K3')->getValue();
                if (!preg_match("/^[a-zA-Z]{4}\d{7}$/", $k3_val)) {
                    throw new LogicException(Helper::trans('truck-inbound-order-reader.register-events.container-number-invalid'));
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
            '暂存' => TruckOutboundOrder::TYPE_HOLD,
        ];
        return $map[$key];
    }

    private function isCustomMap(string $key): bool
    {
        // 上面的 Validation rules 中校验了传入的key 只能为 “是” 或 “否”
        return $key === '是';
    }

    private function logicValidation(array $data): void
    {
        if (empty($data['zipto_ref'])) {
            $vali = validator($data, [
                'country' => 'required',
                'state' => 'required',
                'city' => 'required',
                'street1' => 'required',
                'postal_code' => 'required',
            ], [
                'country.required' => "外箱唛：{$data['shipping_mark']}，收货国家代码必须填写",
                'country.state' => "外箱唛：{$data['shipping_mark']}，收货州代码必须填写",
                'country.city' => "外箱唛：{$data['shipping_mark']}，收货城市必须填写",
                'country.steet1' => "外箱唛：{$data['shipping_mark']}，收货地址必须填写",
                'country.postal_code' => "外箱唛：{$data['shipping_mark']}，收货邮编必须填写",
            ]);
            if ($vali->fails()) {
                throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $vali->errors()->first()]));
            }
            if (empty($data['email']) && empty($data['phone'])) {
                throw new LogicException(Helper::trans('truck-inbound-order-reader.logic-validation.contact-required', [
                    'shipping-mark' => $data['shipping_mark']
                ]));
            }
        }
        $is_amazon = !empty($data['amazon_ref']) || !empty($data['warehouse_code']) || !empty($data['shipment_id']);
        if ($is_amazon && empty($data['warehouse_code'])) {
            throw new LogicException(Helper::trans('truck-inbound-order-reader.logic-validation.amazon-warehouse-required', [
                'shipping-mark' => $data['shipping_mark']
            ]));
        }
        if ($is_amazon && empty($data['shipment_id'])) {
            throw new LogicException(Helper::trans('truck-inbound-order-reader.logic-validation.amazon-shipment-id-required', [
                'shipping-mark' => $data['shipping_mark']
            ]));
        }
        if ($is_amazon && empty($data['amazon_ref'])) {
            throw new LogicException(Helper::trans('truck-inbound-order-reader.logic-validation.amazon-ref-id-required', [
                'shipping-mark' => $data['shipping_mark']
            ]));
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
