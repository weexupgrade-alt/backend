<?php

namespace App\Http\Controllers\Traits;

trait ChainQuerySearch
{
    /**
     * 映射一下，各个条件分支的处理函数
     * 需要新增查询方法，在这里新增处理函数即可
     * @var array|string[]
     */
    private array $operationHandlers = [
        // search-like-name=zpc  == where('name', 'like', %zpc%);
        'like' => 'handleLikeQuery',
        // search-equals-name=zpc  == where('name', 'zpc');
        'equals' => 'handleEqualsQuery',
        'between' => 'handleBetweenQuery',
        // 以下逻辑直接查看源码更合适
        'relates' => 'handleRelatesQuery',
        'relatesMultiEquals' => 'handleRelatesMultiEqualsQuery',
        'relatesMultiFieldsEquals' => 'handleRelatesMultiFieldsEqualsQuery',
        'multiEquals' => 'handleMultiEqualsQuery',
    ];
    /**
     * 通用构建查询方法
     * @param $query
     * @param $request
     * @param $searchList 以 操作符 => ['传入字段|查询字段'] 的形式构建查询
     */
    public function chainQueryWithRequest($query, $request, $searchList)
    {
        foreach ($searchList as $op => $list) {
            foreach ($list as $key) {
                $key_search = $key;
                $key_input = $key;
                if (str_contains($key, '|')) {
                    list($key_input, $key_search) = explode('|', $key);
                }
                if ($request->has($key_input)) {
                    // 在做这里找到对应查询方式的映射函数开始进行处理
                    if (isset($this->operationHandlers[$op])) {
                        $handler = $this->operationHandlers[$op];
                        $this->$handler($query, $key_search, $request->input($key_input));
                    }
                }
            }
        }
        return $query;
    }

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

            if ($temp == 'search') {
                //如果某个op下有限制名单，则只有限制名单内的字段才可以搜索
                if (isset($opLimitList[$op]) && !in_array($k, $opLimitList[$op])) {
                    continue;
                }

                // 在做这里找到对应查询方式的映射函数开始进行处理
                if (isset($this->operationHandlers[$op])) {
                    $handler = $this->operationHandlers[$op];
                    $this->$handler($query, $k, $v);
                }
            }
        }

        return $query;
    }

    /**
     * 处理like操作
     */
    private function handleLikeQuery($query, $k, $v): void
    {
        if (isset($v)) {
            $query->where($k, 'like', '%' . $v . '%');
        }
    }

    /**
     * 处理 equals 操作
     */
    private function handleEqualsQuery($query, $k, $v): void
    {
        if (isset($v)) {
            if ($k == 'state' && $v == 'deleted') {
                return; //如果是查询删除的数据，不在 trait 来处理，因为可能影响到其他 model，在各自的 model 中处理
            } else {
                $query->where($k, $v);
            }
        }
    }

    /**
     * 处理 between 操作
     */
    private function handleBetweenQuery($query, $k, $v): void
    {
        if (str_contains($v, " - ")) {
            $query->whereBetween($k, explode(' - ', $v));
        }
    }

    /**
     * 处理 relates 操作
     */
    private function handleRelatesQuery($query, $k, $v): void
    {
        if (isset($v)) {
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
    }

    /**
     * 处理 relatesMultiEquals 操作
     * search-relatesMultiEquals-$relate|$field=$v1,$v2,$v3...
     */
    private function handleRelatesMultiEqualsQuery($query, $k, $v)
    {
        if (isset($v)) {
            $values = explode(',', $v);
            list($relate, $field) = explode('|', $k);
            $query->whereHas($relate, function ($subQuery) use ($field, $values) {
                $subQuery->whereIn($field, $values);
            });
        }
    }

    /**
     * 处理 relatesMultiFieldsEquals 操作
     * search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2=$v1,$v2,$v3...
     */
    private function handleRelatesMultiFieldsEqualsQuery($query, $k, $v)
    {
        if (isset($v)) {
            $values = explode(',', $v);
            list($relate, $field) = explode('|', $k);
            $query->whereHas($relate, function ($subQuery) use ($field, $values) {
                $fields = explode(',', $field);
                foreach ($fields as $index => $f) {
                    if ($index == 0) {
                        $subQuery->whereIn($f, $values);
                    } else {
                        $subQuery->orWhereIn($f, $values);
                    }
                }
            });
        }
    }

    /**
     * 处理 multiEquals 操作
     * search-multiEquals-$k=$v1,$v2,$v3...
     * search-multiEquals-$k1/$k2=$v1,$v2,$v3...
     */
    private function handleMultiEqualsQuery($query, $k, $v)
    {
        if (isset($v)) {
            $values = explode(',', $v);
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
