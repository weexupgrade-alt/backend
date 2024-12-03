<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\LogicException;
use App\Helper;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * @deprecated  v2 接口的初衷应该不包含这个接口，是从v1直接复制过来了
 */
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

    // 上传文件格式限制
    public const CATEGORY_EXTENSION_LIMIT = [
        self::WAREHOUSE_ENTRY_COMMERCIAL_INVOICE => ['xls', 'xlsx'],
        self::WAREHOUSE_ENTRY_PACKING_LIST => ['xls', 'xlsx'],
        self::WAREHOUSE_ENTRY_CUSTOM_FILE => ['xls', 'xlsx'],
    ];
    // 上传文件大小限制
    public const FILE_SIZE_LIMIT = 10; // MB

    public function upload(Request $request)
    {
        \App\Helper::deprecatedLog('v2.FileUploadController.upload');
        $this->validate($request, [
            'file'      => 'required',
            'category'  => 'required|in:1,2,3', //限定指定类型允许上传
        ]);
        if (!$request->hasFile('file')) {
            throw new LogicException("文件上传错误", 400);
        }
        $file = $request->file('file');
        $category = $request->input('category');
        if (!$file->isValid()) {
            throw new LogicException("文件上传失败", 400);
        }

        if (!in_array($file->extension(), self::CATEGORY_EXTENSION_LIMIT[$category])) {
            throw new LogicException("文件上传格式不支持", 400);
        }
        if ($file->getSize() > self::FILE_SIZE_LIMIT * 1024 * 1024) {
            throw new LogicException("文件大小超过限制", 400);
        }
        $savePath = sprintf("%s/%s/", self::CATEGORY_PATH_MAP[$category], date('Y/m'));
        $fileName = sprintf("%d-%d-%s", Auth::user()->id, Carbon::now()->getTimestampMs(), $file->getClientOriginalName());

        $realPath = $request->file('file')->getRealPath();
        $path = Helper::uploadOss($realPath, $savePath . $fileName, 'application/vnd.ms-excel');

        return response()->json(config('filesystems.disks.oss.domains') . $path, 200);
    }
}
