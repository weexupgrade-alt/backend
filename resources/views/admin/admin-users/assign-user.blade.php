@extends('layouts.admin')

@section('content')
    @component('components.content-page')
        @slot('title')
            {{$admin->name}} {{ __('分配客户') }}
        @endslot

        @component('components.box')
            <div class="box-header with-border">
                {{ __('说明') }}：  {{ __('每次设置对当前页内用户有效，选中为分配用户，取消选中为撤销分配。归属于其他客户经理的客户不会显示，需要先撤销分配。') }}
            </div>

            <form class="form-inline" style="margin-bottom: 10px;">
                <div class="form-group">
                    <input type="text" class="form-control" placeholder="{{ __('attributes.user_id') }}" name="userId"
                           value="{{ $userId }}">
                </div>

                <div class="form-group">
                    <input type="text" class="form-control" placeholder="{{ __('attributes.username') }}"
                           name="username" value="{{ $username }}">
                </div>

                <div class="form-group">
                    <input type="text" class="form-control" placeholder="{{ __('attributes.phone') }}" name="phone"
                           value="{{ $phone }}">
                </div>

                <input type="hidden" value="commit" name="commit"/>
                <div class="form-group">
                    <button class="btn btn-primary">{{ __('actions.search') }}</button>
                </div>
            </form>

            <div class="row" style="margin-bottom: 10px;">
                <div class="col-sm-4">
                    <button class="btn btn-primary" id="assign-button">{{ __('设置归属') }}</button>
                </div>
            </div>

            @component('partials.resource-list-table', [
              'resources' => $users,
              'columns' => [
                [
                      'title' => '<input type="checkbox" id="check-all">',
                      'html' => true,
                      'render' => function($item) use ($admin) {
                          $checked = '';
                          if($item->admin_user && $item->admin_user->id == $admin->id){
                            $checked = 'checked';
                          }
                          if ($item->second_level_admin_id && $item->second_level_admin_id == $admin->id) {
                            $checked = 'checked';
                          }
                          return '<input class="user-checkbox" type="checkbox" data-user-id="' . $item->id . '" ' . $checked . '>';
                      }
                  ],
                [
                  'title' => __('attributes.user_id'),
                  'key' => 'id'
                ],
                [
                  'title' => __('attributes.username'),
                  'key' => 'username'
                ],
                [
                  'title' => 'Email',
                  'key' => 'email'
                ],
                [
                  'title' =>  __('attributes.phone'),
                  'key' => 'phone'
                ],
                [
                  'title' => __('attributes.name'),
                  'key' => 'name'
                ]
              ]])
            @endcomponent
            @include('components.paginate', ['resource' => $users])
        @endcomponent
    @endcomponent
@endsection

@section('js')
    <script>
        $(function () {
            $('#check-all').change(function (e) {
                var checked = e.target.checked;
                if (checked) {
                    $('.user-checkbox').prop('checked', true);
                } else {
                    $('.user-checkbox').prop('checked', false);
                }
            });

            $("#assign-button").click(function () {
                var url = window.location.href;
                var newUrl = updateQueryStringParameter(url, 'batchAssign', 'true');
                var checkedIds = $.map($('.user-checkbox:checked'), function(checkbox){
                    return $(checkbox).data('user-id');
                });
                var uncheckedIds = $.map($('.user-checkbox'), function(checkbox){
                    if(!$(checkbox).prop('checked')){
                        return $(checkbox).data('user-id');
                    }
                });
                newUrl = updateQueryStringParameter(newUrl, 'checkedIds', checkedIds);
                newUrl = updateQueryStringParameter(newUrl, 'unckeckedIds', uncheckedIds);
                window.location = newUrl;
            });
        })
    </script>
@endsection
