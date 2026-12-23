@props(['title', 'description' => null])

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h4 fw-semibold mb-1">{{ $title }}</h1>
        @if ($description)
            <p class="text-muted small mb-0">{{ $description }}</p>
        @endif
    </div>
    @if (isset($actions))
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>
