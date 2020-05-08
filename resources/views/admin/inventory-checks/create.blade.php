@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => '创建盘点'])
        @component('components.box')
            <inventory-check-page></inventory-check-page>
        @endcomponent
    @endcomponent
@endsection