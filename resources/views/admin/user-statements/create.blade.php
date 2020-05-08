@extends('layouts.admin')

@section('content')
    @component('components.content-page', ['title' => __('menu.user-charge')])
        @component('components.box')
            <user-statement-form></user-statement-form>
        @endcomponent
    @endcomponent
@endsection
