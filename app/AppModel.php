<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

abstract class AppModel extends Model
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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

    public static function currencyFilter(array $options = [])
    {
        $filter = [
            'type' => 'select',
            'name' => 'currency',
            'label' => 'i18n_t_币种',
            'options' => 'enums.currency',
        ];
        return \array_merge($filter, $options);
    }


    public static function filterDate(string $label = null)
    {
        $filter = [
            'type' => 'date-range',
            'name' => 'queryDateRange',
            'label' => 'created_at',
            'delimiter' => ' - ',
            'ranges' => 'today,yesterday,7daysago,prevweek,thismonth,prevmonth,prevquarter',
            'format' => 'YYYY-MM-DD',
        ];

        if ($label) {
            $filter['label'] = $label;
        }
        return $filter;
    }

    public static function warehouseFilter(string $name = 'warehouseId', bool $withLabel = true, bool $required = false)
    {
        $label = '仓库';
        $filter = [
            'type' => 'select',
            'name' => $name,
            'label' => $label,
            'placeholder' => $label,
            'clearable' => true,
            'required' => $required,
            'options' => [],
        ];

        if (!$withLabel) {
            unset($filter['label']);
        }

        return $filter;
    }

    public static function shippingChannelFilter(string $name = 'queryChannel')
    {
        $filter = [
            'type' => 'select',
            'name' => $name,
            'label' => 'shipping_channel',
            'clearable' => true,
            'options' => [],
        ];

        return $filter;
    }
}
