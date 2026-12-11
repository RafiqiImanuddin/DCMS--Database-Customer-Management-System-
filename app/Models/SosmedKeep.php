<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SosmedKeep extends Model
{
    use HasFactory;

    protected $table = 'sosmed_keeps';

    protected $guarded = ['id'];

    protected $casts = [
        'keep_timestamp' => 'datetime',
        'tanggal_input_ar' => 'datetime',
        'fu_h1_sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (SosmedKeep $keep): void {
            if (! Schema::hasColumn($keep->getTable(), 'kode_sosmed_norm')) {
                return;
            }

            $norm = User::normalizeKodeSosmed($keep->kode_sosmed ?: $keep->remarks);
            $keep->kode_sosmed_norm = $norm !== '' ? $norm : null;
        });
    }

    /**
     * Scope visibilitas data Format Keep berdasarkan role & kode admin sosmed user login.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return $query;
        }

        if (Schema::hasColumn($this->getTable(), 'kode_sosmed_norm')) {
            return $query->where('kode_sosmed_norm', $userNorm);
        }

        return $query->whereRaw('UPPER(TRIM(COALESCE(kode_sosmed, ""))) LIKE ?', ['%' . $userNorm . '%']);
    }

    /**
     * Cek apakah akun berhak membaca/mengubah baris Format Keep ini.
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

        $rowNorm = User::normalizeKodeSosmed($this->kode_sosmed_norm ?: ($this->kode_sosmed ?: $this->remarks));

        return $rowNorm !== '' && $rowNorm === $userNorm;
    }
}
