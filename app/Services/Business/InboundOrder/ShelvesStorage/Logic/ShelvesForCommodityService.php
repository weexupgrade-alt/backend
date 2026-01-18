<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\CommonLogic\CommonShelvesStorageLogic;
use App\Services\Business\InboundOrder\ShelvesStorage\Validator\ShelvesForCommodityValidate;
use App\Services\Business\ServiceAbstract;

/**
 * 根据具体产品来拿取系统推荐的储位。
 * 返回值具体可以查看 api fox文档。 https://app.apifox.com/link/project/3636588/apis/api-127136145
 */
class ShelvesForCommodityService extends ServiceAbstract
{
    public array $rules = [
        ShelvesForCommodityValidate::class
    ];

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        // 计算一下来源id
        $commodity = Commodity::query()->where('barCode', $data['barCode'])->first();
        $data['source_id'] = $commodity->id;
        return CommonShelvesStorageLogic::shelvesStorage($data);
    }
}
