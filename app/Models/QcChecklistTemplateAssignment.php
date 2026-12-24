<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcChecklistTemplateAssignment extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'qc_checklist_template_id',
        'item_id',
    ];

    /**
     * @return BelongsTo<QcChecklistTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(QcChecklistTemplate::class, 'qc_checklist_template_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
