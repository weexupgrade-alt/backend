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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Events\AfterImport;

class CommodityReader extends ExcelReader
{
    private $commodity = null;
    public array $map;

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

    /**
     * 获取产品 SKU / barCode 校验集合
     *
     * @param int $userId 当前用户ID（用于数据隔离）
     * @param array $data 包含 SKUs 和 barCodes 的数据
     * @return array ['skus' => [], 'barCodes' => [], 'hash' => '']
     */
    public function checkData(int $userId, array $data): array
    {
        $skus = [];
        if (!empty($data['SKUs'])) {
            $skus = Commodity::query()
                ->whereIn('SKU', $data['SKUs'])
                ->pluck('SKU')
                ->toArray();
        }
        $barCodes = [];
        if (!empty($data['barCodes'])) {
            $barCodes = Commodity::query()
                ->whereIn('barCode', $data['barCodes'])
                ->pluck('barCode')
                ->toArray();
        }
        $result = [
            'skus' => $skus,
            'barCodes' => $barCodes,
        ];
        $hashInput = array_merge($skus, $barCodes);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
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
        $service->trySaveTaskStarted();// 任务开始
        try {
            $data['user_id'] = $userId;
            $this->commodity = new Commodity($data);
            $this->commodity->save();
            # 更新backendTask任务
            $proJob = $service->processJob($data['identifier']);
            if ($proJob) {
                return true;
            }
            return false;
        } catch (LogicException $e) {
            $service->dealFailedJobs($data['identifier'], $e);
            throw new LogicException($e->getMessage());
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            throw new Exception($e->getMessage());
        }
    }

    // msg: 怀疑是否没有用了
    public function registerEvents(): array
    {
        Helper::deprecatedLog("CommodityReader::registerEvents");
        return [
            AfterImport::class => function (AfterImport $event) {
                // 异常货物认领
                $this->commodity->fetchReturnPlanEntryError();
            },
        ];
    }
}
