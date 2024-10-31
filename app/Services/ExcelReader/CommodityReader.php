<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\CommoditiesExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use App\User;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use Maatwebsite\Excel\Concerns\WithEvents;

class CommodityReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder, WithEvents
{
    private $commodity = null;
    private $rowsCount = 0;
    private $userId;
    private $excelReader;
    private $dataRedis;
    private array $map = [
        'SKU'          => 'SKU',
        '分类(必选)'   => 'categoryName',
        '条码'         => 'barCode',
        '申报中文名称' => 'declareChineseName',
        '申报英文名称' => 'declareEnglishName',
        '描述'         => 'description',
        '申报价值($)'  => 'declareValue',
        '重量(g)'      => 'weight',
        '长(cm)'       => 'length',
        '宽(cm)'       => 'width',
        '高(cm)'       => 'height',
        '海关编码'     => 'hsCode',
        '是否带电池'   => 'hasBattery',
        '平台SKU'      => 'platformSKU',
    ];

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = CommoditiesExcelReader::class;
        $this->dataRedis = new class {
            public Collection $list;
            public int $user_id;
            public int $id;
        };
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

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    /**
     * @throws LogicException
     */
    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        // 必选分类
        if (!isset($row['categoryName'])) {
            throw new LogicException("Line: $rowIndex 分类必选");
        }
        // 找到 categoryName 对应的 category_id
        $system_category = array_column(config('commodity_categories'), 'id', 'chinese_name');
        if (!isset($system_category[$row['categoryName']])) {
            throw new LogicException("Line: $rowIndex 分类错误，请不要改动模板，并从下拉列表中选择分类");
        }
        $row['category_id'] = $system_category[$row['categoryName']];
        unset($row['categoryName']);

        // 必须填SKU
        if (!isset($row['SKU'])) {
            throw new LogicException("Line: $rowIndex 产品SKU必填");
        }
        if (strlen($row['SKU']) < 5) {
            throw new LogicException("Line: $rowIndex SKU 的最小长度为 5 字符");
        }
        // 唯一
        if (
            UniqueCommodity::query()
                ->where('SKU', $row['SKU'])
                ->exists()
        ) {
            throw  new LogicException(
                "Line: $rowIndex 产品SKU - " . $row['SKU'] . " 已存在不能创建唯一产品",
                422
            );
        }
        if (
            isset($row['barCode']) && UniqueCommodity::query()
            ->where('barCode', $row['barCode'])
            ->exists()
        ) {
            throw  new LogicException(
                "Line: $rowIndex barCode -  " . $row['barCode'] . " 已存在不能创建唯一产品",
                422
            );
        }
        $row['hasBattery'] = ($row['hasBattery'] == '是') ? true : false;
        /** @var User|null $user */
        $user = \Auth::user();
        $row['user_id'] = $user->id;
        $row['SKU'] = "" . trim($row['SKU']);

        $validator = Validator::make($row, $this->rules());

        if ($validator->fails()) {
            $error = '';
            foreach ($validator->errors()->all() as $e) {
                $error .= $e . "; \n";
            }
            throw new LogicException("Line: $rowIndex " . $error);
        }

//        $this->commodity = new Commodity($row);
//        $this->commodity->save();
//
//        // 往「唯一产品」表插入一份
//        $this->commodity->refresh();
//        $uniqueCommodity = new UniqueCommodity($this->commodity->toArray());
//        $uniqueCommodity->id = $this->commodity->id;
//        $uniqueCommodity->save();
//
//        // 更新商品的 unique_commodity_id
//        $this->commodity->unique_commodity_id = $uniqueCommodity->id;
//        $this->commodity->save();
    }

    public function rules(): array
    {
        $rules = Commodity::$rules;
        // 添加唯一性校验
        $rules['SKU'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
//        $rules['barCode'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');

        // 因为 category 需要根据中文名字来找到对应的 id，所以这里不需要验证 category_id，交给 onRow() 来处理
        unset($rules['category_id']);
        return $rules;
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
            $system_category = array_column(config('commodity_categories'), 'id', 'chinese_name');
            $row['category_id'] = $system_category[$row['categoryName']];
            unset($row['categoryName']);
            $row['hasBattery'] = $row['hasBattery'] == '是';
            $row['user_id'] = $userId;
            $row['SKU'] = trim($row['SKU']);
            $row['state'] = 'enabled';

            $validator = Validator::make($row, $this->rules());

            if ($validator->fails()) {
                $error = '';
                foreach ($validator->errors()->all() as $e) {
                    $error .= $e . "; \n";
                }
                Helper::writeLog('async_excel_writer_log', $error);
                DB::rollBack();
                return false;
            }

            $this->commodity = new Commodity($row);
            $this->commodity->save();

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
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }
    /**
     * User: Yan
     * DateTime: 2024/9/27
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
    }

    public function registerEvents(): array
    {
        return [
            AfterImport::class => function (AfterImport $event) {
                // 异常货物认领
                $this->commodity->fetchReturnPlanEntryError();
            },
        ];
    }
}
