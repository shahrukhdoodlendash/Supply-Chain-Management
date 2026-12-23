@props(['icon' => 'bi-inbox', 'title' => 'No records found', 'message' => 'Try adjusting your search or filter criteria, or create a new record.'])

<div class="text-center py-5 px-3">
    <div class="text-muted mb-2" style="font-size: 2rem;">
        <i class="bi {{ $icon }}"></i>
    </div>
    <h6 class="fw-semibold mb-1">{{ $title }}</h6>
    <p class="text-muted small mb-0">{{ $message }}</p>
    @if (isset($action))
        <div class="mt-3">{{ $action }}</div>
    @endif
</div>
