<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'title',
    'message',
    'image_url',
    'target_prediction_ids',
    'gateway_target',
    'redirect_to',
    'total_recipients',
    'total_sent',
    'total_failed',
    'delivery_rate',
    'status',
    'sent_at',
])]
class BroadcastBatch extends Model
{
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'target_prediction_ids' => 'array',
            'delivery_rate' => 'float',
            'total_recipients' => 'integer',
            'total_sent' => 'integer',
            'total_failed' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(BroadcastReport::class, 'broadcast_batch_id');
    }

    /**
     * Get the ordered list of target prediction IDs not yet reported in this batch.
     *
     * @return list<int>
     */
    public function getRemainingPredictionIds(): array
    {
        $targetIds = array_values(array_map('intval', $this->target_prediction_ids ?? []));
        if (empty($targetIds)) {
            return [];
        }

        $processedIds = $this->reports()
            ->whereNotNull('repeat_order_prediction_id')
            ->pluck('repeat_order_prediction_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->all();

        return array_values(array_diff($targetIds, $processedIds));
    }
}

