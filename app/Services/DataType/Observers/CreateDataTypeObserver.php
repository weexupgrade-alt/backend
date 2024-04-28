<?php

namespace App\Services\DataType\Observers;

use App\Services\DataType\DataTypeSelector;

class CreateDataTypeObserver
{
    public function creating($model)
    {
        $model->data_type = DataTypeSelector::createSelector(get_class($model));
    }
}
