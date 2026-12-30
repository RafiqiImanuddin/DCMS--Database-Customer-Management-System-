<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

#[Fillable(['cross_selling_import_id', 'customer_vendor_code', 'customer_vendor_name', 'no_hp_customer', 'cabang', 'kode_sosmed', 'kode_sosmed_norm', 'item_code', 'dscription', 'first_order_date', 'last_order_date', 'transaction_count', 'total_quantity', 'total_value', 'average_gap_days', 'predicted_repeat_date', 'confidence', 'classification', 'period_label'])]
class RepeatOrderPrediction extends Model
{
    protected function casts(): array
    {
        return [
            'first_order_date' => 'date',
            'last_order_date' => 'date',
            'predicted_repeat_date' => 'date',
            'total_quantity' => 'decimal:4',
            'total_value' => 'decimal:2',
            'average_gap_days' => 'decimal:2',
        ];
    }

    public function crossSellingImport(): BelongsTo
    {
        return $this->belongsTo(CrossSellingImport::class);
    }

    /**
     * Seluruh riwayat log broadcast untuk pelanggan ini.
     */
    public function broadcastReports(): HasMany
    {
        return $this->hasMany(BroadcastReport::class, 'repeat_order_prediction_id');
    }

    /**
     * Riwayat broadcast yang berhasil terkirim ('sent') ke WhatsApp pelanggan.
     */
    public function sentBroadcastReports(): HasMany
    {
        return $this->hasMany(BroadcastReport::class, 'repeat_order_prediction_id')
            ->where('status', 'sent');
    }

    /**
     * Scope visibilitas Master Customer berdasarkan role & kode admin sosmed user login.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            // Fail-closed: akun non-manager tanpa Sales ID / Kode Sosmed tidak boleh melihat data customer akun lain
            return $query->whereRaw('1 = 0');
        }

        if (Schema::hasColumn($this->getTable(), 'kode_sosmed_norm')) {
            return $query->where('repeat_order_predictions.kode_sosmed_norm', $userNorm);
        }

        return $query;
    }

    /**
     * Cek apakah akun berhak mengakses atau mem-broadcast record Master Customer ini.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->canViewAllOperationalData()) {
            return true;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return false;
        }

        $rowNorm = User::normalizeKodeSosmed($this->kode_sosmed_norm ?: $this->kode_sosmed);

        return $rowNorm !== '' && $rowNorm === $userNorm;
    }

    public function getCategoryAttribute(): string
    {
        return \App\Support\BrandCategory::resolve($this->item_code);
    }

    public function getCustomerVendorNameAttribute(?string $value): string
    {
        $val = trim((string) $value);

        return $val !== '' ? $val : 'No Name';
    }
}
