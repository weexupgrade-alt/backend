<?php

namespace App\Services\Business\InboundOrder\Index\Logic;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\InboundOrder\Index\Validator\AdminIndexValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\Auth;

class AdminIndexService extends ServiceAbstract
{
    public array $rules = [
        AdminIndexValidate::class,
    ];

    protected $request;
    protected $query;
    protected $warehouseId;
    protected $timeRanges;

    public function run(): mixed
    {
        if (!$this->request) {
            throw new \InvalidArgumentException('Request is required');
        }

        $this->initQueries();

        $exportExcel = $this->request->input('exportExcel', false);
        $state = $this->request->input('state');

        $this->applyStateFilter($state);

        if ($exportExcel) {
            return $this->handleExport();
        }

        return $this->handlePagination();
    }

    protected function initQueries()
    {
        $this->warehouseId = $this->request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $this->query = $this->data['baseQuery']
            ->where('id', '>', 0)
            ->where('warehouse_id', $this->warehouseId)
            ->with([
                'reservation:id,start_at,reservable_id,reservable_type',
                'items:count,real_count,mounted_count',
                'sfInboundOrder',
            ])
            ->excludeImporting();
    }

    protected function applyStateFilter($state)
    {
        if (!$state) {
            $this->query = $this->query->orderBy('created_at', 'desc');
            return;
        }

        switch ($state) {
            case InboundOrder::SHOW_STATE_DELETED:
                $this->query = $this->query->withTrashed()->whereNotNull('deleted_at');
                break;
            case InboundOrder::SHOW_STATE_STOCKING:
                $this->query = $this->query->whereIn('state', InboundOrder::ofStockTakeState())
                    ->whereHas('stockTake', function ($query) {
                        $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
                    });
                break;
            case 'user_shipping':
                $this->query = $this->query->shipping();
                break;
            default:
                $this->query = $this->query->where('state', $state);
                break;
        }

        $this->query = $this->query->orderBy('created_at', 'desc');
    }

    protected function handleExport()
    {
        $ids = $this->request->input('ids', null);

        if (!empty($this->timeRanges['exportFrom']) && !empty($this->timeRanges['exportTo'])) {
            $this->query->whereBetween('created_at', [$this->timeRanges['exportFrom'], $this->timeRanges['exportTo']]);
        }

        if ($ids) {
            $this->query->whereIn('id', explode(',', $ids));
        }

        if ($this->request->input('getIds') === true) {
            return $this->query;
        }

        if ($this->request->input('getExportList') === true) {
            $entries = $this->query->with(['items.commodity', 'warehouse'])->get();
            $entries = InboundOrder::getFirstPutOnTimeBatch($entries);
            // @codingStandardsIgnoreLine
            return (new \App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter($entries, '入库单导出'))->toDataArray();
        }

        return $this->handleAsyncExport();
    }

    protected function handleAsyncExport()
    {
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($this->warehouseId);
        $startTime = date('Y-m-d H:i:s', time());
        $userId = $this->request->input('userId');
        /** @var AdminUser $user */
        $user = Auth::guard('admin')->user();
        $exportName = InboundOrderExcelWriter::getExcelName($userId ?: $user->id, $warehouse->code);
        $params = array_merge(
            $this->request->all(),
            [
                'warehouseId' => $this->warehouseId,
                'AdminUserId' => $user->id,
            ]
        );

        try {
            $makeData = InboundOrderExcelWriter::makeNew(
                [SnowflakeService::getInstance()->snowflake->id()],
                $user,
                [
                    'taskHash' => $params,
                    'concurrency' => InboundOrderExcelWriter::$concurrency
                ],
                $startTime
            );
            $dataRedis['id'] = $makeData->getModelId();
            $dataRedis['exportName'] = $exportName;
            $dataRedis['params'] = $params;
            $res = (new AsyncTaskService())
                ->redisLPush(InboundOrderExcelWriter::TYPE, $dataRedis);
            return [
                'res' => $res,
                'taskName' => $dataRedis['exportName'],
                'id' => $makeData->getModelId()
            ];
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                InboundOrderExcelWriter::$name . "异常信息 {$message}",
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_ASYNC,
                ]
            );
            Helper::writeLog(
                'async_excel_writer_log',
                InboundOrderExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            throw new LogicException($e->getMessage());
        }
    }

    protected function handlePagination()
    {
        $resources = $this->query->paginate($this->request->input('perPage', 20));

        InboundOrder::getFirstPutOnTimeBatch($resources);
        foreach ($resources as $info) {
            if (!$info->put_on_at) {
                $info['put_on_at'] = '';
            }
        }

        return [
            'data' => $resources,
        ];
    }

    public function setTimeRanges(array $timeRanges)
    {
        $this->timeRanges = $timeRanges;
    }

    public function beforeHandle(): void
    {
        $this->request = $this->data['request'] ?? null;
    }
}
