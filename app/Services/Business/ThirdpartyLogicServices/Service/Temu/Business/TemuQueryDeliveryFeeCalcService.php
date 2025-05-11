<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business;

use App\Helper;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\Temu\TemuQueryDeliveryFeeCalcBatch;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use Illuminate\Validation\ValidationException;

class TemuQueryDeliveryFeeCalcService extends TemuService
{
    public static array $rules = [
        'cw_provider_code' => 'required|string',
        'cw_provider_name' => 'required|string',
        'cw_custom_code' => 'required|string',
        'platform' => 'required|string',
        'region_code' => 'nullable|string',
        'state_name' => 'nullable|string',
        'city_name' => 'nullable|string',
        'post_code' => 'required|alpha_dash',
        'batch_group_id' => 'required|string',
        'user_id' => 'required|numeric',
        'batch_order_info_list' => 'required|array',
        'batch_group_split' => 'required|array',
    ];

    /**
     * 保存 batchGroup批次组 以及 batch批次 数据
     * @param array $preData
     * @return TemuQueryDeliveryFeeCalc
     * @throws ValidationException
     */
    public static function store(array $preData): TemuQueryDeliveryFeeCalc
    {
        $preData = Helper::arrayKeyToSnake($preData);

        $rules = self::getValidateRules(self::$rules);
        $data = validator($preData, $rules)->validate();

        $feeCalc = new TemuQueryDeliveryFeeCalc($data);
        $feeCalc->save();

        foreach ($data['batch_group_split'] as $batchId => $batchOrder) {
            $data = Helper::arrayKeyToSnake($batchOrder['orderInfo']);
            $data['order_list'] = $batchOrder['splitOrder'];
            $data['batch_id'] = $batchId;
            $data['batch_group_id'] = $feeCalc->batch_group_id;
            $data['calc_id'] = $feeCalc->id;
            $data['user_id'] = $feeCalc->user_id;
            $batch = new TemuQueryDeliveryFeeCalcBatch($data);
            $batch->save();
        }
        return $feeCalc;
    }
}
