<?php

namespace App\Http\Controllers;

use App\Helper;
use Illuminate\Http\Request;


/**
 * @deprecated 该文件未发现有引用到
 * 在几个函数中记录了调用日志，届时根据日志确认进行删除
 */
abstract class ResourcesController
{
    protected $resourceModelName;
    protected $viewNameSpace;
    protected $columns;

    protected function getResourceModel()
    {
        $name = $this->resourceModelName;
        return new $name();
    }

    protected function canShow()
    {
        if (isset($this->canShow)) {
            return $this->canShow;
        }

        return true;
    }

    protected function canEdit()
    {
        if (isset($this->canEdit)) {
            return $this->canEdit;
        }

        return true;
    }

    protected function canDelete()
    {
        if (isset($this->canDelete)) {
            return $this->canDelete;
        }

        return true;
    }

    protected function canCreate()
    {
        if (isset($this->canCreate)) {
            return $this->canCreate;
        }

        return true;
    }

    protected function getViewNameSpace()
    {
        return $this->viewNameSpace;
    }

    protected function getResourceId()
    {
        return null;
    }

    protected function getResourceViewPath($viewName)
    {
        if (isset($this->formView)) {
            return $this->formView;
        }

        $modelName = $this->getResourceModel()->getTable();
        $namespace = $this->getViewNameSpace();

        $namespaceArray = explode('.', $namespace);
        $namespaceArray[count($namespaceArray) - 1] = $modelName;
        $namespaceArray[] = $viewName;

        return implode('.', $namespaceArray);
    }

    protected function getFormPath()
    {
        return $this->getResourceViewPath('_form');
    }

    /**
     * 获取当前列表元素的列
     * @return array
     */
    protected function getColumns()
    {
        return $this->columns;
    }

    protected function getViewOfAction($action)
    {
        $view = $this->getResourceViewPath($action);
        if (view()->exists($view)) {
            return $view;
        }

        return $this->getViewNameSpace() . '.' . $action;
    }

    protected function getIndexResources()
    {
        $query = $this->getResourceModel();
        $query = $this->chainIndexQuery($query);
        return $query->orderBy('id', 'desc')->paginate(15);
    }

    protected function chainIndexQuery($query)
    {
        return $this->chainResourceQuery($query);
    }

    protected function chainResourceQuery($query)
    {
        return $query;
    }

    public function index()
    {
        Helper::deprecatedLog('ResourcesController@index');
        $resources = $this->getIndexResources();

        $headerView = $this->getIndexHeader();

        return view($this->getViewOfAction('index'), [
            'model' => $this->getResourceModel(),
            'resources' => $resources,
            'columns' => $this->getColumns(),
            'header_view' => $headerView,
            'can' => [
                'create' => $this->canCreate(),
                'edit' => $this->canEdit(),
                'delete' => $this->canDelete(),
                'show' => $this->canShow(),
            ]
        ]);
    }

    public function create()
    {
        Helper::deprecatedLog('ResourcesController@create');
        return view($this->getViewOfAction('create'), [
            'model' => $this->getResourceModel(),
            'form_path' => $this->getFormPath(),
        ]);
    }

    public function edit($id)
    {
        Helper::deprecatedLog('ResourcesController@edit');
        if ($this->getResourceId()) {
            $id = $this->getResourceId();
        }

        $resource = $this->findResourceById($id);

        return view($this->getViewOfAction('edit'), [
            'model' => $this->getResourceModel(),
            'form_path' => $this->getFormPath(),
            'resource' => $resource
        ]);
    }

    public function show($id)
    {
        Helper::deprecatedLog('ResourcesController@show');
        if ($this->getResourceId()) {
            $id = $this->getResourceId();
        }

        $resource = $this->findResourceById($id);

        return view($this->getViewOfAction('show'), [
            'model' => $this->getResourceModel(),
            'resource' => $resource
        ]);
    }

    public function store(Request $request)
    {
        Helper::deprecatedLog('ResourcesController@store');
        $data = $this->data($request->all());

        // validation
        $model = $this->getResourceModel();
        $rules = $this->getValidateRulesOnStore($model->getValidateRules());
        $model->validate($data, $rules);

        $this->getResourceModel()->create($data);

        Helper::flashMessage('保存成功');
        return $this->redirectToIndex();
    }


    public function update($id, Request $request)
    {
        Helper::deprecatedLog('ResourcesController@update');
        if ($this->getResourceId()) {
            $id = $this->getResourceId();
        }

        $data = $this->data($request->all());

        // validation
        $model = $this->getResourceModel();
        $rules = $this->getValidateRulesOnUpdate($model->getValidateRules(), $id);
        $model->validate($data, $rules);

        $resource = $this->findResourceById($id);

        $resource->update($data);

        Helper::flashMessage('修改成功');
        return $this->redirectToIndex();
    }


    public function destroy($id)
    {
        Helper::deprecatedLog('ResourcesController@destroy');
        if ($this->getResourceId()) {
            $id = $this->getResourceId();
        }

        $resource = $this->findResourceById($id);
        if ($resource) {
            $resource->delete();
        }

        Helper::flashMessage('删除成功');
        return $this->redirectToIndex();
    }

    protected function getIndexHeader()
    {
        return null;
    }

    protected function getValidateRulesOnStore($rules)
    {
        return $rules;
    }

    protected function getValidateRulesOnUpdate($rules, $id)
    {
        return $rules;
    }

    /**
     * 获取表单上传的数据 并在此进行数据操作和转换
     *
     * @param $requestData array
     * @return array
     */
    protected function data($requestData)
    {
        $data = $this->handleRequestData($requestData);
        return $data;
    }

    protected function handleRequestData($data)
    {
        return $data;
    }

    protected function handleRequestDataOnUpdate($data)
    {
        return $data;
    }

    protected function handleRequestDataOnStore($data)
    {
        return $data;
    }

    protected function findResourceById($id)
    {
        $query = $this->chainResourceQuery($this->getResourceModel()->query());

        return $query->find($id);
    }

    protected function redirectToIndex()
    {
        return redirect()->route(Helper::getRouteOfAction('index'), \Route::current()->parameters);
    }
}
