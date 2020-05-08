<div class="ant-card" style="height: 100%;">
    <div class="ant-card-body" style="padding: 0px;">
        <div class="ant-table-wrapper">
            <div class="ant-spin-nested-loading">
                <div class="ant-spin-container">
                    <div class="ant-table ant-table-default ant-table-scroll-position-left">
                        <div class="ant-table-content">
                            <div class="ant-table-body">
                                <table>
                                    <thead class="ant-table-thead">
                                        <tr>
                                        @foreach($columns as $column)
                                            @if(!isset($column['show']) || (isset($column['show']) && call_user_func($column['show'])))
                                                <th @if(isset($column['width'])) style="@if(isset($column['fixed-width']))width @else min-width @endif:{{$column['width']}}" @endif>
                                                    @if(isset($column['html']))
                                                        {!! $column['title'] !!}
                                                    @else
                                                        {{ $column['title'] }}
                                                    @endif
                                                </th>
                                            @endif
                                        @endforeach

                                        @if(isset($actions))
                                            <th>{{ trans('app.operation') }}</th>
                                        @endif
                                        </tr>
                                    </thead>
                                    <tbody class="ant-table-tbody">
                                    @foreach($resources as $resource)
                                        <tr class="">
                                            @foreach($columns as $column)
                                                @if(!isset($column['show']) || (isset($column['show']) && call_user_func($column['show'])))
                                                    @if(isset($column['key']))
                                                        <td @if(isset($column['width'])) style="white-space: initial !important;" @endif>
                                                            {{ $resource->getAttribute($column['key']) }}
                                                        </td>
                                                    @else
                                                        <td @if(isset($column['width'])) style="white-space: initial !important;" @endif>
                                                            {!! call_user_func($column['render'], $resource) !!}
                                                        </td>
                                                    @endif
                                                @endif
                                            @endforeach

                                            @if(isset($actions))
                                                <td>{!! str_replace('$resourceId', $resource->id ?? $resource['id'], urldecode($actions)) !!}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>