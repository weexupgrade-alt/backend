<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Helper;
use App\User;
use Auth;
use Carbon\Carbon;

class FileUploadController extends ApiController
{
    // 允许上传文件类型
    public const WAREHOUSE_ENTRY_COMMERCIAL_INVOICE = 1;
    public const WAREHOUSE_ENTRY_PACKING_LIST = 2;
    public const WAREHOUSE_ENTRY_CUSTOM_FILE = 3;

    // 上传文件保存路径，与后台上传保持一致
    public const CATEGORY_PATH_MAP = [
        self::WAREHOUSE_ENTRY_COMMERCIAL_INVOICE => 'commercial-invoices',
        self::WAREHOUSE_ENTRY_PACKING_LIST => 'packing-lists',
        self::WAREHOUSE_ENTRY_CUSTOM_FILE => 'custom-files',
    ];

    // 上传文件大小限制
    public const FILE_SIZE_LIMIT = 10; // MB

    /**
     * @throws LogicException
     */
    public function upload($file, string $filePath): string
    {
        if (!$file) {
            throw new LogicException("文件上传错误", 400);
        }

        if (!$file->isValid()) {
            throw new LogicException("文件上传失败", 400);
        }

        if ($file->getSize() > self::FILE_SIZE_LIMIT * 1024 * 1024) {
            throw new LogicException("文件大小超过限制", 400);
        }
        $savePath = sprintf("%s/%s/", $filePath, date('Y/m'));
        $fileName = sprintf(
            "%d-%d-%s",
            /** @var User|null $user */
            Auth::user()->id,
            Carbon::now()->getTimestampMs(),
            $file->getClientOriginalName()
        );

        $realPath = $file->getRealPath();
        $path = Helper::uploadOss($realPath, $savePath . $fileName, 'application/vnd.ms-excel');

        return config('filesystems.disks.oss.domains') . '/' . $path;
    }
}
