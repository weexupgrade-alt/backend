@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('修改包材')])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 20px;">
                <form action="{{ route($routeNameSpace . '.update', $material) }}" method="POST" class="form-horizontal">
                    {{ method_field('PATCH') }}
                    @include('admin.packing-materials.form', ['material' => $material])
                </form>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection