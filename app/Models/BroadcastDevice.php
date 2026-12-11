<?php

namespace App\Models;

use App\Services\WatzapService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'user_id',
    'kode_sosmed_norm',
    'label',
    'session_key',
    'server_url',
    'api_key',
    'phone',
    'wa_name',
    'status',
    'connected_at',
    'is_active',
])]
class BroadcastDevice extends Model
{
    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Scope perangkat broadcast yang dimiliki akun user tertentu (Superadmin/Manager melihat semua).
     */
    public function scopeOwnedBy(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        if (! Schema::hasColumn($this->getTable(), 'user_id')) {
            return $query;
        }

        $userNorm = $user->normalizedKodeSosmed();

        return $query->where(function (Builder $q) use ($user, $userNorm): void {
            $q->where('user_id', $user->id);
            if ($userNorm !== '' && Schema::hasColumn($this->getTable(), 'kode_sosmed_norm')) {
                $q->orWhere('kode_sosmed_norm', $userNorm);
            }
        });
    }

    /**
     * Cek apakah user berhak mengelola (QR, reset, edit label, hapus) perangkat ini.
     */
    public function isManageableBy(?User $user): bool
    {
        if (! $user || $user->isGuest()) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isManager()) {
            return true;
        }

        if ($this->user_id !== null && (int) $this->user_id === (int) $user->id) {
            return true;
        }

        $userNorm = $user->normalizedKodeSosmed();

        return $userNorm !== '' && $this->kode_sosmed_norm !== null && $this->kode_sosmed_norm === $userNorm;
    }

    /**
     * Cek apakah user berhak memakai perangkat ini untuk mengirim broadcast.
     */
    public function isUsableForBroadcastBy(?User $user): bool
    {
        if (! $user || $user->isGuest()) {
            return false;
        }

        if ($user->canViewAllOperationalData() || $this->isManageableBy($user)) {
            return true;
        }

        // Perangkat global/shared tanpa pemilik khusus boleh dipakai fallback oleh admin bila diaktifkan
        return $this->user_id === null && ($this->kode_sosmed_norm === null || $this->kode_sosmed_norm === '');
    }

    public function effectiveUrl(?WatzapService $watzap = null): string
    {
        $custom = rtrim(trim((string) $this->server_url), '/');
        if ($custom !== '') {
            return $custom;
        }

        $svc = $watzap ?? app(WatzapService::class);

        return $svc->getBaileysBroadcastUrl() ?: $svc->getBaileysUrl();
    }

    public function effectiveApiKey(?WatzapService $watzap = null): string
    {
        $custom = trim((string) $this->api_key);
        if ($custom !== '') {
            return $custom;
        }

        $svc = $watzap ?? app(WatzapService::class);

        return $svc->getBaileysBroadcastApiKey() ?: $svc->getBaileysApiKey();
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    /**
     * Persist latest socket status returned by the Baileys bot endpoint.
     *
     * @param  array<string, mixed>  $status
     */
    public function syncStatus(array $status): void
    {
        $online = ! empty($status['online']);
        $phone = ! empty($status['phone']) ? preg_replace('/\D/', '', (string) $status['phone']) : $this->phone;
        $waName = ! empty($status['name']) ? (string) $status['name'] : $this->wa_name;

        $this->update([
            'status' => $online ? 'connected' : 'disconnected',
            'phone' => $phone ?: null,
            'wa_name' => $waName ?: null,
            'connected_at' => $online ? ($this->connected_at ?? now()) : $this->connected_at,
        ]);
    }
}
