<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\Exceptions\LogicException;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\CommonLogic\CommonShelvesStorageLogic;
use App\Services\Business\InboundOrder\ShelvesStorage\Validator\ShelvesForStockTakeValidate;
use App\Services\Business\ServiceAbstract;

/**
 * 根据清点详情，进行储位推荐，获取推荐储位
 *  返回值具体可以查看 api fox文档。 https://app.apifox.com/link/project/3636588/apis/api-127136145
 */
class ShelvesForStockTakeService extends ServiceAbstract
{
    public array $rules = [
        ShelvesForStockTakeValidate::class,
    ];

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        return CommonShelvesStorageLogic::shelvesStorage($data);
    }
}
