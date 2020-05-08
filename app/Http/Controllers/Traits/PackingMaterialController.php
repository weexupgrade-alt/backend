<?php
namespace App\Http\Controllers\Traits;

use App\Http\Requests\PackingMaterialsRequest;
use App\PackingMaterial;

trait PackingMaterialController
{
    use ControllerHelpers;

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

    public function index()
    {
        $materials = $this->getResourceQuery()->paginate(50);
        return view('admin.packing-materials.index', compact('materials'));
    }

    public function create()
    {
        $material = $this->getResourceModel();
        return view('admin.packing-materials.create', compact('material'));
    }

    public function store(PackingMaterialsRequest $request)
    {
        $data = $request->all();
        $material = $this->getResourceModel($data);
        $material->save();

        return redirect()->route($this->routeNameSpace() . '.index')->with('message', '创建成功');
    }

    public function edit($id)
    {
        $material = $this->findResourceById($id);
        return view('admin.packing-materials.edit', compact('material'));
    }

    public function update(PackingMaterialsRequest $request, $id)
    {
        $material = $this->findResourceById($id);
        $material->update($request->all());

        return back()->with('message', '修改成功');
    }

    public function destroy($id)
    {
        $material = $this->findResourceById($id);
        $material->delete();
        return back()->with('message', '删除成功');
    }
}
