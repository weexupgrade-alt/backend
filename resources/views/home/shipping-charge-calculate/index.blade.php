@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => __('menu.shipping charge calculator')])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 0px;">
                <form  class="form-horizontal" method="POST" style="margin-top:20px;">
                    {{ csrf_field() }}
                    @include('components.form-item', [
                        'field' => __('目的国家代码'),
                        'name' => 'country_code',
                        'value' => old('country_code') ?? 'US'
                    ])

                    @include('components.form-item', [
                        'field' => __('目的地邮编'),
                        'name' => 'postal_code',
                        'value' => old('postal_code')
                    ])
                    @include('components.form-item', [
                    'field' => __('目的地州'),
                    'name' => 'state',
                    'value' => old('state')
                ])
                    @include('components.form-item', [
                        'field' => __('重量') . ' (g)',
                        'name' => 'weight',
                        'value' => old('weight')
                    ])
                    @include('components.form-item', [
                        'field' => __('长'). ' (cm)',
                        'name' => 'length',
                        'value' => old('length')
                    ])
                    @include('components.form-item', [
                        'field' => __('宽'). ' (cm)',
                        'name' => 'width',
                        'value' => old('width')
                    ])
                    @include('components.form-item', [
                        'field' => __('高'). ' (cm)',
                        'name' => 'height',
                        'value' => old('height')
                    ])
                    @include('components.form-submit-button', ['text' => __('提交'), 'position' => 'ant-col-sm-offset-7'])
                </form>

                @if(!is_null(session('res')))
                <table class="table">
                    <tr>
                        <th>{{ __('渠道名称') }}</th>
                        <th>{{ __('价格') }}</th>
                        <th>{{ __('说明') }}</th>
                    </tr>

                    @foreach(session('res') as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>
                            @if(count($row['errors']) > 0)
                                {{ __('不适用') }}
                            @else
                                {{ $row['price'] ?? __('不适用') }}
                            @endif
                        </td>
                        <td>
                            @if (count($row['errors']) == 0 && isset(config('shipping.tips')[$row['ename']]))
                                 {{ config('shipping.tips')[$row['ename']] }}
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
            @endif
        @endcomponent
    @endcomponent
@endsection