<?php
namespace App\Http\Controllers\Traits;

trait ChainQuerySearch
{
    public function chainQueryFromSearch($query, $search)
    {
        /**
         * @var  $query \Illuminate\Database\Eloquent\Builder
         */
        foreach ($search['like'] ?? [] as $key => $value) {
            if (isset($value)) {
                $query->where($key, 'like', '%' . $value .'%');
            }
        }

        foreach ($search['equals'] ?? [] as $key => $value) {
            if (isset($value)) {
                $query->where($key, $value);
            }
        }

        foreach ($search['relates'] ?? [] as $key => $value) {
            if (isset($key) && isset($value)) {
                list($relate, $field) = explode('|', $key);
                $query->whereHas($relate, function ($subQuery) use ($field, $value) {
                    $subQuery->where($field, $value);
                });
            }
        }

        return $query;
    }
}
