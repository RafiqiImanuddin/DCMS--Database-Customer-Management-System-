<?php

namespace App\Models;

use App\Services\WatzapService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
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
