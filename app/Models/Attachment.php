<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use App\Enums\TransferInStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Attachment extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'uploaded_by',
    ];

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    /**
     * Parent-state deletion rule: verified TI evidence is add-only;
     * closed disputes are immutable. Uploader/permission checks are
     * enforced separately by the controller.
     */
    public function deletionAllowed(): bool
    {
        $parent = $this->attachable;

        if ($parent === null) {
            return false;
        }

        return match (true) {
            $parent instanceof StockDispute => $parent->status !== DisputeStatus::Closed,
            $parent instanceof TransferIn => $parent->status === TransferInStatus::Draft,
            $parent instanceof TransferInItem => $parent->transferIn?->status === TransferInStatus::Draft,
            default => false,
        };
    }
}
