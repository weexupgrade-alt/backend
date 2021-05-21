<?php

namespace App\Http\Controllers\Traits;

trait ChainQuerySearch
{
    public function chainQueryFromSearch($query, $search)
    {
        // search-equals-user_id=
        // search-$op-$k=$v
        foreach ($search ?? [] as $key => $v) {
            if (!str_contains($key, "-")) {
                continue;
            }

            list($temp, $op, $k) = explode('-', $key);

            if (isset($temp) && $temp == 'search') {
                if ($op == 'like' && isset($v)) {
                    $query->where($k, 'like', '%' . $v . '%');
                }

                if ($op == 'equals' && isset($v)) {
                    $query->where($k, $v);
                }

                if ($op == 'relates' && isset($k) && isset($v)) {
                    list($relate, $field) = explode('|', $k);
                    $query->whereHas($relate, function ($subQuery) use ($field, $v) {
                        $fields = explode(',', $field);
                        foreach($fields as $index => $f) {
                            if ($index == 0) {
                                $subQuery->where($fields[0], $v);
                            } else {
                                $subQuery->orWhere($fields[$index], $v);
                            }
                        }
                    });
                }
            }
        }

        return $query;
    }
}
