<?php

namespace App\Services\DataType\Scopes;

use App\Services\DataType\DataTypeSelector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class DataTypeScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        $className = get_class($model);
        $builder->where(
            'data_type',
            DataTypeSelector::selector($className)
        );
    }
}
