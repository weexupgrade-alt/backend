<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\CommodityMergePreprocessController\BatchConfirmCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\CancelCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\ConfirmCommodityPlanRequest;
use App\Http\Requests\Admin\CommodityMergePreprocessController\StoreCommodityPlanRequest;
use App\Http\Requests\Traits\AdminCommoditiesController\IndexRequest;
use App\PendingCommodity;
use App\Services\CommodityMerge\BaseData;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CommodityMergePreprocessController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    public function __construct()
    {
        parent::__construct();

        // 当前用户如果是非超级管理员角色，则提示功能已停用
        if (!AdminUser::isSuperAdmin() && 'GET' != request()->getMethod()) {
            throw new LogicException('该功能已停用', 422);
        }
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
        $planType = $request->input('planType');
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

        if ($planType) {
            $query = $query->where('plan_type', $planType);
        }

        if ($barCode) {
            $queryBarCode = explode(',', $barCode);
            if (count($queryBarCode) > 1) {
                $query = $query->where(function (Builder $query) use ($queryBarCode) {
                    $query->whereIn('from_SKU', $queryBarCode)
                        ->orWhereIn('from_barCode', $queryBarCode)
                        ->orWhereHas('toCommodity', function (Builder $query) use ($queryBarCode) {
                            $query->bySKU($queryBarCode); /** @phpstan-ignore-line */
                        });
                });
            } else {
                $qBarCode = array_pop($queryBarCode);
                $query = $query->where(function (Builder $query) use ($qBarCode) {
                    $query->where('from_SKU', $qBarCode)
                        ->orWhere('from_barCode', $qBarCode)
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

        $commodityPlans = $query->orderBy('id', 'desc')
            ->paginate(50);

        return $this->response($commodityPlans);
    }
}
