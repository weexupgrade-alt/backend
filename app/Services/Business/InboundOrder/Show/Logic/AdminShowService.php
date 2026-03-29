<?php

namespace App\Services\Business\InboundOrder\Show\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderHostShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderShowWriter;
use App\Services\Business\InboundOrder\Show\Validator\AdminShowValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\Auth;

class AdminShowService extends ServiceAbstract
{
    public array $rules = [
        AdminShowValidate::class,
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
                    $query->orderBy('id', 'asc');
                },
                'boxes.items.commodity' => function ($query) {
                    $query->withoutGlobalScope(
                        \App\Scopes\DataAccessScope::class
                    );
                }
            ])
            ->where(['id' => $id])
            ->first();

        if ($this->inboundOrder) {
            $this->formatData();
        }

        if ($this->exportExcel) {
            return $this->handleExport();
        }

        return $this->inboundOrder;
    }

    protected function formatData(): void
    {
        $commodityItems = $this->inboundOrder->items()->get()->unique('commodity_id');
        $isFirstEntryMap = [];
        foreach ($commodityItems as $item) {
            $isFirstEntryMap[$item->commodity_id] = $item->getSingletonIsFirstEntry();
        }

        $this->inboundOrder->boxes->each(function ($box) use ($isFirstEntryMap) {
            $box->items->each(function ($item) use ($isFirstEntryMap) {
                $item->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
                $item['isFirstEntry'] = $isFirstEntryMap[$item->commodity_id] ?? true;
                $item->commodity->old_barCode = $item->commodity->platformBarCodes;
                $item->commodity->old_SKU = $item->commodity->platformSKUs;
            });
        });
    }

    protected function handleExport()
    {
        $startTime = date('Y-m-d H:i:s', time());
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($this->inboundOrder->warehouse_id);
        $this->inboundOrder->warehouse = $warehouse;
        $user = Auth::guard('admin')->user();
        $exportName = InboundOrderHostShowExcelWriter::getExcelName($this->inboundOrder->user_id, $warehouse->code);
        $dataRedis['list'] = (new InboundOrderShowWriter($this->inboundOrder, $exportName))->toDataArray();

        try {
            $makeData = InboundOrderHostShowExcelWriter::makeNew(
                [SnowflakeService::getInstance()->snowflake->id()],
                $user,
                [
                    'taskHash' => [$this->data['id']],
                    'concurrency' => InboundOrderHostShowExcelWriter::$concurrency
                ],
                $startTime
            );
            $dataRedis['id'] = $makeData->getModelId();
            $dataRedis['exportName'] = $exportName;
            $res = (new AsyncTaskService())
                ->redisLPush(InboundOrderHostShowExcelWriter::TYPE, $dataRedis);
            return [
                'res' => $res,
                'taskName' => $dataRedis['exportName'],
                'id' => $makeData->getModelId()
            ];
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                InboundOrderHostShowExcelWriter::$name . "异常信息 {$message}",
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_ASYNC,
                ]
            );
            Helper::writeLog(
                'async_excel_writer_log',
                InboundOrderHostShowExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            throw new LogicException($e->getMessage());
        }
    }
}
