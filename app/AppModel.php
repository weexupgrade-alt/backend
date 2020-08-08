<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

abstract class AppModel extends Model
{


    public function modelName()
    {
        $modelName = $this->getTable();

        return __('models.' . str_singular($modelName));
    }

    public function getValidateRules()
    {
        return [];
    }

    public function validate($data, $rules)
    {
        Validator::make($data, $rules)->validate();
    }

    public static function permissionNameOfAction($action)
    {
        $instance = new static();
        $key = $instance->getTable() . '-management';
        $actionName = $action . '-' . $instance->getTable();

        return $key . '.' . $actionName;
    }
}
