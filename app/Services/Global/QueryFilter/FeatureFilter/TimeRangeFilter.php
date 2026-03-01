<?php

namespace App\Services\Global\QueryFilter\FeatureFilter;

use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Helper;

/**
 * 统一列表页的三个月筛选逻辑（列表/导出共用）。
 */
class TimeRangeFilter
{
    /**
     * 解析时间范围并返回 [indexFrom, indexTo, exportFrom, exportTo, shouldApply]。
     * - 有 queryDateRange：校验跨度 ≤ 3 个月，按用户时间。
     * - 无 queryDateRange：
     *   - 有唯一字段/sku：列表全量；若 exportExcel 且 sku，则导出限定近 3 个月。
     *   - 都没有：默认近 3 个月。
     * shouldApply 仅表示列表是否需要应用时间范围。
     *
     * @param Request $request
     * @param string[] $uniqueKeys 唯一字段 key 列表（订单号、参考号等）
     * @param string[] $skuKeys sku 相关 key 列表
     * @return array{0: ?Carbon, 1: ?Carbon, 2: ?Carbon, 3: ?Carbon, 4: bool}
     * @throws LogicException
     */
    public function resolve(Request $request, array $uniqueKeys = [], array $skuKeys = ['sku', 'SKU', 'barCode']): array
    {
        $queryDateRange = $request->input('queryDateRange');

        // 如果用户有传递时间，不管用户有没有传递唯一字段或者sku， 都就按照用户的时间：
        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $startDate = trim($startDate);
            $endDate = trim($endDate);

            if ($this->isTimestamp($startDate) && $this->isTimestamp($endDate)) {
                $from = $this->parseTimestamp($startDate);
                $to = $this->parseTimestamp($endDate);

                $limit = $from->copy()->addMonthsNoOverflow(3);// 取三个月后的时间
                if ($to->gt($limit)) {
                    throw new LogicException(Helper::trans('exceptions.index.time-range-exceeded'));
                }
                return [$from, $to, $from, $to, true];
            }

            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            if ($from->floatDiffInMonths($to) > 3) {
                throw new LogicException(Helper::trans('exceptions.index.time-range-exceeded'));
            }
            return [$from, $to, $from, $to, true];
        }

        $hasUnique = $this->hasAnyFilledInput($request, $uniqueKeys);
        $hasSku = $this->hasAnyFilledInput($request, $skuKeys);
        $exportExcel = $request->input('exportExcel', false);


        // 有 sku 查询时且导出时，，列表页不限制时间，导出时限制近三个月：
        if ($hasSku && $exportExcel) {
            [$exportFrom, $exportTo] = $this->getDefaultDateRange();
            return [null, null, $exportFrom, $exportTo, false];
        }

        if ($hasUnique || $hasSku) {
            return [null, null, null, null, false];
        }

        // 没有唯一性字段和 sku 查询时，默认近三个月：
        [$from, $to] = $this->getDefaultDateRange();
        return [$from, $to, $from, $to, true];
    }


    /**
     * 获得默认三个月范围。
     * @return array{0: Carbon, 1: Carbon}
     */
    private function getDefaultDateRange(): array
    {
        $now = Carbon::now();
        $to = $now->copy()->endOfDay();
        $from = $now->copy()->subMonths(3)->startOfDay()->addDay();
        return [$from, $to];
    }

    /**
     * 是否有任意传值。
     * @param Request $request
     * @param string[] $keys
     * @return bool
     */
    private function hasAnyFilledInput(Request $request, array $keys): bool
    {
        foreach ($keys as $key) {
            $value = $request->input($key);
            if ($this->isFilled($value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 判断值是否非空。
     * @param mixed $value
     * @return bool
     */
    private function isFilled(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_array($value)) {
            return count($value) > 0;
        }

        return true;
    }

    /**
     * 判断是否为时间戳（秒/毫秒）。
     */
    private function isTimestamp(string $value): bool
    {
        return preg_match('/^\d{10}(\d{3})?$/', $value) === 1;
    }

    /**
     * 解析时间戳为 Carbon。
     */
    private function parseTimestamp(string $value): Carbon
    {
        $timestamp = (int)$value;
        if (strlen($value) === 13) {
            $timestamp = (int)floor($timestamp / 1000);
        }
        return Carbon::createFromTimestamp($timestamp);
    }
}
