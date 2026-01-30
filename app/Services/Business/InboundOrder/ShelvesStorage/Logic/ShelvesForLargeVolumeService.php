<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\Exceptions\LogicException;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\CommonLogic\CommonShelvesStorageLogic;
use App\Services\Business\InboundOrder\ShelvesStorage\Validator\ShelvesForLargeVolumeValidate;
use App\Services\Business\ServiceAbstract;

/**
 * 获取超大体积上架单储位推荐信息,
 * 主要是在推荐储位的时候，传递参数，进行超大储位的推荐
 */

class ShelvesForLargeVolumeService extends ServiceAbstract
{
    public array $rules = [
        ShelvesForLargeVolumeValidate::class
    ];

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        $data['isLarge'] = true;

        return CommonShelvesStorageLogic::shelvesStorage($data);
    }
}
