<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityPlan;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Database\Eloquent\Builder;

class CommodityMergePreprocessController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    public function pendingCommodities(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $name = $request->input('name');
        $categoryId = $request->input('categoryId');
        $userId = $request->input('userId');

        $query = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereRaw('(user_id, "SKU") IN (
                SELECT user_id, "SKU"
                FROM v2_commodities
                GROUP BY user_id, "SKU"
                HAVING COUNT(*) > 1
            )');

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);

            if (count($queryBarCode) > 1) {
                $query = $query->bySKU($queryBarCode);
            } else {
                $qBarCode = array_pop($queryBarCode);
                $query = $query->bySKU($qBarCode);
            }
        }

        if ($categoryId) {
            $query = $query->where('category_id', $categoryId);
        }

        if ($name) {
            $query = $query->where(function (Builder $query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            });
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $commodities = $query->orderBy('id')
            ->orderBy('SKU')
            ->paginate(50);

        return $this->response($commodities);
    }

    /**
     * 合并计划列表
     */
    public function commodityPlans(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $name = $request->input('name');
        $categoryId = $request->input('categoryId');
        $state = $request->input('state');
        $userId = $request->input('userId');

        $query = CommodityPlan::query()
            ->with([
                'fromCommodity',
                'toCommodity',
            ]);
        if ($userId) {
            $query = $query->where('user_id', $userId);
        }

        if ($state) {
            $query = $query->where('state', $state);
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);
            if (count($queryBarCode) > 1) {
                $query = $query->where(function (Builder $query) use ($queryBarCode) {
                    $query->whereHas('fromCommodity', function (Builder $query) use ($queryBarCode) {
                        $query = $query->bySKU($queryBarCode); /** @phpstan-ignore-line */
                    })
                    ->orWhereHas('toCommodity', function (Builder $query) use ($queryBarCode) {
                        $query->bySKU($queryBarCode); /** @phpstan-ignore-line */
                    });
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $query = $query->where(function (Builder $query) use ($qBarCode) {
                    $query->whereHas('fromCommodity', function (Builder $query) use ($qBarCode) {
                        $query->bySKU($qBarCode); /** @phpstan-ignore-line */
                    })
                    ->orWhereHas('toCommodity', function (Builder $query) use ($qBarCode) {
                        $query->bySKU($qBarCode); /** @phpstan-ignore-line */
                    });
                });
            }
        }

        if ($categoryId) {
            $query = $query->where(function (Builder $query) use ($categoryId) {
                $query->whereHas('fromCommodity', function (Builder $query) use ($categoryId) {
                    $query->where('category_id', $categoryId);
                })
                ->orWhereHas('toCommodity', function (Builder $query) use ($categoryId) {
                    $query->where('declareChineseName', $categoryId);
                });
            });
        }

        if ($name) {
            $query = $query->where(function (Builder $query) use ($name) {
                $query->whereHas('fromCommodity', function (Builder $query) use ($name) {
                    $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
                })
                ->orWhereHas('toCommodity', function (Builder $query) use ($name) {
                    $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
                });
            });
        }

        $commodityPlans = $query->orderBy('id')
            ->paginate(50);

        return $this->response($commodityPlans);
    }
}
