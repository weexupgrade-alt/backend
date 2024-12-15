<?php

namespace App\Services\ExcelReader;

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
        //检查文件格式 且限制文件最大10MB
        $validator = Validator::make(
            ['file' => $file],
            ['file' => 'required|file|max:10240']
        );
        if ($validator->fails()) {
            throw new LogicException($validator->errors()->first());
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
        //检查excel模板是否错误
        $validator = Validator::make(
            $excelData->first()->toArray(),
            $this->rules(Auth::id())
        );
        //不算表头 从第二行开始 给他一个默认序号
        $taskIds = array_keys($excelData->slice(1)->toArray());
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
}
