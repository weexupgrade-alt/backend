@if ($paginator->hasPages())
    <ul class="ant-pagination ant-table-pagination" style="background-color:#ffffff;padding:10px;">
        <li class="@if ($paginator->onFirstPage()) ant-pagination-disabled @endif ant-pagination-prev">
            <a href="{{ $paginator->previousPageUrl() }}" class="ant-pagination-item-link">
                &laquo;
            </a>
        </li>

        {{-- Pagination Elements --}}
        @foreach ($elements as $element)
            {{-- "Three Dots" Separator --}}
            @if (is_string($element))
                <li class="ant-pagination-jump-next ant-pagination-jump-next-custom-icon">
                    <a class="ant-pagination-item-link">
                        <div class="ant-pagination-item-container">
                        <span class="ant-pagination-item-ellipsis">{{$element}}</span>
                        </div>
                    </a>
                </li>
            @endif

            {{-- Array Of Links --}}
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <li class="ant-pagination-item ant-pagination-item-active">
                            {{$page}}
                        </li>
                    @else
                        <li class="ant-pagination-item">
                            <a href="{{ $url }}">{{$page}}</a>
                        </li>
                    @endif
                @endforeach
            @endif
        @endforeach

        <li class="@if ($paginator->hasMorePages()) ant-pagination-disabled @endif ant-pagination-next">
            <a href="{{ $paginator->nextPageUrl() }}" class="ant-pagination-item-link">
                &raquo;
            </a>
        </li>
    </ul>
@endif
