{{--
    Private attachments list + upload form.
    Params: $attachable (model with attachments() morphMany), $parentSlug ('transfer-in'|'transfer-in-item'|'stock-dispute'), $canUpload (bool)
--}}
@php
    $user = auth()->user();
    $canDeleteAny = $user->can('attachments.manage');
    $canDeleteOwn = $user->can('attachments.delete') || $canDeleteAny;
@endphp

<div class="scm-card">
    <div class="p-3 border-bottom d-flex align-items-center justify-content-between">
        <h2 class="h6 mb-0">Attachments / evidence</h2>
        @if ($canUpload ?? false)
            <form method="POST" action="{{ route('attachments.store', [$parentSlug, $attachable->id]) }}" enctype="multipart/form-data" class="d-flex gap-2">
                @csrf
                <input type="file" name="file" class="form-control form-control-sm" style="max-width:280px" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                <button class="btn btn-sm btn-outline-primary" type="submit">Upload</button>
            </form>
        @endif
    </div>
    <div class="p-3">
        @if ($attachable->attachments->isEmpty())
            <p class="text-muted small mb-0">No attachments yet. PDF, JPG, PNG or WEBP up to 5 MB.</p>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($attachable->attachments as $a)
                    <li class="list-group-item px-0 d-flex align-items-center gap-2">
                        <i class="bi {{ $a->isPdf() ? 'bi-file-earmark-pdf text-danger' : 'bi-file-earmark-image text-primary' }}"></i>
                        <div class="flex-grow-1">
                            <div class="small fw-semibold">{{ $a->original_name }}</div>
                            <div class="text-muted" style="font-size:.75rem">
                                {{ strtoupper($a->mime_type) }} · {{ number_format($a->size / 1024, 1) }} KB
                                · {{ $a->uploader->name ?? 'System' }} · {{ $a->created_at->format('d M Y H:i') }}
                            </div>
                        </div>
                        <a href="{{ route('attachments.download', $a) }}" class="btn btn-outline-secondary btn-sm" title="Download"><i class="bi bi-download"></i></a>
                        @if ($canDeleteOwn && $a->deletionAllowed() && ((int) $a->uploaded_by === (int) $user->id || $canDeleteAny))
                            <button type="button" class="btn btn-outline-danger btn-sm" title="Delete"
                                data-confirm-action="{{ route('attachments.destroy', $a) }}" data-confirm-method="DELETE"
                                data-confirm-title="Delete attachment" data-confirm-message="Delete {{ $a->original_name }}?"
                                data-confirm-button="Delete" data-confirm-class="btn-danger"><i class="bi bi-trash"></i></button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @error('file')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
    </div>
</div>
