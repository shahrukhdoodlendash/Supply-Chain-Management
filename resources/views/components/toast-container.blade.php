<div class="toast-container position-fixed bottom-0 end-0 p-3" id="scmToastContainer" style="z-index: 1090;"
    @if (session('success'))
        data-flash-success="{{ session('success') }}"
    @endif
    @if (session('warning'))
        data-flash-warning="{{ session('warning') }}"
    @endif
></div>
