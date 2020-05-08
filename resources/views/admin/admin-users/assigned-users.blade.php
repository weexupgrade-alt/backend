@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{$adminUser->name}} {{ __('归属客户') }}
        @endslot

        @component('components.box')
          @component('partials.resource-list-table', [
              'resources' => $assignedUsers,
              'columns' => [
                  [
                      'title' => __('编号'),
                      'key' => 'id'
                  ],
                  [
                      'title' => __('姓名'),
                      'key' => 'name'
                  ]
              ]
          ])
            @slot('actions')
            @endslot
          @endcomponent
        @endcomponent
    @endcomponent
@endsection

@section('js')
<script>
$(function() {
  $('.action-button').click(function() {
      $.get($(this).data('href'), function (res) {
          bootbox.alert({
              size: 'large',
              title: '分成比例',
              message: res
          })
      });
  });
});
</script>
@endsection
