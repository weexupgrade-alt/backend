<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\ReturnOrderExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\ShippingChannel;
use App\Warehouse;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class ReturnOrderReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $rowsCount = 0;
    private $userId;
    private $excelReader;
    private $dataRedis;
    private array $map = [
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
    public $supportChannelKeys = [];

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = ReturnOrderExcelReader::class;
        $this->dataRedis = new class {
            public Collection $list;
            public int $user_id;
            public int $id;
        };
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });

        $supportChannelKeys = [];
        ShippingChannel::all()
            ->map(function (ShippingChannel $channel) use (&$supportChannelKeys) {
                if ($channel->getAttribute('support_return_order', false)) {
                    $supportChannelKeys[] = $channel->getAttribute('key');
                }
            });

        $this->supportChannelKeys = $supportChannelKeys;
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

//        if (!in_array($shippingChannelKey, ['USPS_PM', 'USPS_FC_PACKAGE', 'PAC_SS'])) {
        // 去掉渠道显性判断 PAC_SS 13. 是否支持退件
        // 去掉渠道显性判断 UPS_GRD 13. 是否支持退件
        if (!in_array($shippingChannelKey, $this->supportChannelKeys)) {
            throw new LogicException("Line: $rowIndex 不允许的退件物流渠道, 请检查后重新上传");
        }

        $modelName = $this->newOrder();
        $this->order = new $modelName();
        $this->order->user_id = \Auth::user()->id;
        $this->order->shipping_channel_key = $shippingChannelKey;
//        $this->order->save();

//        $this->order->shipFrom()->create([
//            'street1' => $row['street1'],
//            'street2' => $row['street2'] ?? null,
//            'street3' => $row['street3'] ?? null,
//            'country' => $row['country'],
//            'postal_code' => $row['postal_code'],
//            'state' => $row['state'],
//            'city' => $row['city'],
//            'phone' => $row['phone'] ?? null,
//            'contact_name' => $row['contact_name'],
//        ]);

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
        if (!isset($row['street1'])) {
            throw new LogicException("Line: $rowIndex 发货地址1必填");
        }
        if (!isset($row['postal_code'])) {
            throw new LogicException("Line: $rowIndex 发货邮编必填");
        }
        if (!isset($row['contact_name'])) {
            throw new LogicException("Line: $rowIndex 发货人名称必填");
        }
        if (!isset($row['country'])) {
            throw new LogicException("Line: $rowIndex 发货国家代码必填");
        }
        if (!isset($row['state'])) {
            throw new LogicException("Line: $rowIndex 发货省州必填");
        }
        if (!isset($row['city'])) {
            throw new LogicException("Line: $rowIndex 发货城市必填");
        }
        if (!Warehouse::byCode($row['warehouse_id'])) {
            throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
        }
//        $this->order->items()->create([
//            'commodity_id' => $commodity->id,
//            'count' => $itemCount
//        ]);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    /**
     * User: Yan
     * DateTime: 2024/8/23
     * @param array $data
     * @param int $userId
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $data, int $userId, int $id): bool
    {
        try {
            DB::beginTransaction();
            $row = [];
            array_walk($data, function ($value, $key) use (&$row) {
                $indexes = array_values($this->map);
                if (in_array($key, $indexes)) {
                    $row[$key] = $value;
                }
            });
            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->user_id = $userId;
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->shipping_channel_key = $row['shippingChannelKey'];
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
                ->where('user_id', $userId)
                ->first();
            $itemCount = intval($row['count']);

            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count' => $itemCount
            ]);
            $service = BackendTaskService::makeFromExisted($id);
            $proJob = $service->processJob($data['identifier']);
            if ($proJob) {
                DB::commit();
                return true;
            }
            DB::rollBack();
            return false;
        } catch (LogicException $e) {
            DB::rollBack();
            throw new LogicException($e->getMessage());
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_writer_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }
    /**
     * User: Yan
     * DateTime: 2024/9/29
     * @param Collection $collection
     * @return Collection
     * 构造分组
     */
    public function structureData(Collection $collection): Collection
    {
        // 构造订单数据
        $ordersData = collect();
        foreach ($collection as $k => $v) {
            $v['identifier'] = (int)$k + 2;
            $ordersData->push($v);
        }
        return $ordersData;
    }
    /**
     * @throws Exception
     */
    public function getCollection($file): array
    {
        try {
            $sheetsReader = new MutipleSheetReader($this);
            Excel::import($sheetsReader, $file);
            $count = $this->getRowCount();
            $this->dataRedis->list = $this->structureData(Excel::toCollection($sheetsReader, $file)['实际填写上传页']);
            $arrOrderNo = $this->dataRedis->list->pluck('identifier')->toArray();
            /** @psalm-suppress NoInterfaceProperties */
            $taskHash = [
                'type'    => $this->excelReader::TYPE,
                'user_id' => $this->userId,
            ];
            $makeData = $this->excelReader::makeNew(
                $arrOrderNo,
                Auth::user(),
                [
                    $taskHash,
                    'concurrency' => $this->excelReader::$concurrency
                ],
                date('Y-m-d H:i:s', time())
            );
            $this->dataRedis->id = $makeData->getModelId();
            $this->dataRedis->user_id = $this->userId;
            $res = (new AsyncTaskService())
                ->redisLPush($this->excelReader::TYPE, $this->dataRedis);
            return [
                'res'       => $res,
                'taskCount' => $count,
                'taskName'  => $this->excelReader::$name,
                'id'        => $this->dataRedis->id
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
