<?php

namespace App\Http\Controllers\Traits;

trait ControllerHelpers
{
    protected function response($data = [], $msg = '操作成功', $code = 200)
    {
        if (method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        return response()->json([
            'data' => empty($data) ? [] : $data,
            'message' => $msg,
            'code' => $code,
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }
    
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
