<?php

namespace App\Services\DataType\Scopes;

use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class OutboundOrderTypeScope implements Scope
{
    /**
     * @throws \Exception
     */
    public function apply(Builder $builder, Model $model)
    {
        $builder->whereIn('order_type', OutboundOrder::supportOrderTypes());
    }
}
