<?php

namespace App\Http\Controllers\Admin;

use App\AdminRole;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class AdminRolesController extends BaseResourcesController
{
    protected $resourceModelName = AdminRole::class;
    protected $formView = 'admin.admin-roles._form';

    protected $columns = [
        [
            'title' => 'name',
            'key' => 'name'
        ]
    ];
}
