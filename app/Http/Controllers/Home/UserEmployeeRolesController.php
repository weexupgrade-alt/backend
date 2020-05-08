<?php

namespace App\Http\Controllers\Home;

use App\UserEmployeeRole;

class UserEmployeeRolesController extends BaseResourcesController
{
    protected $viewNameSpace = 'home.resources';
    protected $formView = 'home.user-employee-roles._form';
    protected $resourceModelName = UserEmployeeRole::class;

    protected $columns = [
        [
            'title' => '名称',
            'key' => 'name'
        ],
        [
            'title' => '创建时间',
            'key' => 'created_at'
        ]
    ];

    public function handleRequestData($requestData)
    {
        $user = $this->user;

        return array_merge($requestData, [
            'user_id' => $user->id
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
