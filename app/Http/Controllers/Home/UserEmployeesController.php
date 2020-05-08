<?php

namespace App\Http\Controllers\Home;

use App\UserEmployee;
use Illuminate\Validation\Rule;

class UserEmployeesController extends BaseResourcesController
{
    protected $viewNameSpace = 'home.resources';
    protected $formView = 'home.user-employees._form';
    protected $resourceModelName = UserEmployee::class;

    protected $columns = [
        [
            'title' => '名称',
            'key' => 'username'
        ],
        [
            'title' => '创建时间',
            'key' => 'created_at'
        ]
    ];

    protected function getIndexHeader()
    {
        return 'home.user-employees.header';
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

    protected function findResourceById($id)
    {
        return $this->getResourceModel()->where('user_id', $this->user->id)->where('id', $id)->first();
    }

    protected function chainIndexQuery($query)
    {
        return $query->where('user_id', $this->user->id);
    }
}
