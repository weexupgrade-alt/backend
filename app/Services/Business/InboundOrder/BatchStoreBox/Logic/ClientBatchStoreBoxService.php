<?php

namespace App\Services\Business\InboundOrder\BatchStoreBox\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\Imports\InboundOrderBoxes;
use App\Services\Business\ServiceAbstract;
use Maatwebsite\Excel\Facades\Excel;

class ClientBatchStoreBoxService extends ServiceAbstract
{
    public bool $isValidate = false;

    protected $file;

    public function run(): array
    {
        if (!$this->file) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }

        $inboundOrderBoxesImport = new InboundOrderBoxes();
        $sheets = Excel::toArray($inboundOrderBoxesImport, $this->file);

        if (!$sheets || !isset($sheets[1])) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }

        $data = $sheets[1];
        array_shift($data);

        list($validResult, $data) = $inboundOrderBoxesImport->validateBoxData($data);

        if (!$validResult) {
            $url = $inboundOrderBoxesImport->generateErrorExcel($data);
            return [
                'success' => false,
                'errorFileUrl' => $url,
                'code' => 422,
            ];
        }

        $groupedData = $inboundOrderBoxesImport->groupDataByIdentifier($data);

        return [
            'success' => true,
            'data' => $groupedData,
        ];
    }

    public function beforeHandle(): void
    {
        $this->file = $this->data['file'] ?? null;
    }
}
