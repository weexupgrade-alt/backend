<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use Illuminate\Http\Request;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\WeChatService;
use App\WarehouseEntry;
use App\WxUser;
use Carbon\Carbon;

class WarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $commodities = $request->input('commodities');
        $entry = $this->findResourceById($id);
        $res = [];

        foreach ($commodities as $commodityData) {
            $commodity = Commodity::query()
                ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
                ->find($commodityData['id']);
            $commodity->transferCount = $commodityData['count'];

            // 库存变更
            $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
            $manager->setExternalData(array_merge($commodityData, ['warehouse_id' => $entry->warehouse_id]));
            $manager->setMeta($entry->entryId);
            $manager->doInventory();

            $res[$commodity->id] = $manager->result;
        }

        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
        $entry->save();

        MessageHelper::createEntryReceivedMessages($entry->user_id, $entry->entryId);

        try {
            $wxUser = WxUser::where('user_id', $entry->user_id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();

                $params = [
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

        return $this->response($res);
    }
}
