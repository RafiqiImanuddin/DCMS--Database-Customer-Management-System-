<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'broadcast_report_id',
    'broadcast_batch_id',
    'repeat_order_prediction_id',
    'user_id',
    'kode_sosmed',
    'kode_sosmed_norm',
    'customer_code',
    'customer_name',
    'phone_number',
    'cabang',
    'item_name',
    'campaign_title',
    'sender_display',
    'broadcast_message',
    'broadcasted_at',
    'status',
    'pic_name',
    'pic_phone',
    'feedback',
    'report_ar',
    'lose_reason',
    'last_reply_at',
    'last_reply_snippet',
    'broadcast_delivery_status',
    'broadcast_read_at',
    'last_follow_up_at',
    'next_follow_up_at',
])]
class CrmFollowUp extends Model
{
    /**
     * Daftar stage resmi pipeline CRM Follow-Up.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        'NEW',
        'RESPONDED',
        'ON PROGRESS HOT',
        'ON PROGRESS MEDIUM',
        'ON PROGRESS LOW',
        'WIN',
        'LOSE',
    ];

    protected function casts(): array
    {
        return [
            'broadcasted_at' => 'datetime',
            'broadcast_read_at' => 'datetime',
            'last_reply_at' => 'datetime',
            'last_follow_up_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(BroadcastReport::class, 'broadcast_report_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BroadcastBatch::class, 'broadcast_batch_id');
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(RepeatOrderPrediction::class, 'repeat_order_prediction_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope visibilitas data CRM:
     * - Superadmin, Manager, & Guest dapat melihat seluruh data CRM.
     * - Admin/User menyesuaikan kode admin sosmed masing-masing (atau user_id miliknya jika belum diisi).
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canViewAllCrm()) {
            return $query;
        }

        $normCode = User::normalizeKodeSosmed($user->kode_sosmed_norm ?: $user->kode_sosmed);

        if ($normCode !== '') {
            return $query->where(function (Builder $q) use ($normCode): void {
                $q->where('kode_sosmed_norm', $normCode)
                    ->orWhereRaw('UPPER(TRIM(COALESCE(kode_sosmed, ""))) LIKE ?', ['%' . $normCode . '%']);
            });
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * Periksa apakah user tertentu berhak mengakses atau memperbarui baris CRM ini.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->canViewAllCrm()) {
            return true;
        }

        $userNorm = User::normalizeKodeSosmed($user->kode_sosmed_norm ?: $user->kode_sosmed);
        if ($userNorm !== '') {
            $rowNorm = User::normalizeKodeSosmed($this->kode_sosmed_norm ?: $this->kode_sosmed);

            return $rowNorm !== '' && $rowNorm === $userNorm;
        }

        return (int) $this->user_id === (int) $user->id;
    }
}
