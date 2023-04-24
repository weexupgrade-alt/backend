<?php

namespace App\Http\Controllers\Traits;

trait ChainQuerySearch
{
    public function chainQueryFromSearch($query, $search, $opLimitList = [])
    {
        // search-equals-user_id=
        // search-$op-$k=$v
        // search-relates-$k|$col1,$col2=$v  -> relates k's fields col1 or col2 equals v
        foreach ($search ?? [] as $key => $v) {
            if (!str_contains($key, "-")) {
                continue;
            }

            list($temp, $op, $k) = explode('-', $key);

            if (isset($temp) && $temp == 'search') {
                //如果某个op下有限制名单，则只有限制名单内的字段才可以搜索
                if (isset($opLimitList[$op]) && !in_array($k, $opLimitList[$op])) {
                    continue;
                }

                if ($op == 'like' && isset($v)) {
                    $query->where($k, 'like', '%' . $v . '%');
                }

                if ($op == 'equals' && isset($v)) {
                    if ($k == 'state' && $v == 'deleted') {
                        continue; //如果是查询删除的数据，不在 trait 来处理，因为可能影响到其他 model，在各自的 model 中处理
                    } else {
                        $query->where($k, $v);
                    }
                }

                if ($op == 'relates' && isset($k) && isset($v)) {
                    list($relate, $field) = explode('|', $k);
                    $query->whereHas($relate, function ($subQuery) use ($field, $v) {
                        $fields = explode(',', $field);
                        foreach ($fields as $index => $f) {
                            if ($index == 0) {
                                $subQuery->where($f, $v);
                            } else {
                                $subQuery->orWhere($f, $v);
                            }
                        }
                    });
                }

                // search-relatesMultiEquals-$relate|$field=$v1,$v2,$v3...
                if ($op == 'relatesMultiEquals' && isset($k) && isset($v)) {
                    $values = explode(',', $v);
                    if (count($values) < 1) {
                        continue;
                    }
                    list($relate, $field) = explode('|', $k);
                    $query->whereHas($relate, function ($subQuery) use ($field, $values) {
                        $subQuery->whereIn($field, $values);
                    });
                }

                // search-multiEquals-$k=$v1,$v2,$v3...
                // search-multiEquals-$k1/$k2=$v1,$v2,$v3...
                if ($op == 'multiEquals' && isset($k) && isset($v)) {
                    $values = explode(',', $v);
                    if (count($values) < 1) {
                        continue;
                    }

                    if (strpos($k, '/')) {
                        list($k1, $k2) = explode('/', $k);

                        $query->where(function ($_query) use ($k1, $k2, $v) {
                            $_query->whereIn($k1, $v)->orWhereIn($k2, $v);
                        });
                    } else {
                        $query->whereIn($k, $values);
                    }
                }
            }
        }

        return $query;
    }
}
