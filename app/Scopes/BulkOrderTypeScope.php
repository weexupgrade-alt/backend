<?php

namespace App\Scopes;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @deprecated
 */
class BulkOrderTypeScope implements Scope
{
    /**
     * @throws \Exception
     */
    public function apply(Builder $builder, Model $model)
    {
        Helper::deprecatedLog("BulkOrderTypeScope");
        $builder->whereIn('order_type', OutboundOrder::supportOrderTypes());
    }
}
