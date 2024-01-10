<?php

namespace Tests\Feature\Service\Phpstan\Rule;

use App\AppModel;
use App\ShippingChannel;
use App\Warehouse;
use OwenIt\Auditing\Contracts\Auditable;

class ModelToArrayRule extends AppModel
{
    public function __construct()
    {
        json_encode(['a','b','c','d']);
        $a = ['d','f','g'];
        json_encode($a);
        $model = new Warehouse();
        json_encode($model); //json_encode can not call the toArray method of the model class
        json_encode($model->toArray()); //json_encode can not call the toArray method of the model class
        $model = new ShippingChannel();
        json_encode($model);
        json_encode($this->toArray());
    }
}
