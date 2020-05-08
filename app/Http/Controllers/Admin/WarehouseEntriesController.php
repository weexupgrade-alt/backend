<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use Illuminate\Http\Request;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\WeChatService;
use App\WxUser;
use Carbon\Carbon;

class WarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    public function putAway(Request $request)
    {
        $entryId = $request->input('entryId');
        $barCode = $request->input('barCode');
        $boxId = $request->input('boxId');
        $searched = $request->input('commit');

        $warehouseEntry = null;
        $items = null;

        if ($searched) {
            $warehouseEntry = $this->getResourceQuery()->where(['entryId' => $entryId])->first();

            if (!$warehouseEntry) {
                $request->session()->flash('message', '未找到对应的入库单，请核对');
                $request->session()->flash('alert-class', 'danger');

                return redirect()->route('admin.warehouse-entries.put-away', [
                    'redirected' => 'redirected',
                    'entryId' => $entryId,
                    'barCode' => $barCode,
                    'boxId' => $boxId
                ]);
            }

            $items = $warehouseEntry->items()
                ->with('commodity')
                ->with('box.entry')
                ->whereHas('box', function ($query) use ($boxId) {
                    if ($boxId) {
                        $query->where('boxId', $boxId - 1);
                    }
                })
                ->whereHas('commodity', function ($query) use ($barCode) {
                    if ($barCode) {
                        $query->where('barCode', $barCode);
                    }
                })
                ->orderBy('id')
                ->get();
        }

        $putAwayGetUrl = $this->putAwayGetUrl();

        return view('admin.warehouse-entries.put-away', compact(
            'searched',
            'entryId',
            'barCode',
            'boxId',
            'warehouseEntry',
            'items',
            'putAwayGetUrl'
        ));
    }

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $commodities = $request->input('commodities');
        $entry = $this->findResourceById($id);
        $res = [];

        foreach ($commodities as $commodityData) {
            $commodity = Commodity::query()->find($commodityData['id']);
            $commodity->transferCount = $commodityData['count'];

            // 库存变更
            $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
            $manager->setExternalData(array_merge($commodityData, ['warehouse_id' => $entry->warehouse_id]));
            $manager->setMeta($entry->entryId);
            $manager->doInventory();
            $res[$commodity->id] = $manager->result;
        }

        $entry->state = 'on_shelves';
        $entry->save();

        MessageHelper::createEntryReceivedMessages($entry->user_id, $entry->entryId);

        try {
            $wxUser = WxUser::where('user_id', $entry->user_id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();

                $params = [
                    "first" => ["value" => '头程：' . $entry->entryId . "已上架"],
                    "keyword1" => ["value" => Carbon::now()->toDateTimeString()],
                    "keyword2" => ["value" => '3015 S Archer Ave']
                ];
                $templateId = config('weixin.template.warehousing_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::custom_logs('send_error', "Common:" . $exception->getMessage());
        }
        return response()->json($res);
    }
}
