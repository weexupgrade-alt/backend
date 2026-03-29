<?php

namespace App\Services\Business\InboundOrder\BatchStore\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\ServiceAbstract;
use Exception;

class ClientBatchStoreService extends ServiceAbstract
{
    public bool $isValidate = false;

    protected $file;

    public function run(): mixed
    {
        $reader = new InboundOrderReader();

        try {
            return $reader->pushAsyncTask($this->file);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $message]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            Helper::writeLog('async_excel_reader_log', $message);
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $message]));
        }
    }

    public function beforeHandle(): void
    {
        $this->file = $this->data['file'] ?? null;

        if (!$this->file) {
            throw new LogicException(Helper::trans('async.The-uploaded-file-is-empty'));
        }
    }
}
