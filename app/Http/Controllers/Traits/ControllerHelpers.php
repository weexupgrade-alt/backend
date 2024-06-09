<?php

namespace App\Http\Controllers\Traits;

use App\Services\DataType\DataTypeSelector;

trait ControllerHelpers
{
    protected function chainResourceQuery($query)
    {
        return $query;
    }

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query();
    }

    protected function getResourceModel($data = [])
    {
        $modelName = $this->getResourceModelName();
        return new $modelName($data);
    }

    protected function getResourceModelName()
    {
        return \App\Commodity::class;
    }

    protected function routeNameSpace()
    {
        return 'home.commodities';
    }

    protected function findResourceById($id, $with = null, $withCount = null)
    {
        $query = $this->chainResourceQuery($this->getResourceQuery());

        if ($with) {
            $query = $query->with($with);
        }

        if ($withCount) {
            $query = $query->withCount($withCount);
        }

        return $query->find($id);
    }

    /**
     * 根据 getResourceModelName 模型类名返回对应的data_type 现只有2种类型 commodity 小包、bulk_commodity 大宗
     * @return string
     * @throws \Exception
     */
    protected function getResourceModelDataType()
    {
        return DataTypeSelector::selector($this->getResourceModelName());
    }
}
