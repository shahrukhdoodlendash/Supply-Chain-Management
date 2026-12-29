<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\StockDispute;
use App\Models\TransferIn;
use App\Models\TransferInItem;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private file attachments stored on the local disk. All access is
 * mediated by authorized controller routes — files are never exposed
 * through public URLs.
 */
class AttachmentService
{
    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    /**
     * Directory segment per attachable model — keeps storage organized
     * and prevents path guessing across parent types.
     */
    private const DIRECTORY_MAP = [
        'transfer_in' => 'transfer-ins',
        'transfer_in_item' => 'transfer-in-items',
        'stock_dispute' => 'stock-disputes',
    ];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Store an uploaded file against a parent model.
     */
    public function store(EloquentModel $parent, UploadedFile $file, int $userId): Attachment
    {
        $this->assertValidFile($file);

        $directory = $this->directoryFor($parent);
        $extension = $this->safeExtension($file);
        $storedName = Str::uuid()->toString().'.'.$extension;
        $path = $file->storeAs($directory, $storedName, 'local');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'Unable to store the file.']);
        }

        $attachment = $parent->attachments()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $userId,
        ]);

        return $attachment;
    }

    /**
     * Authorized file download — caller must have already verified
     * permission + warehouse access on the parent record.
     */
    public function download(Attachment $attachment): StreamedResponse
    {
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type]
        );
    }

    /**
     * Delete the physical file and the record. Caller enforces policy
     * (uploader/manage permission + parent-state rules).
     */
    public function delete(Attachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }

    /**
     * Whether the parent record allows attachment deletion under the
     * domain rules (delegates to the model).
     */
    public function canDeleteFrom(Attachment $attachment): bool
    {
        return $attachment->deletionAllowed();
    }

    /**
     * Human directory name for the parent type.
     */
    private function directoryFor(EloquentModel $parent): string
    {
        $segment = match (true) {
            $parent instanceof TransferInItem => self::DIRECTORY_MAP['transfer_in_item'],
            $parent instanceof TransferIn => self::DIRECTORY_MAP['transfer_in'],
            $parent instanceof StockDispute => self::DIRECTORY_MAP['stock_dispute'],
            default => 'misc',
        };

        return 'attachments/'.$segment;
    }

    private function assertValidFile(UploadedFile $file): void
    {
        if ($file->getSize() !== null && $file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'File exceeds the 5 MB limit.']);
        }

        // Validate actual content, not just the client-supplied extension.
        $mime = $file->getMimeType();

        if ($mime === null || ! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Only PDF, JPG, PNG and WEBP files are allowed.',
            ]);
        }
    }

    private function safeExtension(UploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'bin',
        };
    }

    private function safeOriginalName(string $name): string
    {
        // Strip any path components and control characters.
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\p{L}\p{N}._\- ]+/u', '_', $name) ?? 'file';

        return mb_substr($name, 0, 200);
    }
}
