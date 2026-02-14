<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Vtiful\Kernel\Excel;

class ExcelReader
{
    public static string $importStatusIng = 'importing'; // 导入中状态
    public static string $importStatusEd = 'imported'; // 导入完成状态
    protected array $map = [];

    /**
     * @param $file
     * @return array
     * @throws LogicException|ApiV3Exception
     * 统一验证上传的文件是否正确
     * 验证是否是个空文件
     * 验证文件是否是excel文件
     * 并且上传OSS
     * 创建异步任务
     */
    public function pushAsyncTask($file): array
    {
        //验证文件是否为空
        if (!$file) {
            throw new LogicException(Helper::trans('async.The-uploaded-file-is-empty'));
        }
        $originalName = $file->getClientOriginalName();
        //检查后缀名是否是xlsx
        if (pathinfo($originalName, PATHINFO_EXTENSION) != 'xlsx') {
            throw new LogicException(Helper::trans('async.The-uploaded-file-format-is-incorrect-please-upload-an-xlsx-file'));
        }
        // 获取临时地址
        $savedFilePath = $file->getRealPath();
        // 验证文件存在
        if (!file_exists($savedFilePath)) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'));
        }
        // 使用持久化的文件路径
        $excel = new Excel(['path' => '']);
        $emptyRowCount = 0; // 用于记录连续空行的数量
        // 校验 sheet 是否存在
        $sheetList = $excel->openFile($savedFilePath)
            ->sheetList();
        // 判断sheet是否存在
        if (!in_array(Helper::trans('async.upload-page'), $sheetList)) {
            throw new LogicException(Helper::trans('async.The-format-of-the-uploaded-file-is-incorrect'));
        }

        // ---------- 读取 excel 部分 start ----------
        $excelData = [];
        $data = $excel->openFile($savedFilePath)
            // 指定 sheetName ，并且跳过空行
            ->openSheet(Helper::trans('async.upload-page'), Excel::SKIP_EMPTY_ROW);
        // 获取最大列
        $endColIndex = count($this->header());
        // 游标的模式获取数据
        while ($row = $excel->nextRow()) {
            // 过滤列
            $row = array_slice($row, 0, $endColIndex);
            // 如果连续存在 10 行空行，则停止读取
            if (count(array_filter($row)) == 0) {
                $emptyRowCount++;
                if ($emptyRowCount >= 10) {
                    break;
                }
            } else {
                $emptyRowCount = 0;
            }
            // 处理每一行数据
            $excelData[] = $row;
        }
        $excelData = collect($excelData);
        // ---------- 读取 excel 部分 end ----------

        //检查excel 实际填写上传页 检查是否存在
        if ($excelData->isEmpty()) {
            throw new LogicException(Helper::trans('async.The-format-of-the-uploaded-file-is-incorrect'));
        }
        if ($excelData->count() <= 1) {
            throw new LogicException(Helper::trans('async.The-format-of-the-uploaded-file-is-incorrect-null'));
        }

        // 取出表头 判断是否上传正确的excel
        $header = $excelData->first();
        $diff = array_diff(array_keys($this->header()), $header);
        if ($diff) {
            throw new LogicException(Helper::trans('async.The-uploaded-file-format'));
        }

        // 处理数据，去掉表头
        $rows = $excelData->slice(1)->values();
        $rows = $rows->map(function ($row) {
            return [
                'row' => $row,
                'hasData' => collect($row)->filter(fn($value) => !empty($value))->isNotEmpty(),
            ];
        });
        // 找到最后一条有数据的行
        $lastDataIndex = collect($rows)->reverse()->search(fn($item) => $item['hasData'] === true);
        // 最终筛选出要处理的 taskIds
        $taskIds = collect($rows)
            ->slice(0, $lastDataIndex + 1)
            ->filter(function ($item) {
                $row = $item['row'];
                if (get_class($this) == OutboundOrderReader::class) {
                    return !empty($row[0]) || !empty($row[1]);
                } elseif (get_class($this) === OutboundOrderCustomerLabelReader::class) {
                    return !empty($row[0] ?? null);
                }
                return !empty($row[0]) || !empty($row[1]) || !empty($row[2]);
            })
            ->keys()
            /** @phpstan-ignore-next-line */
            ->map(fn($key) => $key + 2)
            ->toArray();
        // 上传到 OSS
        $fileKey = sprintf(
            "asyncExcel/%s/%s/%s.%s",
            date('Y'),  // 当前年份
            date('m'),  // 当前月份
            Helper::createUuid(),  // 生成唯一的文件名
            $file->getClientOriginalExtension()  // 获取文件的原始扩展名
        );
        $fileUrl = Helper::uploadOss($savedFilePath, $fileKey, 'excel');
        if (!$fileUrl) {
            throw new LogicException(Helper::trans('async.uploaded-error'));
        }
        // 删除本地保存的文件
        unlink($savedFilePath);
        return self::pushProcess($this->excelReaderClass(), $fileUrl, $taskIds);
    }

    /**
     * User: Yan
     * @param $excelReader
     * @param string $fileUrl
     * @param array $taskIds
     * @return array
     * 创建异步任务
     */
    public function pushProcess($excelReader, string $fileUrl, array $taskIds): array
    {
        $user = Auth::user();
        $taskHash = [
            'type'    => $excelReader::TYPE,
            'user_id' => $user->id,
            'fileUrl' => $fileUrl,
        ];
        $makeData = $excelReader::makeNew(
            $taskIds,
            Auth::user(),
            [
                $taskHash,
                'concurrency' => $excelReader::$concurrency
            ],
            date('Y-m-d H:i:s', time())
        );
        $backendId = $makeData->getModelId();
        $res = (new AsyncTaskService())
            ->redisLPush(
                $excelReader::TYPE,
                [
                    'id'      => $backendId,
                    'user_id' => $user->id,
                    'fileUrl' => $fileUrl,
                    'language' => App::getLocale(),
                    'request_id' => request()->header('z-request-id') ?? '',
                ]
            );
        return [
            'res'       => $res,
            'taskCount' => count($taskIds),
            'taskName'  => $excelReader::getName(),
            'id'        => $backendId,
            'language' => App::getLocale()
        ];
    }

    /**
     * User: Yan
     * @param $excelReader
     * @param $data // 批量导入的数据，适用于非文件批量导入的场景
     * @param $taskId // 顺丰运单号等单个订单的唯一标识，适用于非文件批量导入的场景
     * @return array
     * 创建异步任务 - 适用于导入数据为json的情况，适用于非文件批量导入
     * 目前支持 - 批量导入入库单异步任务，后续如果有其他非文件批量导入的需求，可以继续使用这个方法创建异步任务
     * 仅支持单个订单 N 个箱子的操作，后续如果有其他场景需要批量导入多个订单多个箱子，可以再进行调整
     */
    public function pushProcessArray($excelReader, $data, $taskId): array
    {
        /** @var User $user */
        $user = Auth::user();
        $taskHash = [
            'type'    => $excelReader::TYPE,
            'user_id' => $user->id,
        ];
        $makeData = $excelReader::makeNew(
            [$taskId],
            Auth::user(),
            [
                $taskHash,
                'concurrency' => $excelReader::$concurrency
            ],
            date('Y-m-d H:i:s', time())
        );
        $backendId = $makeData->getModelId();
        $res = (new AsyncTaskService())
            ->redisLPush(
                $excelReader::TYPE,
                [
                    'id'      => $backendId,
                    'user_id' => $user->id,
                    'data' => $data,
                    'language' => App::getLocale(),
                    'request_id' => request()->header('z-request-id') ?? '',
                ]
            );
        return [
            'res'       => $res,
            'taskCount' => 1,
            'taskName'  => $excelReader::getName(),
            'id'        => $backendId,
            'language' => App::getLocale()
        ];
    }

    protected function excelReaderClass(): string
    {
        return '';
    }

    protected function header(): array
    {
        return [];
    }
}
