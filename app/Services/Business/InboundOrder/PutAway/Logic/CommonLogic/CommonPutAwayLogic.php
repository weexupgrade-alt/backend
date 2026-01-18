<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic\CommonLogic;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\External\WeChatService;
use App\WarehouseStorage;
use App\WxUser;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CommonPutAwayLogic
{
    /**
     * @param InboundOrder $entry
     * @return void
     */
    public static function inboundPutAwaySendWx($entry): void
    {
        try {
            $wxUser = WxUser::where('user_id', $entry->user_id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();

                $params = [
                    // @codingStandardsIgnoreLine
                    'first' => ['value' => '头程：' . $entry->entryId . '已上架'],
                    'keyword1' => ['value' => Carbon::now()->toDateTimeString()],
                    'keyword2' => ['value' => $entry->warehouse->getAddress()],
                ];
                $templateId = config('weixin.template.warehousing_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', 'Common:' . $exception->getMessage());
        }
    }

    public static function inboundPutAway($storageManager, $storageNumberList, $entry, $shelvesData, $stockTakeId, $isTransport)
    {
        $res = null;
        DB::transaction(function () use (
            &$res,
            $storageManager,
            $storageNumberList,
            $entry,
            $shelvesData,
            $stockTakeId,
            $isTransport
        ) {
            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehouseStorage::tryHoldJudge($shelvesData, $entry->warehouse_id, $isTransport);
            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_PUTAWAY,
                $entry->id,
                InboundOrder::class,
                \auth()->id(),
                $entry->warehouse_id,
                $shelvesData,
                $isTransport,
            );
            $res = $entry->runCharge([$shelvesData, $stockTakeId, $isTransport]);

            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $storageNumberList,
                $entry->warehouse_id,
                StorageManager::SOURCE_TYPE_PUTAWAY
            );
        });
        return $res;
    }
}
