<?php

namespace App\Http\Controllers\Traits;

use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\BulkStorageBox;
use App\Helper;
use App\BulkStorageBoxItem;
use App\BulkCommodity;
use App\InventoryLog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

trait MessagesController
{
    use ResponseJSON;

    public function index(Request $request)
    {
        $page = $request->input('page');
        $namespace = $request->input('namespace');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $filterUserId = $request->input('filter_userid');
        $filterPosition = $request->input('filter_position');
        $warehouseId = $request->input('warehouseId');

        $jsonFilterFields = [];
        $perPage = $request->input('perPage', 25);

        if ($filterUserId) {
            $jsonFilterFields["json_extract(`messages`.`content`,'$.params.user_id')"] = '=' . (is_numeric($filterUserId) ? $filterUserId : "'$filterUserId'");
        }

        if ($multiSkuOrBarCode) {
            $jsonFilterFields["(json_extract(`messages`.`content`,'$.params.bar_code') REGEXP '" . $multiSkuOrBarCode . "' or " .
                "json_extract(`messages`.`content`,'$.params.barcode') REGEXP '" . $multiSkuOrBarCode . "' or " .
                "json_extract(`messages`.`content`,'$.params.origin_barcode') REGEXP '" . $multiSkuOrBarCode . "' or " .
                "json_extract(`messages`.`content`,'$.params.origin_sku') REGEXP '" . $multiSkuOrBarCode . "' or " .
                "json_extract(`messages`.`content`,'$.params.sku') REGEXP '" . $multiSkuOrBarCode . "' )"] = '';
        }

        if ($filterPosition) {
            $jsonFilterFields["json_extract(`messages`.`content`,'$.params.position')"] = '=' . (is_numeric($filterPosition) ? $filterPosition : "'$filterPosition'");
        }

        if (count($jsonFilterFields) > 0) {
            $messages = app('message_server')->getMergedMessageJsonFilter(
                $this->currentUserIdentification(),
                $namespace,
                $page,
                $perPage,
                $jsonFilterFields,
                $warehouseId
            );
        } else {
            $messages = app('message_server')->getMergedMessage(
                $this->currentUserIdentification(),
                $warehouseId,
                $namespace,
                $page,
                $perPage
            );
        }

        foreach ($messages['data'] as $key => $message) {
            $content = json_decode($message['content']);
            if ($content->template == 'bulk_to_common') {
                $bulkCommodity = BulkCommodity::withTrashed()->where('barCode', $content->params->origin_barcode)->first();
                if ($bulkCommodity) {
                    if (!empty($content->params->source_position) && is_array($content->params->source_position)) {
                        // 从源储位:source_position中的:tracking中拿出:count件到储位:position
                        $c = '';
                        foreach ($content->params->source_position as $p) {
                            $c .= '从源储位' . ($p->container ?? '') . '中的' . $p->tracking . '中拿出' . $p->count . '件到储位' . $content->params->position . '，';
                        }
                        $content->params->source_position = trim($c, '，');
                    } else {
                        // 数量:count，储位:position。源储存位置:source_position
                        // 有内容，且为字符串，则直接使用source_position
                        // 否则去日志中查询变更的储位
                        $sourcePosition = '';
                        if (is_string($content->params->source_position) && !empty($content->params->source_position)) {
                            $sourcePosition = $content->params->source_position;
                        } else {
                            $sourcePosition = $this->findSourcePosition($bulkCommodity->id);
                        }
                        $content->params->source_position = '数量' . $content->params->count . '，储位' . $content->params->position . '。源储存位置' . $sourcePosition;
                    }
                }
                $messages['data'][$key]['content'] = Helper::showMessage($content);
            } else {
                $messages['data'][$key]['content'] = Helper::showMessage($message['content']);
            }
        }

        $pagination = new LengthAwarePaginator($messages['data'], $messages['meta']['total'], $perPage);

        return $this->response($pagination);
    }

    private function findSourcePosition($commodityID)
    {
        $items = BulkStorageBoxItem::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->where('commodity_id', $commodityID)
            ->where('mounted_count', '>', 0)
            ->get();

        $containerIds = [];

        if (count($items) > 0) {
            foreach ($items as $item) {
                $box = $item->box;
                $containerIds[] = $box->container_id;
            }
        } else {
            //如果根据box查不到 则到日志里查询
            $logs = BulkWarehouseInventoryLog::query()->where('event', InventoryLog::EVENT_BULK_STORAGE_CHANGE)
                ->whereRaw("meta::json->>'change-type' = 'outbound'")
                ->whereRaw("meta::json->>'commodity_id'=?", $commodityID)
                ->get();

            foreach ($logs as $log) {
                $containerIds[] = $log->meta['container_id'];
            }
//            dd($containerIds);
        }

        $containerIds = collect($containerIds)->unique();
        $sourceContainers = [];

        foreach ($containerIds as $pid) {
            $containerId = $pid;
            $warehouseId = 1;

            if (is_numeric($pid)) {
                $container = BulkWarehouseStorage::find($pid);
                $containerId = $container->container_id;
                $warehouseId = $container->warehouse_id;
            }

            $sourceContainers[] = $containerId . "($warehouseId)";
        }

        return implode(' ', collect($sourceContainers)->unique()->all());
    }

    protected function read($id)
    {
        $message = app('message_server')->getMessage($id, $this->currentUserIdentification());

        try {
            if ($message['status'] ?? 'unread' == 'unread') {
                app('message_server')->readMessage($this->currentUserIdentification(), $id);
            }
        } catch (\Exception $e) {
        }

        return $message;
    }

    protected function markAllAsRead()
    {
        try {
            app('message_server')->readAllMessage($this->currentUserIdentification());
        } catch (\Exception $e) {
        }

        $response = app('message_server')->getUnreadMessageCount($this->currentUserIdentification());
        $unreadMessageCount = $response ? $response['data'] : 0;

        return $this->response([
            'unreadMessageCount' => $unreadMessageCount,
        ], '全部标记为阅读成功');
    }

    /**
     * 批量设置全部消息为已读
     * @return \Illuminate\Http\JsonResponse
     */
    public function readAllBatch()
    {
        try {
            app('message_server')->readAllMessageBatch($this->currentUserIdentification());
        } catch (\Exception $e) {
        }

        $response = app('message_server')->getUnreadMessageCount($this->currentUserIdentification());
        $unreadMessageCount = $response ? $response['data'] : 0;

        return $this->response([
            'unreadMessageCount' => $unreadMessageCount,
        ], '全部标记为阅读成功');
    }

    public function show($id)
    {
        $message = $this->read($id);

        return $this->response($message);
    }

    protected function currentUserIdentification()
    {
        return $this->currentUser()->messageIdentification();
    }

    protected function currentUser()
    {
        return \Auth::user();
    }

    protected function viewNamespace()
    {
        return 'home.messages';
    }

    public function destroyStorage(Request $request, $type, $planid, $id)
    {
        if ($type != 1) {
            $storage = BulkStorageBox::where('tracking_no', $planid)->first();
            $storage->delete();
        }

        $message = app('message_server')->getMessage($id, $this->currentUserIdentification());

        try {
            if ($message['status'] ?? 'unread' == 'unread') {
                app('message_server')->readMessage($this->currentUserIdentification(), $id);
            }
        } catch (\Exception $e) {
        }

        return $this->response();
    }
}
