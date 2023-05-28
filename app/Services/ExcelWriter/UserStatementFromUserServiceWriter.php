<?php

namespace App\Services\ExcelWriter;

class UserStatementFromUserServiceWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [];
    }

    protected function transform(): array
    {
        return [];
    }

    public function download()
    {
        $service = app('user_panel');
        $res = $service->statementsExport($this->data);
        return \response()->streamDownload(function () use ($res) {
            echo $res;
        }, $this->filename);
    }
}
