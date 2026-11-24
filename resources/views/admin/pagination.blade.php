{{--
    Page links for Admin Panel lists, in the site's style. Used with
    $paginator->links('admin.pagination'); Laravel fills in $paginator
    (current page, total…) and $elements (page numbers, with "…" gaps).
--}}
@if ($paginator->hasPages())
    <nav class="mt-8 flex flex-wrap items-center justify-between gap-6" aria-label="Pages">
        <p class="tech-label text-muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>

        <ul class="flex items-center gap-px border border-border bg-border">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="admin-page text-white/25" aria-disabled="true">Previous</span>
                @else
                    <a class="admin-page" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="admin-page text-white/35">{{ $element }}</span></li>
                @else
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page === $paginator->currentPage())
                                <span class="admin-page bg-red text-white" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="admin-page" href="{{ $url }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a class="admin-page" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
                @else
                    <span class="admin-page text-white/25" aria-disabled="true">Next</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
