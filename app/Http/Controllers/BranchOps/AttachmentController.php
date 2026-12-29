<?php

namespace App\Http\Controllers\BranchOps;

use App\Enums\DisputeStatus;
use App\Enums\TransferInStatus;
use App\Http\Controllers\Concerns\AuthorizesWarehouseAccess;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\StockDispute;
use App\Models\TransferIn;
use App\Models\TransferInItem;
use App\Services\ActivityLogger;
use App\Services\AttachmentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private attachment upload/download/delete. Every request re-verifies
 * the parent record's warehouse access — files are never public.
 */
class AttachmentController extends Controller
{
    use AuthorizesWarehouseAccess;

    private const PARENT_MAP = [
        'transfer-in' => TransferIn::class,
        'transfer-in-item' => TransferInItem::class,
        'stock-dispute' => StockDispute::class,
    ];

    public function __construct(private readonly AttachmentService $attachments) {}

    /**
     * Upload evidence to a parent record.
     */
    public function store(Request $request, string $parentType, int $parentId): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('attachments.upload'), 403);

        $parent = $this->resolveParent($parentType, $parentId);
        $this->abortUnlessParentAccess($request, $parent);
        $this->assertParentAcceptsUploads($parent);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $attachment = $this->attachments->store($parent, $validated['file'], (int) $request->user()->id);

        $this->logUpload($attachment, $parent, $request);

        if ($request->expectsJson()) {
            return response()->json($attachment, 201);
        }

        return redirect()->back()->with('success', 'File uploaded.');
    }

    /**
     * Authorized private download.
     */
    public function download(Request $request, Attachment $attachment): StreamedResponse
    {
        abort_unless($request->user()->can('attachments.view'), 403);

        $parent = $attachment->attachable;
        abort_unless($parent instanceof Model && in_array(get_class($parent), self::PARENT_MAP, true), 404);
        abort_if(method_exists($parent, 'trashed') && $parent->trashed(), 404);

        $this->abortUnlessParentAccess($request, $parent);

        return $this->attachments->download($attachment);
    }

    /**
     * Delete an attachment — uploader or attachments.manage, plus
     * parent-state rules (verified TI evidence is add-only, closed
     * disputes are immutable).
     */
    public function destroy(Request $request, Attachment $attachment): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('attachments.delete') || $user->can('attachments.manage'), 403);

        $parent = $attachment->attachable;
        abort_unless($parent instanceof Model && in_array(get_class($parent), self::PARENT_MAP, true), 404);

        $this->abortUnlessParentAccess($request, $parent);

        // Only the uploader or an attachment manager may delete.
        abort_unless(
            (int) $attachment->uploaded_by === (int) $user->id || $user->can('attachments.manage'),
            403
        );

        abort_unless($this->attachments->canDeleteFrom($attachment), 403);

        $this->attachments->delete($attachment);

        $this->logDelete($attachment, $parent, $request);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Attachment deleted.']);
        }

        return redirect()->back()->with('success', 'Attachment deleted.');
    }

    // ------------------------------------------------------------------

    private function resolveParent(string $type, int $id): Model
    {
        $class = self::PARENT_MAP[$type] ?? null;
        abort_unless($class !== null, 404);

        return $class::query()->findOrFail($id);
    }

    /**
     * Warehouse access is checked against the owning branch: the TI
     * destination for TI/TI-item parents, warehouse_id for disputes.
     */
    private function abortUnlessParentAccess(Request $request, Model $parent): void
    {
        $warehouseId = match (true) {
            $parent instanceof StockDispute => (int) $parent->warehouse_id,
            $parent instanceof TransferInItem => (int) $parent->transferIn?->warehouse_id,
            $parent instanceof TransferIn => (int) $parent->warehouse_id,
            default => null,
        };

        abort_if($warehouseId === null, 404);

        $this->abortUnlessWarehouseAccess($request, $warehouseId);
    }

    /**
     * Upload rules: drafts accept uploads (they follow TI edit rules);
     * submitted TIs are immutable → no uploads; verified TIs are
     * add-only evidence (uploads allowed, deletes blocked downstream);
     * disputes accept uploads unless closed.
     */
    private function assertParentAcceptsUploads(Model $parent): void
    {
        if ($parent instanceof TransferIn) {
            abort_if($parent->status === TransferInStatus::Submitted, 403);
        }

        if ($parent instanceof TransferInItem) {
            abort_if($parent->transferIn?->status === TransferInStatus::Submitted, 403);
        }

        if ($parent instanceof StockDispute) {
            abort_if($parent->status === DisputeStatus::Closed, 403);
        }
    }

    private function logUpload(Attachment $attachment, Model $parent, Request $request): void
    {
        app(ActivityLogger::class)->log(
            'attachments',
            'upload',
            "Uploaded attachment {$attachment->original_name}.",
            $attachment,
            [
                'attachable_type' => $parent->getMorphClass(),
                'attachable_id' => $parent->getKey(),
                'size' => $attachment->size,
                'mime_type' => $attachment->mime_type,
            ]
        );
    }

    private function logDelete(Attachment $attachment, Model $parent, Request $request): void
    {
        app(ActivityLogger::class)->log(
            'attachments',
            'delete',
            "Deleted attachment {$attachment->original_name}.",
            $attachment,
            [
                'attachable_type' => $parent->getMorphClass(),
                'attachable_id' => $parent->getKey(),
            ]
        );
    }
}
