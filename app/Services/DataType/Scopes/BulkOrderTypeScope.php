<?php

namespace App\Services\DataType\Scopes;

use App\BulkOutboundOrder;
use App\Services\DataType\DataTypeSelector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class BulkOrderTypeScope implements Scope
{
    /**
     * @throws \Exception
     */
    public function apply(Builder $builder, Model $model)
    {
        $builder->whereIn('order_type', BulkOutboundOrder::supportOrderTypes());
    }
}
