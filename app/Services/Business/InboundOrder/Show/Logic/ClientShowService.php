<?php

namespace App\Services\Business\InboundOrder\Show\Logic;

use App\InboundOrder;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\InboundOrderShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderShowWriter;
use App\Services\Business\InboundOrder\Show\Validator\ClientShowValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\Auth;

class ClientShowService extends ServiceAbstract
{
    public array $rules = [
        ClientShowValidate::class,
    ];

    protected $inboundOrder;
    protected $exportExcel = false;

    public function run(): mixed
    {
        $id = $this->data['id'];
        $this->exportExcel = $this->data['exportExcel'] ?? false;

        $this->inboundOrder = InboundOrder::query()
            ->withTrashed()
            ->with([
                'boxes' => function ($query) {
                    $query->doesntHave('order');
                    $query->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        if ($this->inboundOrder) {
            $this->inboundOrder->boxes->each(function ($box) {
                $box->items->each->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
            });
        }

        if ($this->exportExcel) {
            return $this->handleExport();
        }

        return $this->inboundOrder;
    }

    protected function handleExport()
    {
        $startTime = date('Y-m-d H:i:s', time());
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($this->inboundOrder->warehouse_id);
        $this->inboundOrder->warehouse = $warehouse;
        $user = Auth::user();
        $exportName = InboundOrderShowExcelWriter::getExcelName(\auth()->id(), $warehouse->code);
        $dataRedis['list'] = (new InboundOrderShowWriter($this->inboundOrder, $exportName))->toDataArray();

        try {
            $makeData = InboundOrderShowExcelWriter::makeNew(
                [SnowflakeService::getInstance()->snowflake->id()],
                $user,
                [
                    'taskHash' => [$this->data['id']],
                    'concurrency' => InboundOrderShowExcelWriter::$concurrency
                ],
                $startTime
            );
            $dataRedis['id'] = $makeData->getModelId();
            $dataRedis['exportName'] = $exportName;
            $res = (new AsyncTaskService())
                ->redisLPush(InboundOrderShowExcelWriter::TYPE, $dataRedis);
            return [
                'res' => $res,
                'taskName' => $dataRedis['exportName'],
                'id' => $makeData->getModelId()
            ];
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                InboundOrderShowExcelWriter::$name . "异常信息 {$message}",
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_ASYNC,
                ]
            );
            throw new \App\Exceptions\LogicException($e->getMessage());
        }
    }
}
