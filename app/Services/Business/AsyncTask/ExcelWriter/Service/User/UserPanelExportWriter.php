<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\User;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

/**
 * 本类用于导出用户面板的数据
 * 通常用户面板直接整理好了数据，调用 downloadWithRes 方法输出数据流即可
 */
class UserPanelExportWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [];
    }

    protected function transform(): array
    {
        return [];
    }

    /**
     * 本方法接受一个参数 $res，用于直接输出数据流
     * @param $res
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function downloadWithRes($res)
    {
        return \response()->streamDownload(function () use ($res) {
            echo $res;
        }, $this->filename);
    }
}
