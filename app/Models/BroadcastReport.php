<?php

namespace App\Models;

use App\Support\DataMasker;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'user_id', 'repeat_order_prediction_id', 'broadcast_batch_id', 'broadcast_device_id',
    'sender_key', 'customer_vendor_code', 'phone_number', 'channel', 'message', 'image_url',
    'status', 'external_message_id', 'delivery_status', 'provider_response',
    'sent_at', 'delivered_at', 'read_at',
])]
class BroadcastReport extends Model
{
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(RepeatOrderPrediction::class, 'repeat_order_prediction_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BroadcastBatch::class, 'broadcast_batch_id');
    }

    public function broadcastDevice(): BelongsTo
    {
        return $this->belongsTo(BroadcastDevice::class, 'broadcast_device_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Ekstrak informasi nama label & nomor pengirim WhatsApp dari provider_response atau target batch.
     *
     * @param  array<int, BroadcastDevice>|null  $deviceMap
     * @return array{label: string, phone: ?string, display: string}
     */
    public function resolveSenderInfo(?array $deviceMap = null): array
    {
        $label = '';
        $phone = null;

        if (is_string($this->provider_response) && preg_match('/^\[Pengirim:\s*([^\]]+)\]/', $this->provider_response, $match)) {
            $raw = trim($match[1]);
            if (preg_match('/^(.*?)\s*\(\+?([0-9]{7,20})\)$/', $raw, $parts)) {
                $label = trim($parts[1]);
                $phone = $parts[2];
            } else {
                $label = $raw;
            }
        }

        if ($label === '') {
            $gatewayTarget = (string) ($this->batch?->gateway_target ?? '');
            if (str_starts_with($gatewayTarget, 'device:')) {
                $deviceId = (int) substr($gatewayTarget, 7);
                $device = $deviceMap !== null
                    ? ($deviceMap[$deviceId] ?? null)
                    : (Schema::hasTable('broadcast_devices') ? BroadcastDevice::find($deviceId) : null);

                if ($device) {
                    $label = $device->label;
                    $phone = $device->phone ?: null;
                }
            } elseif ($gatewayTarget === 'default') {
                $label = 'QR 1 — Gateway Utama';
                $cachedPhone = preg_replace('/\D/', '', (string) (cache()->get('baileys_bot_phone') ?: '')) ?: null;
                $phone = $cachedPhone;
            } elseif ($gatewayTarget === 'broadcast') {
                $label = 'QR 2 — Broadcast';
                $cachedPhone = preg_replace('/\D/', '', (string) (cache()->get('baileys_broadcast_phone') ?: '')) ?: null;
                $phone = $cachedPhone;
            }
        }

        if ($label === '') {
            $label = $this->user?->name ? 'Admin: '.$this->user->name : '-';
        }

        $displayPhone = $phone !== null && $phone !== '' ? DataMasker::maskPhone($phone) : null;
        $display = $displayPhone ? "{$label} (+{$displayPhone})" : $label;

        return [
            'label' => $label,
            'phone' => $displayPhone,
            'display' => $display,
        ];
    }
}
