@if ($paginator->hasPages())
    @once
        <style>
            .rp-pager { display: flex; flex: 1 1 100%; width: 100%; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; }
            .rp-pager-info { margin: 0; font-size: 13px; color: #64748b; }
            .rp-pager-info b { color: #0f172a; font-weight: 700; }
            .rp-pager-list { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0; padding: 0; list-style: none; }
            .rp-pager-list a, .rp-pager-list span {
                display: inline-flex; align-items: center; justify-content: center; gap: 4px;
                min-width: 36px; height: 36px; padding: 0 10px; border-radius: 10px;
                border: 1px solid #e2e8f0; background: #fff; color: #334155;
                font-size: 13px; font-weight: 700; line-height: 1; text-decoration: none;
                transition: background .15s, border-color .15s, color .15s;
            }
            .rp-pager-list a:hover { border-color: #0c4a6e; color: #0c4a6e; background: #f0f9ff; }
            .rp-pager-list .is-on span { background: #0c4a6e; border-color: #0c4a6e; color: #fff; }
            .rp-pager-list .is-off span { color: #cbd5e1; background: #f8fafc; cursor: not-allowed; }
            .rp-pager-list .rp-dots span { border-color: transparent; background: none; min-width: 20px; padding: 0; }
            html[data-theme="dark"] .rp-pager-info { color: #a3adba; }
            html[data-theme="dark"] .rp-pager-info b { color: #e8eef6; }
            html[data-theme="dark"] .rp-pager-list a, html[data-theme="dark"] .rp-pager-list span { background: #1a2029; border-color: #2c3440; color: #d5dee8; }
            html[data-theme="dark"] .rp-pager-list a:hover { background: #16304a; border-color: #3b82c4; color: #e0f2fe; }
            html[data-theme="dark"] .rp-pager-list .is-on span { background: #1d6fbf; border-color: #3b82f6; color: #fff; }
            html[data-theme="dark"] .rp-pager-list .is-off span { background: #151a21; color: #6b7685; }
            html[data-theme="dark"] .rp-pager-list .rp-dots span { background: none; border-color: transparent; color: #8b98a8; }
            @media (max-width: 560px) {
                .rp-pager { justify-content: center; }
                .rp-pager-list .rp-num:not(.is-on), .rp-pager-list .rp-dots { display: none; }
            }
        </style>
    @endonce
    <nav class="rp-pager" role="navigation" aria-label="Pages">
        <p class="rp-pager-info">
            @if (method_exists($paginator, 'total'))
                Showing <b>{{ $paginator->firstItem() }}</b> to <b>{{ $paginator->lastItem() }}</b> of <b>{{ $paginator->total() }}</b>
            @else
                Page <b>{{ $paginator->currentPage() }}</b>
            @endif
        </p>
        <ul class="rp-pager-list">
            @if ($paginator->onFirstPage())
                <li class="is-off"><span aria-disabled="true"><i class="bi bi-chevron-left"></i> Previous</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="bi bi-chevron-left"></i> Previous</a></li>
            @endif

            @isset($elements)
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="rp-dots"><span>{{ $element }}</span></li>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <li class="rp-num is-on"><span aria-current="page">{{ $page }}</span></li>
                            @else
                                <li class="rp-num"><a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a></li>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endisset

            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Next <i class="bi bi-chevron-right"></i></a></li>
            @else
                <li class="is-off"><span aria-disabled="true">Next <i class="bi bi-chevron-right"></i></span></li>
            @endif
        </ul>
    </nav>
@endif
