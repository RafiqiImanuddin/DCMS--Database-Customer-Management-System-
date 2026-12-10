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
    'message_variants',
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
            'message_variants' => 'array',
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

    /**
     * Get all configured broadcast copy variants labeled A, B, C, etc.
     *
     * @return list<array{label: string, message: string}>
     */
    public function getMessageVariantsWithLabels(): array
    {
        $candidates = [(string) $this->message];
        foreach (($this->message_variants ?? []) as $extra) {
            $trimmed = trim((string) $extra);
            if ($trimmed !== '') {
                $candidates[] = $trimmed;
            }
        }

        $variants = [];
        foreach (array_values($candidates) as $idx => $content) {
            $variants[] = [
                'label' => chr(65 + $idx),
                'message' => $content,
            ];
        }

        return $variants;
    }

    /**
     * Rotate evenly through configured A/B/C message variants based on sequence index.
     *
     * @return array{label: string, message: string}
     */
    public function pickMessageVariant(int $sequenceIndex = 0): array
    {
        $variants = $this->getMessageVariantsWithLabels();
        $count = count($variants);
        if ($count <= 1) {
            return $variants[0] ?? ['label' => 'A', 'message' => (string) $this->message];
        }

        $idx = abs($sequenceIndex) % $count;

        return $variants[$idx];
    }

    /**
     * Get the count of recipients that have not been processed yet.
     */
    public function remainingTargetCount(): int
    {
        $processed = (int) $this->total_sent + (int) $this->total_failed;

        return max(0, (int) $this->total_recipients - $processed);
    }

    /**
     * Determine whether this batch has remaining recipients to resume.
     */
    public function isResumable(): bool
    {
        if (in_array((string) $this->status, ['completed', 'sent'], true)) {
            return false;
        }

        return $this->remainingTargetCount() > 0;
    }
}

