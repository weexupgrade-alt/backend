<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class ExcelReader extends DefaultValueBinder
{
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
            throw new LogicException(__('async.The-uploaded-file-is-empty'));
        }
        $originalName = $file->getClientOriginalName();
        //检查后缀名是否是xlsx
        if (pathinfo($originalName, PATHINFO_EXTENSION) != 'xlsx') {
            throw new LogicException(__('async.The-uploaded-file-format-is-incorrect-please-upload-an-xlsx-file'));
        }
        $sheetsReader = new MutipleSheetReader($file);
        //检查excel 实际填写上传页 检查是否存在
        if (!isset(Excel::toCollection($sheetsReader, $file)['' . __('async.upload-page')])) {
            throw new LogicException(__('async.The-format-of-the-uploaded-file-is-incorrect'));
        }
        $excelData = Excel::toCollection($sheetsReader, $file)['' . __('async.upload-page')];
        if ($excelData->count() <= 1) {
            throw new LogicException(__('async.The-format-of-the-uploaded-file-is-incorrect-null'));
        }
        //取出表头 判断是否上传正确的excel
        $header = $excelData->first();
        $diff = array_diff(array_keys($this->header()), $header->toArray());
        if ($diff) {
            throw new LogicException(__('async.The-uploaded-file-format'));
        }
        $rows = $excelData->slice(1)->values();
        $rows = $rows->map(function ($row) {
            return [
                'row' => $row,
                'hasData' => $row->filter(fn($value) => !empty($value))->isNotEmpty(),
            ];
        });
        // 找到最后一条有数据的行
        $lastDataIndex = collect($rows)->reverse()->search(fn($item) => $item['hasData'] === true);
        // 不允许 如果前面的空行后面还跟着有数据行 中间夹空的情况
        foreach ($rows as $index => $item) {
            if (!$item['hasData'] && $index < $lastDataIndex) {
                throw new LogicException(__('async.The-uploaded-file-contains-empty-rows'));
            }
        }
        // 最终筛选出要处理的 taskIds
        $taskIds = collect($rows)
            ->slice(0, $lastDataIndex + 1)
            ->filter(function ($item) {
                $row = $item['row'];
                if (get_class($this) == OutboundOrderReader::class) {
                    return !empty($row[0]) || !empty($row[1]);
                }
                return !empty($row[0]) || !empty($row[1]) || !empty($row[2]);
            })
            ->keys()
            ->map(fn($key) => $key + 2)
            ->toArray();
        $fileKey = sprintf(
            "asyncExcel/%s/%s/%s.%s",
            date('Y'),  // 当前年份
            date('m'),  // 当前月份
            Helper::createUuid(),  // 生成唯一的文件名
            $file->getClientOriginalExtension()  // 获取文件的原始扩展名
        );
        $realPath = $file->getRealPath();
        $fileUrl = Helper::uploadOss($realPath, $fileKey, 'excel');
        if (!$fileUrl) {
            throw new LogicException(__('async.uploaded-error'));
        }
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
                    'language' => App::getLocale()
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

    protected function excelReaderClass(): string
    {
        return '';
    }

    protected function header(): array
    {
        return [];
    }
}
