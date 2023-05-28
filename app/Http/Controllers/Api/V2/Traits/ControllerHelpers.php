<?php

namespace App\Http\Controllers\Api\V2\Traits;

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
}
