<?php
namespace App\Http\Controllers\Admin;

use App\Traits\ResourceController;

class BaseResourcesController extends BaseController
{
    protected $viewNameSpace = 'admin.resources';
    use ResourceController;
}
