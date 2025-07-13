<?php

namespace App\Http\Controllers;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller as BaseController;
use InvalidArgumentException;

class Controller extends BaseController
{
    use AuthorizesRequests;
    use DispatchesJobs;
    use ValidatesRequests;

    use ResponseJSON;

    public $compareNum = 100000;

    /**
     *  自定义分页
     * @param Builder $queryBuilder
     * @param int $currentPage
     * @param int $perPage
     * @param array $hiddenAttribute
     * @return mixed
     * @throws InvalidArgumentException
     * @throws BindingResolutionException
     */
    public function paginate(Builder $queryBuilder, int $currentPage = 1, int $perPage = 20, array $hiddenAttribute = [])
    {
        $explain = $queryBuilder->explain();
        $executionPlan = \array_flatten(\json_decode(\json_encode($explain), true));
        $total = (int)\array_first(
            \array_filter(
                \array_map(function ($value) {
                    preg_match('/rows=(\d+)/i', $value, $matches);
                    if (isset($matches[1])) {
                        return $matches[1];
                    }
                }, $executionPlan)
            )
        );

        if ($total > $this->compareNum) {
            $rows = $queryBuilder->offset(($currentPage - 1) * $perPage)->limit($perPage)->get();
        } else {
            $rows = $queryBuilder->paginate($perPage);
        }

        if ($rows->isNotEmpty() && !empty($hiddenAttribute)) {
            $rows->makeHidden($hiddenAttribute);
        }

        if ($total > $this->compareNum) {
            return new LengthAwarePaginator($rows, $total, $perPage, $currentPage);
        }

        return $rows;
    }

    /**
     * @deprecated
     * @return bool
     */
    public function isBulkRoute()
    {
        Helper::deprecatedLog("isBulkRoute");
        $routeName = request()->route()->getName();
        return str_contains($routeName, 'bulk');
    }
}
