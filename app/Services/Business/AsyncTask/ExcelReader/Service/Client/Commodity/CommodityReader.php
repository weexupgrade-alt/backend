<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class CommodityReader extends ExcelReader implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder, WithEvents
{
    private $commodity = null;
    private array $map;

    public function __construct()
    {
        $this->map = [
            'SKU'                               => 'SKU',
            (string)__('commodities.category-required') => 'categoryName',
            (string)__('commodities.barcode-import')    => 'barCode',
            (string)__('commodities.cn_name')           => 'declareChineseName',
            (string)__('commodities.en_name')           => 'declareEnglishName',
            (string)__('commodities.description')       => 'description',
            (string)__('commodities.declare_value')     => 'declareValue',
            (string)__('commodities.weight')            => 'weight',
            (string)__('commodities.length')            => 'length',
            (string)__('commodities.width')             => 'width',
            (string)__('commodities.height')            => 'height',
            (string)__('commodities.hts-code')          => 'hsCode',
            (string)__('commodities.has_battery')       => 'hasBattery',
            (string)__('commodities.platform-sku')      => 'platformSKU',
        ];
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

    protected function excelReaderClass(): string
    {
        CommodityExcelReader::$name = (string)__('commodities.commodities-create-import');
        return CommodityExcelReader::class;# 返回异步服务类
    }

    public function header(): array
    {
        return $this->map;
    }
    public function onRow(Row $row)
    {
    }

    /**
     * User: Yan
     * DateTime: 2024/8/23
     * @param array $data
     * @param int $userId
     * @param int $id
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
            # 验证数据
            array_walk($data, function ($value, $key) use (&$row) {
                $indexes = array_values($this->map);
                if (in_array($key, $indexes)) {
                    $row[$key] = $value;
                }
            });
            $system_category = array_column(config('commodity_categories'), 'id', 'chinese_name');
            if (!isset($system_category[$row['categoryName']])) {
                $system_category = array_column(config('commodity_categories'), 'id', 'english_name');
                if (!isset($system_category[$row['categoryName']])) {
                    throw new LogicException(__('async.class-null'));
                }
            }
            $row['category_id'] = $system_category[$row['categoryName']];
            unset($row['categoryName']);
            $row['hasBattery'] = $row['hasBattery'] == __('async.Yes');
            $row['user_id'] = $userId;
            $row['SKU'] = trim($row['SKU']);
            $row['state'] = 'enabled';

            $validator = Validator::make($row, $this->rules());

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
            }

            $this->commodity = new Commodity($row);
            $this->commodity->save();
            # 更新backendTask任务
            $proJob = $service->processJob($data['identifier']);
            if ($proJob) {
                DB::commit();
                return true;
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
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    public function rules(): array
    {
        $rules = Commodity::$rules;
        // 添加唯一性校验
        $rules['SKU'][] = Rule::unique('commodities')->whereNull('deleted_at');
        $rules['barCode'][] = Rule::unique('commodities')->whereNull('deleted_at');

        // 因为 category 需要根据中文名字来找到对应的 id，所以这里不需要验证 category_id，交给 onRow() 来处理
        unset($rules['category_id']);
        return $rules;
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
