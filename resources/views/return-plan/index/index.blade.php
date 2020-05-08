@extends('layouts.return')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{ __('menu.dashboard') }}
        @endslot

        @component('components.box')
            @component('partials.resource-list-table', [
              'resources' => $messages,
              'columns' => [
                    [
                        'title' => '总览',
                        'html' => true,
                        'render' => function($item) {
                            return $item;
                        }
                    ]
                ]
             ])
            @endcomponent
        @endcomponent
    @endcomponent
@endsection