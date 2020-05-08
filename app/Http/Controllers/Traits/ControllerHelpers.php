<?php

namespace App\Http\Controllers\Traits;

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

    protected function findResourceById($id)
    {
        return $this->chainResourceQuery($this->getResourceQuery())->find($id);
    }
}
