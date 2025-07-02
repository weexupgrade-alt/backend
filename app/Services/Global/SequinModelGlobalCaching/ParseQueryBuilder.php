<?php

namespace App\Services\Global\SequinModelGlobalCaching;

trait ParseQueryBuilder
{
    /**
     * 判断当前查询的软删除状态
     *
     * @return string|null
     *      'without_trashed':剔除已被软删除
     *      'only_trashed':只获取已软删除
     *      'with_trashed':不区分软删除
     */
    protected function getSoftDeleteStatus(): string|null
    {
        // 获取模型的全局作用域
        $globalScopes = $this->getModel()->getGlobalScopes();

        if (isset($globalScopes[\Illuminate\Database\Eloquent\SoftDeletingScope::class])) {
            // 获取模型的软删除列名（默认是 deleted_at）
            // @phpstan-ignore-next-line
            $softDeleteColumn = $this->getModel()->getQualifiedDeletedAtColumn();
        } else {
            $softDeleteColumn = null;
        }

        // 获取查询的 where 条件
        $wheres = $this->toBase()->wheres;
        // 检查是否存在与 deleted_at 相关的条件
        foreach ($wheres as $where) {
            if (isset($where['column']) && $where['column'] === $softDeleteColumn) {
                if ($where['type'] === 'Null') {
                    return 'without_trashed'; // whereNull('deleted_at')
                } elseif ($where['type'] === 'NotNull') {
                    return 'only_trashed'; // whereNotNull('deleted_at')
                }
            }
        }

        // 检查是否应用了 SoftDeletingScope
        if (isset($globalScopes[\Illuminate\Database\Eloquent\SoftDeletingScope::class])) {
            // 如果有 SoftDeletingScope 且没有显式的 whereNotNull('deleted_at')，默认是 with_trashed
            return 'with_trashed';
        }

        // 如果没有 SoftDeletingScope且没有deleted_at 相关条件，说明没有使用软删除。返回 null
        return null;
    }

    /**
     * 解析 find查询 是否为无条件查询
     * @return bool 是否到缓存里查询
     */
    protected function isFindNoMoreWhereAndUseCache(): bool
    {
        if (!$this->checkBuildQueryOtherWhere()) {
            return false;
        }
        $wheres = $this->getQuery()->wheres;
        if (count($wheres) != 0) {
            return false;
        }
        return true;
    }

    /**
     * 解析 first查询 是否为有且只有支持缓存查询的 where条件
     *     如：where('id',1)
     * @return array|string[]|bool
     */
    protected function isFirstNoMoreWhereAndUseCache(): array|bool
    {
        if (!$this->checkBuildQueryOtherWhere()) {
            return false;
        }
        $wheres = $this->getQuery()->wheres;
        if (count($wheres) != 1) {
            return false;
        }

        $where = $wheres[0] ?? [];
        $firstCacheWhereColumn = $this->getFirstCacheWhereColumn();
        if (isset($where['column']) && in_array($where['column'], $firstCacheWhereColumn)) {
            $whereType = $where['type'] ?? '';
            $whereOperator = $where['operator'] ?? '';
            $whereBoolean = $where['boolean'] ?? '';
            $whereValue = $where['value'] ?? '';
            //且通过 where('指定缓存字段','值') 来查询时，才需要尝试从缓存中获取数据
            if ($whereType == 'Basic' && $whereOperator == '=' && $whereBoolean == 'and') {
                $whereValues = is_array($whereValue) ? $whereValue : [$whereValue];
                //最大只支持100个值，防止缓存数据过大
                if (count($whereValues) > 100) {
                    return false;
                }
                return $whereValues;
            }
        }
        return false;
    }

    /**
     * 解析 get查询 是否为有且只有支持缓存查询的 where条件
     *      如：where('id',22222)   whereIn('id',[111,222,333])
     * @return array|string[]|bool
     */
    protected function isGetNoMoreWhereAndUseCache(): array|bool
    {
        if (!$this->checkBuildQueryOtherWhere()) {
            return false;
        }
        $query = $this->getQuery();
        $wheres = $query->wheres;
        if (count($wheres) != 1) {
            return false;
        }
        $where = $wheres[0];
        $firstCacheWhereColumn = $this->getFirstCacheWhereColumn();
        if (isset($where['column']) && in_array($where['column'], $firstCacheWhereColumn)) {
            $whereType = $where['type'] ?? '';
            $whereOperator = $where['operator'] ?? '';
            $whereBoolean = $where['boolean'] ?? '';
            $whereValue = $where['value'] ?? '';
            $whereValues = $where['values'] ?? [];
            $checkAnd = ($whereType == 'Basic' && $whereOperator == '=' && $whereBoolean == 'and');
            $checkIn = ($whereType == 'In' && $whereBoolean == 'and' && is_array($whereValues));
            $checkInRaw = ($whereType == 'InRaw' && $whereBoolean == 'and' && is_array($whereValues));
            if ($checkAnd || $checkIn || $checkInRaw) {
                if ($checkAnd) {
                    $whereValues = [$whereValue];
                }
                //最大只支持100个值，防止缓存数据过大
                if (count($whereValues) > 100) {
                    return false;
                }
                return $whereValues;
            }
        } else {
            return false;
        }
        return false;
    }

    /**
     * 检查当前查询是否存在 where 查询条件其它的条件
     *      如：order  group by  having  limit  union
     * @return bool
     */
    private function checkBuildQueryOtherWhere(): bool
    {
        $query = $this->getQuery();
        if (!empty($query->columns)) {
            return false;
        }
        if (!empty($query->orders)) {
            return false;
        }
        if (!empty($query->groups)) {
            return false;
        }
        if (!empty($query->havings)) {
            return false;
        }
        if (!empty($query->aggregate)) {
            return false;
        }
        if (!empty($query->distinct)) {
            return false;
        }
        if (!empty($query->joins)) {
            return false;
        }
        if (!empty($query->unions)) {
            return false;
        }
        if ($query->limit && $query->limit != 1) {
            return false;
        }
        return true;
    }
}
