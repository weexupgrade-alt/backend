@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '创建包材'])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <form action="{{ route($routeNameSpace . '.store') }}" method="POST" class="form-horizontal">
                    @include('admin.packing-materials.form', ['material' => $material])
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection