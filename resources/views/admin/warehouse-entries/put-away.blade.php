@extends('layouts.admin')

@section('content')
@component('components.content-page', ['title' => '头程入库'])
    @component('components.box')
        <warehouse-entry-scan-page entry-id="{{ request()->input('entryId') }}"></warehouse-entry-scan-page>
    @endcomponent
@endcomponent
@endsection