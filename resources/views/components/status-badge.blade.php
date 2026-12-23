@props(['active', 'activeLabel' => 'Active', 'inactiveLabel' => 'Inactive', 'target' => null])

<span
    @if($target) data-status-badge="{{ $target }}" @endif
    class="scm-badge {{ $active ? 'scm-badge-success' : 'scm-badge-danger' }}"
>
    {{ $active ? $activeLabel : $inactiveLabel }}
</span>
