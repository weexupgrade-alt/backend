<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\UserEmployeesController\IndexRequest;
use App\Http\Requests\Home\UserEmployeesController\ShowRequest;
use App\UserEmployee;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserEmployeesController extends BaseController
{
    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = UserEmployee::query()->where('user_id', $this->user->id);

            return $next($request);
        });
    }

    public function handleRequestData($requestData)
    {
        $user = $this->user;

        return array_merge($requestData, [
            'user_id' => $user->id
        ]);
    }

    protected function getValidateRulesOnStore($rules)
    {
        return array_merge($rules, [
            'password' => 'required',
            'username' => [
                'required',
                Rule::unique('user_employees')->where(function ($query) {
                    $query->where('user_id', $this->user->id);
                })
            ]
        ]);
    }

    protected function getValidateRulesOnUpdate($rules, $id)
    {
        return array_merge($rules, [
            'username' => [
                'required',
                Rule::unique('user_employees')->where(function ($query) {
                    $query->where('user_id', $this->user->id);
                })->ignore($id),
            ]
        ]);
    }

    public function create()
    {
        $permissions = UserEmployee::getPermissionList();

        return $this->response(['permission_list' => $permissions]);
    }

    public function store(Request $request)
    {
        $data = $this->handleRequestData($request->all());

        $model = new UserEmployee();
        $rules = $this->getValidateRulesOnStore($model->getValidateRules());
        $model->validate($data, $rules);
        $data = array_filter($data, function ($value, $key) {
            if ('status' == $key) {
                return true;
            } else {
                return empty($value) ? false : true;
            }
        }, ARRAY_FILTER_USE_BOTH);
        $model->create($data);

        return $this->response();
    }

    public function update($id, Request $request)
    {
        $employee = $this->baseQuery->find($id);

        if (!$employee) {
            throw new LogicException(Helper::trans('user-employees.user-not-found', ['id' => $id]));
        }

        $data = $this->handleRequestData($request->all());

        // validation
        $model = new UserEmployee();
        $rules = $this->getValidateRulesOnUpdate([], $id);
        $model->validate($data, $rules);
        $data = array_filter($data, function ($value, $key) {
            if ('status' == $key) {
                return true;
            } else {
                return empty($value) ? false : true;
            }
        }, ARRAY_FILTER_USE_BOTH);
        $employee->update($data);
        return $this->response();
    }

    public function index(IndexRequest $request)
    {
        $username   = $request->input('username');
        $name       = $request->input('name');
        $id         = $request->input('id');
        $status     = $request->input('status');

        if ('true' == $status) {
            $status = true;
        } elseif ('false' == $status) {
            $status = false;
        }

        $employeesQuery = $this->baseQuery
        ->orderBy('id', 'desc');

        $username           && $employeesQuery = $employeesQuery->where('username', $username);
        $name               && $employeesQuery = $employeesQuery->where('name', $name);
        $id                 && $employeesQuery = $employeesQuery->where('id', $id);
        \is_bool($status)   && $employeesQuery = $employeesQuery->where('status', $status);

        $employees = $employeesQuery->paginate(request('perPage', 20));

        if ($employees->isNotEmpty()) {
            $hiddenAttribute = [
                'permissions',
                'permission_list'
            ];
            $employees->makeHidden($hiddenAttribute);
        }

        return $this->response($employees);
    }

    public function show($id, ShowRequest $request)
    {
        $employee = $this->baseQuery->find($id);

        if (!$employee) {
            throw new LogicException(Helper::trans('user-employees.user-not-found', ['id' => $id]));
        }

        return $this->response($employee);
    }

    public function destroy($id)
    {
        $employee = $this->baseQuery->find($id);

        if (!$employee) {
            throw new LogicException(Helper::trans('user-employees.user-not-found', ['id' => $id]));
        }
        $employee->delete();

        return $this->response([], Helper::trans('user-employees.destroy.delete-success'));
    }
}
