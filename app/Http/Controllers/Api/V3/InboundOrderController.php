<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\WarehouseEntriesController;
use App\Http\Requests\Traits\WarehouseEntriesController\ShowRequest;
use App\InboundOrder;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\WarehouseEntryShowExcelWriter;
use App\Services\ExcelWriter\WarehouseEntryShowWriter;
use App\Services\InterfaceV3\InboundOrderService;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InboundOrderController extends ApiController
{
    use WarehouseEntriesController;

    protected InboundOrderService $inboundOrderService;

    public function __construct(
        InboundOrderService $inboundOrderService,
    ) {
        $this->inboundOrderService = $inboundOrderService;
    }

    protected function getCommodities()
    {
        return Auth::user()->commodities()->withoutDisabled()->get();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException|ValidationException
     * 创建入库单
     */
    public function store(Request $request): JsonResponse
    {
        $this->validate($request, [
            'isOfficialShipper'     => 'required',
            'trackingNumber'        => 'required_if:isOfficialShipper,false',
            'commercialInvoiceFile' => 'required_if:isOfficialShipper,true|file',
            'customsFileFile'       => 'required_if:isOfficialShipper,true|file',
            'packingListFile'       => 'required_if:isOfficialShipper,true|file',
            'entryType'             => 'required',
        ], [
            'isOfficialShipper.required'        => '是否至美通承运必填，请核对',
            'trackingNumber.required_if'        => '运单号/柜号必填，请核对',
            'commercialInvoiceFile.required_if' => 'Commercial Invoice必填',
            'customsFileFile.required_if'       => 'Customs File必填',
            'packingListFile.required_if'       => 'Packing List必填',
            'entryType.required'                => '发货类型必填',
        ]);
        $params = $request->all();
        $params['boxes'] = json_decode($params['boxes'], true);
        //验证器
        $validator = Validator::make($params, [
            'boxes'                 => 'required|array',
            'boxes.*.boxId'        => 'required|integer',
            'boxes.*.items'         => 'required|array',
            'boxes.*.items.*.id'    => 'required|integer',
            'boxes.*.items.*.count' => 'required|integer',
        ]);
        if ($validator->fails()) {
            throw new LogicException($validator->errors()->first());
        }
        $isOfficial = $request->input('isOfficialShipper', null);
        $entryType = $request->input('entryType');
        $trackingNumber = Helper::removeBlank($request->input('trackingNumber'));
        $commercialInvoiceFile = $request->file('commercialInvoiceFile');
        $packingListFile = $request->file('customsFileFile');
        $customsFileFile = $request->file('packingListFile');
        $isTransport = $request->input('isTransport', false);
        $remark = $request->input('remark', '');
        $boxes = $params['boxes'];
        //处理$isOfficial为字符串
        $isOfficial = $isOfficial === 'true';
        if (!InboundOrder::supportEntryType($isOfficial, $entryType)) {
            throw new LogicException('不支持的发货类型，请核对');
        }
        $boxes = collect($boxes)->filter(function ($value) {
            if (!isset($value['items']) || count($value['items']) < 1) {
                return false;
            }

            $first = $value['items'][0];
            if (!isset($first['id']) || !isset($first['count'])) {
                return false;
            }
            return true;
        })->all();

        if (count($boxes) < 1) {
            throw new LogicException(__("exceptions.box-required"));
        }
        //每个箱子中有相同的产品id 则合并
        $boxes = collect($boxes)->map(function ($value) {
            $items = collect($value['items'])->groupBy('id')->map(function ($item) {
                return [
                    'id'    => $item->first()['id'],
                    'count' => $item->sum('count')
                ];
            })->values()->all();
            $value['items'] = $items;
            return $value;
        })->all();
        $data = [
            'is_official_shipper'    => $isOfficial,
            'entry_type'             => $entryType,
            'trackingNumber'         => $trackingNumber,
            'commercial_invoice_url' => $commercialInvoiceFile,
            'packing_list_url'       => $packingListFile,
            'customs_file_url'       => $customsFileFile,
            'boxes'                  => $boxes,
            'remark'                 => $remark,
            'is_transport'           => !!$isTransport
        ];
        $this->inboundOrderService->store($data);
        return $this->response();
    }

    public function update($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);

        if (!$warehouseEntry) {
            throw new LogicException('订单不存在，请核对');
        }

        if ($warehouseEntry->state != InboundOrder::STATE_DRAFT) {
            throw new LogicException('订单非草稿状态，请核对');
        }

        $data = $this->validateRequest($request);

        DB::transaction(function () use ($warehouseEntry, $data) {
            $warehouseEntry->update($data);
            $warehouseEntry->items()->delete();
            $warehouseEntry->boxes()->delete();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录 item 总数
            $itemCount = 0;
            foreach ($data['boxes'] as $index => $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['boxId']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });

        return $this->response();
    }

    public function show($id, ShowRequest $request)
    {
        $model = $this->getResourceModel();
        $warehouseEntry = $model->query()->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->doesntHave('order');
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        if ($warehouseEntry) {
            $warehouseEntry->boxes->each(function ($box) {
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
        if (\request()->input('exportExcel') === 'true') {
            $startTime = date('Y-m-d H:i:s', time());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseEntry->warehouse_id);
            $warehouseEntry->warehouse = $warehouse;
            $user = Auth::user();
            $exportName = WarehouseEntryShowExcelWriter::getExcelName($user->id, $warehouse->code);
            $dataRedis['list'] = (new WarehouseEntryShowWriter($warehouseEntry, $exportName))->toDataArray();
            try {
                $makeData = WarehouseEntryShowExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [$id],
                        'concurrency' => WarehouseEntryShowExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $exportName;
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseEntryShowExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseEntryShowExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        }
        return $this->response($warehouseEntry);
    }


    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        } else {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }
    }

    public function destroy($id, Request $request)
    {
        $warehouseEntry = $this->findResourceById($id);

        if ($warehouseEntry) {
            $warehouseEntry->delete();

            $warehouseEntryModelName = $this->getResourceModelName();
            if ($warehouseEntryModelName == 'App\ReturnPlanEntry') {
                $boxes = ReturnPlanEntryBox::where('entry_id', $id)->get();
                foreach ($boxes as $box) {
                    ReturnPlanEntryBoxItem::where('box_id', $box->id)->delete();
                    $box->delete();
                }
            }
        }

        return $this->response();
    }
}
