<?php

namespace App\Services\AsyncTask\ExcelReader\Service;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class ExcelReader extends DefaultValueBinder
{
    /**
     * @param $file
     * @return array
     * @throws LogicException
     * 统一验证上传的文件是否正确
     * 验证是否是个空文件
     * 验证文件是否是excel文件
     * 并且上传OSS
     * 创建异步任务
     */
    public function pushAsyncTask($file): array
    {
        $validator = Validator::make(
            ['file' => $file],
            //判断后缀名
            ['file' => 'required|file|max:10240'],
        );
        if ($validator->fails()) {
            throw new LogicException($validator->errors()->first());
        }
        $originalName = $file->getClientOriginalName();
        //检查后缀名是否是xlsx
        if (pathinfo($originalName, PATHINFO_EXTENSION) != 'xlsx') {
            throw new LogicException('上传文件格式不正确，请上传xlsx文件');
        }
        $sheetsReader = new MutipleSheetReader($file);
        //检查excel 实际填写上传页 检查是否存在
        if (!isset(Excel::toCollection($sheetsReader, $file)['实际填写上传页'])) {
            throw new LogicException('上传文件格式不正确，实际填写上传页不存在，请检查');
        }
        $excelData = Excel::toCollection($sheetsReader, $file)['实际填写上传页'];
        if ($excelData->count() <= 1) {
            throw new LogicException('上传文件格式不正确，实际填写上传页为空，请检查');
        }
        //取出表头 判断是否上传正确的excel
        $header = $excelData->first();
        $diff = array_diff(array_keys($this->header()), $header->toArray());
        if ($diff) {
            throw new LogicException('上传文件格式不正确，表头不匹配，请检查');
        }
        //不算表头 从第二行开始 第一列有值的行数，给他对应的行数
        $taskIds = $excelData->slice(1)->filter(function ($row) {
            return $row->first();
        })->keys()->map(function ($key) {
            return $key + 1;
        })->toArray();
        $fileKey = sprintf(
            "asyncExcel/%s/%s/%s.%s",
            date('Y'),
            date('m'),
            Helper::createUuid(),
            $file->getClientOriginalExtension()
        );
        $realPath = $file->getRealPath();
        $fileUrl = Helper::uploadOss($realPath, $fileKey, 'excel');
        if (!$fileUrl) {
            throw new LogicException('上传文件失败');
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
                    'fileUrl' => $fileUrl
                ]
            );
        return [
            'res'       => $res,
            'taskCount' => count($taskIds),
            'taskName'  => $excelReader::$name,
            'id'        => $backendId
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
