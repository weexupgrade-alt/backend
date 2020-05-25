@extends('layouts.home')

@section('content')
    @component('components.content-page', ['title' => 'API Token 管理'])
        @component('components.box')
        <div class="ant-card" style="height: 100%;">
            <div class="ant-card-body" style="padding: 0;">
                <table style="word-break:break-word;width:100%;">
                    <thead class="ant-table-thead">
                        <tr>
                            <th>平台</th>
                            <th>Token</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody class="ant-table-tbody">
                        <tr>
                            <td>至美通</td>
                            <td>
                                @if (Auth::user()->api_token)
                                    {{ Auth::user()->api_token }}
                                @endif
                            </td>
                            <td>
                                @if(!Auth::user()->api_token)
                                    <a data-method="post" href="{{ route('home.account.create-token') }}" class="ivu-btn ivu-btn-primary ivu-btn-small">生成Token</a>
                                @endif
                                <a href="{{ route('api-doc') }}" class="ivu-btn ivu-btn-primary ivu-btn-small" target="_blank">查看 API 文档</a>
                            </td>
                        </tr>
                        <tr>
                            <td>通途</td>
                            <td>{{ App\Services\ERP\TongToolService::getEncodeUserId(Auth::user()->id) }}</td>
                            <td>已生成</td>
                        </tr>
                        @if(!Auth::user()->erp_name || Auth::user()->erp_name == App\User::ERP_MABANG)
                        <tr>
                            <td>马帮{{ Auth::user()->erp_account_id }}</td>
                            <td>
                                @if (Auth::user()->erp_access_token)
                                    {{ Auth::user()->erp_access_token }}
                                @endif
                            </td>
                            <td>
                                @if (!Auth::user()->erp_access_token)
                                    <a href="{{ route('home.mabang.mabang-account') }}" class="ivu-btn ivu-btn-primary ivu-btn-small" target="_blank">授权</a>
                                @else
                                    已授权
                                @endif
                            </td>
                        </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
        @endcomponent
    @endcomponent
@endsection
