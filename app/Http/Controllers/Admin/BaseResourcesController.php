<?php

namespace App\Http\Controllers\Admin;

use App\Traits\ResourceController;

class BaseResourcesController extends BaseController
{
    use ResourceController;

    protected $viewNameSpace = 'admin.resources';
}
