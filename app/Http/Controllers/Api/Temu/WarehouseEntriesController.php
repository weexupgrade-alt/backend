<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\Temu\TemuQueryEntries;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class WarehouseEntriesController extends TemuController
{
    /**
     * @desc  11.1 备货入库委托单创建接口
     * bg.certified.warehouse.stockapply.create
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function store(Request $request)
    {
        $data = $request->all();
        $data['user_id'] = auth()->id();

        // 保证接口幂等性判断
        $stockApplySn = Arr::get($data, 'stockApplySn', '');
        if (!TemuQueryEntries::where('stock_apply_sn', $stockApplySn)->exists()) {
            try {
                DB::transaction(function () use ($data) {
                    $temuEntry = TemuQueryEntryService::store($data);
                    $temuEntry->runEvent('accept');
                });
            } catch (Throwable $e) {
                $message = $e->getMessage();
                if ($e instanceof ValidationException) {
                    $message = join(',', $e->validator->errors()->all());
                }
                TemuNotify::responseError(self::WAREHOUSE_ENTRY_FAILED['msg'] . ':' . $message, $e);
                return [
                    'success' => false,
                    'errorCode' => self::WAREHOUSE_ENTRY_FAILED['code'],
                    'errorMsg' => self::WAREHOUSE_ENTRY_FAILED['msg'],
                    'result' => [
                        'stockApplySn' => $stockApplySn,
                    ],
                    'serverTime' => time()
                ];
            }
        }
        return [
            'success' => true,
            'errorCode' => 0,
            'errorMsg' => '',
            'result' => [
                'stockApplySn' => $stockApplySn,
            ],
            'serverTime' => time()
        ];
    }
}
