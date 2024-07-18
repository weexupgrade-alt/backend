<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\CommodityPlan;
use App\Http\Requests\Traits\CommoditiesController\IndexRequest;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CommodityMergePreprocessController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    /**
     * 待处理的商品列表
     */
    public function pendingCommodities(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $name = $request->input('name');
        $categoryId = $request->input('categoryId');

        $query = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereRaw('(user_id, "SKU") IN (
                SELECT user_id, "SKU"
                FROM v2_commodities
                GROUP BY user_id, "SKU"
                HAVING COUNT(*) > 1
            )')
            ->where('user_id', Auth::user()->id);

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

        $query = CommodityPlan::query()
            ->with([
                'fromCommodity',
                'toCommodity',
            ])
            ->where('user_id', Auth::user()->id);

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
