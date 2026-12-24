<?php

namespace App\Models;

use App\Enums\QcResponseType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QcChecklistTemplateItem extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'qc_checklist_template_id',
        'question',
        'description',
        'response_type',
        'is_required',
        'acceptance_criteria',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_type' => QcResponseType::class,
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<QcChecklistTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(QcChecklistTemplate::class, 'qc_checklist_template_id');
    }
}
