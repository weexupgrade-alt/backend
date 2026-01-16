<?php

namespace App\Http\Controllers\Traits;

use App\Http\Requests\Admin\PackingMaterials\IndexRequest;
use App\Http\Requests\PackingMaterialsRequest;
use App\Http\Requests\Traits\PackingMaterialController\DestroyRequest;
use App\Http\Requests\Traits\PackingMaterialController\EditRequest;
use App\PackingMaterial;

trait PackingMaterialController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function __construct()
    {
        parent::__construct();
        view()->share('routeNameSpace', $this->routeNameSpace());
        view()->share('modelName', $this->getResourceModel()->modelName());
    }

    protected function getResourceModelName()
    {
        return PackingMaterial::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.packing-materials';
    }

    public function index(IndexRequest $request)
    {
        $currency = $request->input('currency');
        $materials = $this->getResourceQuery();
        if ($currency) {
            $materials->where('currency', $currency);
        }
        $materials = $materials->with('stock')->paginate(50);
        return $this->response($materials);
    }

    public function create()
    {
        $material = $this->getResourceModel();
        return $this->response($material);
    }

    public function store(PackingMaterialsRequest $request)
    {
        $data = $request->all();
        $material = $this->getResourceModel($data);
        $material->save();

        return $this->response(['redirect' => $this->routeNameSpace() . '.index']);
    }

    public function edit($id, EditRequest $request)
    {
        $material = $this->findResourceById($id);
        return $this->response($material);
    }

    public function update(PackingMaterialsRequest $request, $id)
    {
        $material = $this->findResourceById($id);
        $material->update($request->all());

        return $this->response();
    }

    public function destroy($id, DestroyRequest $request)
    {
        $material = $this->findResourceById($id);
        if ($material) {
            $material->delete();
        }

        return $this->response();
    }
}
