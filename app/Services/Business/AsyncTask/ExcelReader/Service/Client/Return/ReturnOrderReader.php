<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class ReturnOrderReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private array $map = [
        '仓库代码'     => 'warehouse_id',
        '产品SKU'      => 'SKU',
        '数量'         => 'count',
        '发货地址1'    => 'street1',
        '发货地址2'    => 'street2',
        '发货地址3'    => 'street3',
        '发货邮编'     => 'postal_code',
        '发货人名称'   => 'contact_name',
        '发货国家代码' => 'country',
        '发货省州'     => 'state',
        '发货城市'     => 'city',
        '联系电话'     => 'phone',
        '物流渠道'     => 'shippingChannelKey',
    ];

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function header(): array
    {
        return $this->map;
    }

    /**
     * User: Yan
     * @return array
     * 字段验证
     */
    public function rules(int $userId): array
    {
        $rules['SKU'] = Rule::exists('commodities', 'SKU')->where('user_id', $userId);
        $rules['shippingChannelKey'] = Rule::in(['UPS_GRD', 'PAC_SS']);
        $rules['count'] = 'required|integer|min:1';
        $rules['warehouse_id'] = Rule::exists('warehouses', 'code');
        return $rules;
    }

    public function rulesMessages(): array
    {
        return [
            'SKU.exists'            => Helper::trans('return-order-reader.rules-messages.sku-not-exist'),
            'shippingChannelKey.in' => Helper::trans('return-order-reader.rules-messages.invalid-shipping-channel'),
            'count.required'        => Helper::trans('return-order-reader.rules-messages.count-required'),
            'count.integer'         => Helper::trans('return-order-reader.rules-messages.invalid-count'),
            'count.min'             => Helper::trans('return-order-reader.rules-messages.min-count'),
            'warehouse_id.exists'   => Helper::trans('return-order-reader.rules-messages.warehouse-not-exist'),
        ];
    }

    public function onRow(Row $row)
    {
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

    /**
     * User: Yan
     * DateTime: 2024/8/23
     * @param array $data //回调insetRow的数据
     * @param int $userId //用户id
     * @param int $id //backendTask id
     * @return bool
     * @throws Exception
     * 异步导入插入数据库方法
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
            $validator = Validator::make($row, $this->rules($userId), $this->rulesMessages());

            if ($validator->fails()) {# 验证失败 回调异步服务 异步服务处理失败信息
                $error = '';
                foreach ($validator->errors()->all() as $e) {
                    $error .= $e . "; \n";
                }
                Helper::writeLog('async_excel_reader_log', $error);
                DB::rollBack();
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $error
                ]));
            }

            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->user_id = $userId;
            //检查仓库是否存在
            if (!Warehouse::byCode($row['warehouse_id'])) {
                throw new LogicException(Helper::trans('return-order-reader.set-row.warehouse-not-exist', [
                    'code' => $row['warehouse_id']
                ]));
            }
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->shipping_channel_key = $row['shippingChannelKey'];
            $this->order->save();

            $this->order->shipFrom()->create([
                'street1'      => $row['street1'],
                'street2'      => $row['street2'] ?? null,
                'street3'      => $row['street3'] ?? null,
                'country'      => $row['country'],
                'postal_code'  => $row['postal_code'],
                'state'        => $row['state'],
                'city'         => $row['city'],
                'phone'        => $row['phone'] ?? null,
                'contact_name' => $row['contact_name'],
            ]);

            $commodity = $this->commodityQuery()
                ->withoutDisabled()
                ->where('SKU', $row['SKU'])
                ->where('user_id', $userId)
                ->first();
            $itemCount = intval($row['count']);

            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count'        => $itemCount
            ]);
            if (isset($data['identifier'])) {
                $proJob = $service->processJob($data['identifier']);
                if ($proJob) {
                    DB::commit();
                    return true;
                }
            }
            DB::rollBack();
            return false;
        } catch (LogicException $e) {
            DB::rollBack();
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }

    protected function excelReaderClass(): string
    {
        return ReturnOrderExcelReader::class;# 返回异步服务类
    }
}
