<?php

namespace App\Services;

use App\Models\BroadcastDevice;
use App\Models\BroadcastMedia;
use App\Models\BroadcastReport;
use App\Models\RepeatOrderPrediction;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppChat;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BroadcastService
{
    public function __construct(
        protected WatzapService $watzap
    ) {}

    /**
     * Kirim pesan broadcast ke satu target pelanggan menggunakan gateway tunggal, perangkat multi-sesi tertentu, atau rotasi otomatis.
     */
    public function send(
        RepeatOrderPrediction $prediction,
        string $message,
        int $userId,
        ?string $imageUrl = null,
        ?int $batchId = null,
        string $gatewayTarget = 'broadcast',
        int $sequenceIndex = 0
    ): BroadcastReport {
        // Spintax processing: {opsi1|opsi2|opsi3} jika diaktifkan
        $spintaxEnabled = Setting::get('broadcast_spintax_enabled', '1') === '1';
        $preparedMessage = $spintaxEnabled ? $this->processSpintax($message) : $message;

        // Personalize message placeholders
        $rawName = trim((string) $prediction->customer_vendor_name);
        $customerName = ($rawName !== '' && strcasecmp($rawName, 'No Name') !== 0) ? $rawName : 'Kak';
        $itemDesc = trim((string) ($prediction->dscription ?: ($prediction->item_code ?: 'produk')));
        $customerCode = trim((string) ($prediction->customer_vendor_code ?: ''));

        $personalizedMessage = str_replace(
            ['{nama}', '{nama_pelanggan}', '{item}', '{kode}'],
            [$customerName, $customerName, $itemDesc, $customerCode],
            $preparedMessage
        );

        $report = BroadcastReport::create([
            'user_id' => $userId,
            'repeat_order_prediction_id' => $prediction->id,
            'broadcast_batch_id' => $batchId,
            'customer_vendor_code' => $prediction->customer_vendor_code,
            'phone_number' => $prediction->no_hp_customer,
            'channel' => 'whatsapp',
            'message' => $personalizedMessage,
            'image_url' => $imageUrl,
            'status' => 'queued',
        ]);

        if (! $prediction->no_hp_customer) {
            $report->update([
                'status' => 'logged',
                'provider_response' => 'Nomor WhatsApp pelanggan belum tersedia. Pesan tersimpan sebagai laporan.',
            ]);

            return $report;
        }

        $isSpecificDevice = str_starts_with($gatewayTarget, 'device:');
        $isRotate = $gatewayTarget === 'rotate';
        $targetDevice = null;
        $perDeviceLimit = $this->getPerDeviceDailyLimit();

        if ($isSpecificDevice) {
            $deviceId = (int) substr($gatewayTarget, 7);
            $targetDevice = BroadcastDevice::find($deviceId);

            if (! $targetDevice || ! $targetDevice->is_active) {
                $report->update([
                    'status' => 'logged',
                    'provider_response' => 'Nomor WhatsApp Broadcast yang dipilih tidak ditemukan atau sedang nonaktif.',
                ]);

                return $report;
            }

            if ($userId) {
                $senderActor = User::find($userId);
                if ($senderActor && ! $targetDevice->isUsableForBroadcastBy($senderActor)) {
                    $report->update([
                        'status' => 'logged',
                        'provider_response' => "Akses ditolak: Nomor pengirim \"{$targetDevice->label}\" dimiliki admin lain.",
                    ]);

                    return $report;
                }
            }

            if ($targetDevice->effectiveUrl() === '') {
                $report->update([
                    'status' => 'logged',
                    'provider_response' => "URL Server Baileys untuk perangkat \"{$targetDevice->label}\" belum diisi.",
                ]);

                return $report;
            }

            $deviceKey = 'device:'.$targetDevice->id;
            $deviceStat = $this->getSenderCycleStats([$deviceKey])[$deviceKey] ?? null;
            if ($deviceStat && $deviceStat['remaining_quota'] < 1) {
                $report->update([
                    'status' => 'logged',
                    'broadcast_device_id' => $targetDevice->id,
                    'sender_key' => $deviceKey,
                    'provider_response' => "Batas kuota harian nomor \"{$targetDevice->label}\" ({$perDeviceLimit} pesan / 24 jam) sudah tercapai.",
                ]);

                return $report;
            }
        } elseif ($isRotate) {
            $senderActor = $userId ? User::find($userId) : null;
            $pool = $this->resolveRotationPool($senderActor);

            if ($pool->isNotEmpty()) {
                $poolKeys = $pool->map(fn (BroadcastDevice $d): string => 'device:'.$d->id)->all();
                $poolStats = $this->getSenderCycleStats($poolKeys);

                $availablePool = $pool
                    ->filter(fn (BroadcastDevice $d): bool => ($poolStats['device:'.$d->id]['remaining_quota'] ?? $perDeviceLimit) > 0)
                    ->values();

                if ($availablePool->isEmpty()) {
                    $report->update([
                        'status' => 'logged',
                        'provider_response' => "Kuota harian seluruh {$pool->count()} nomor pengirim ({$perDeviceLimit} pesan/nomor per 24 jam) telah tercapai.",
                    ]);

                    return $report;
                }

                $minSent = $availablePool->min(fn (BroadcastDevice $d): int => (int) ($poolStats['device:'.$d->id]['sent_count'] ?? 0));
                $leastUsed = $availablePool
                    ->filter(fn (BroadcastDevice $d): bool => (int) ($poolStats['device:'.$d->id]['sent_count'] ?? 0) === $minSent)
                    ->values();

                $safeIndex = max(0, $sequenceIndex);
                $targetDevice = $leastUsed->get($safeIndex % $leastUsed->count());
            } elseif (! $this->watzap->isBaileysBroadcastEnabled()) {
                $report->update([
                    'status' => 'logged',
                    'provider_response' => 'Belum ada nomor WhatsApp Broadcast yang aktif untuk mode rotasi otomatis.',
                ]);

                return $report;
            }
        }

        $useBroadcastBot = $gatewayTarget !== 'default';
        $resolvedSenderKey = $targetDevice
            ? 'device:'.$targetDevice->id
            : ($useBroadcastBot ? 'broadcast' : 'default');

        if (! $targetDevice) {
            if ($useBroadcastBot && ! $this->watzap->isBaileysBroadcastEnabled()) {
                $report->update([
                    'status' => 'logged',
                    'sender_key' => $resolvedSenderKey,
                    'provider_response' => 'Gateway Baileys Broadcast belum diaktifkan atau URL server belum diisi. Silakan hubungkan QR Broadcast di menu Pengaturan WhatsApp.',
                ]);

                return $report;
            }

            if (! $useBroadcastBot && ! $this->watzap->isBaileysEnabled()) {
                $report->update([
                    'status' => 'logged',
                    'sender_key' => $resolvedSenderKey,
                    'provider_response' => 'Gateway Baileys Utama belum diaktifkan. Silakan hubungkan WhatsApp di menu Pengaturan WhatsApp.',
                ]);

                return $report;
            }

            $fallbackStat = $this->getSenderCycleStats([$resolvedSenderKey])[$resolvedSenderKey] ?? null;
            if ($fallbackStat && $fallbackStat['remaining_quota'] < 1) {
                $report->update([
                    'status' => 'logged',
                    'sender_key' => $resolvedSenderKey,
                    'provider_response' => "Batas kuota harian jalur {$resolvedSenderKey} ({$perDeviceLimit} pesan / 24 jam) telah tercapai.",
                ]);

                return $report;
            }
        }

        $report->update([
            'broadcast_device_id' => $targetDevice?->id,
            'sender_key' => $resolvedSenderKey,
        ]);

        try {
            // Ambil data Base64 gambar dari database jika ada untuk pengiriman langsung tanpa URL download
            $fileData = null;
            if ($imageUrl) {
                if (preg_match('/\/media\/broadcasts\/(\d+)/', $imageUrl, $m)) {
                    $bMedia = BroadcastMedia::find((int) $m[1]);
                    if ($bMedia && ! empty($bMedia->data)) {
                        $fileData = [
                            'base64' => $bMedia->data,
                            'mimetype' => $bMedia->mime_type ?: 'image/jpeg',
                            'filename' => $bMedia->filename ?: 'broadcast.jpg',
                        ];
                    }
                }
            }

            if ($targetDevice) {
                $res = $this->watzap->sendViaBroadcastDevice(
                    $targetDevice,
                    $prediction->no_hp_customer,
                    $personalizedMessage,
                    $imageUrl,
                    $imageUrl ? 'image' : null,
                    null,
                    $fileData
                );
            } else {
                $res = $this->watzap->sendOmnichannel(
                    $prediction->no_hp_customer,
                    $personalizedMessage,
                    $imageUrl,
                    $imageUrl ? 'image' : null,
                    null,
                    $fileData,
                    $useBroadcastBot,
                    true
                );
            }

            $msgId = $res['message_id'] ?? ('broadcast_'.uniqid());

            $senderLabel = trim((string) ($res['sender_label'] ?? ($targetDevice?->label ?? '')));
            $senderPhone = trim((string) ($res['sender_phone'] ?? ($targetDevice?->phone ?? '')));

            if ($senderLabel === '') {
                if ($gatewayTarget === 'default') {
                    $senderLabel = 'QR 1 — Gateway Utama';
                    $senderPhone = (string) (cache()->get('baileys_bot_phone') ?: ($this->watzap->getBaileysStatus()['phone'] ?? ''));
                } else {
                    $senderLabel = 'QR 2 — Broadcast';
                    $senderPhone = (string) (cache()->get('baileys_broadcast_phone') ?: ($this->watzap->getBaileysBroadcastStatus()['phone'] ?? ''));
                }
            }

            $cleanSenderPhone = preg_replace('/\D/', '', $senderPhone) ?? '';
            $senderTag = '';
            if ($senderLabel !== '') {
                $senderDisplay = $cleanSenderPhone !== '' ? "{$senderLabel} (+{$cleanSenderPhone})" : $senderLabel;
                $senderTag = "[Pengirim: {$senderDisplay}] ";
            }

            $rawText = ! empty($res['raw']) ? (is_string($res['raw']) ? $res['raw'] : json_encode($res['raw'])) : '';
            $fullResponse = $senderTag.(string) ($res['message'] ?? '').($rawText !== '' ? ' | '.$rawText : '');
            if (mb_strlen($fullResponse) > 2000) {
                $fullResponse = mb_substr($fullResponse, 0, 2000).'...';
            }

            $report->update([
                'status' => $res['success'] ? 'sent' : 'failed',
                'external_message_id' => $res['success'] ? $msgId : null,
                'delivery_status' => $res['success'] ? 'sent' : 'failed',
                'provider_response' => $fullResponse,
                'sent_at' => $res['success'] ? now() : null,
            ]);

            if ($res['success']) {
                $this->recordCycleStart($resolvedSenderKey);

                try {
                    app(CrmFollowUpService::class)->recordFromBroadcastReport(
                        $report,
                        $senderDisplay ?? null,
                        $report->batch?->title ?: null
                    );
                } catch (Throwable) {
                }

                // Sinkronkan langsung ke Inbox Follow-Up (Tab 9) & Live Chat Widget DCMS
                $batchTitle = $report->batch?->title ?: 'Test Baileys Broadcast';
                $this->recordBroadcastToInbox(
                    $prediction->no_hp_customer,
                    $personalizedMessage,
                    $imageUrl,
                    $msgId,
                    $userId,
                    $prediction->customer_vendor_name,
                    $batchTitle,
                    $prediction->customer_vendor_code,
                    $prediction->cabang
                );
            }
        } catch (Throwable $exception) {
            $errMsg = 'Terjadi kesalahan: '.$exception->getMessage();
            if (mb_strlen($errMsg) > 2000) {
                $errMsg = mb_substr($errMsg, 0, 2000).'...';
            }
            $report->update([
                'status' => 'failed',
                'provider_response' => $errMsg,
            ]);
        }

        return $report;
    }

    /**
     * Catat pesan broadcast yang terkirim ke Inbox Chat & Database WhatsAppChat/WhatsAppMessage.
     */
    public function recordBroadcastToInbox(
        string $rawPhone,
        string $message,
        ?string $mediaUrl,
        string $msgId,
        int $userId,
        ?string $customerName = null,
        ?string $batchTitle = null,
        ?string $customerCode = null,
        ?string $cabang = null
    ): void {
        try {
            $cleanPhone = preg_replace('/\D/', '', $rawPhone);
            if (str_starts_with($cleanPhone, '0')) {
                $cleanPhone = '62'.substr($cleanPhone, 1);
            }

            if (! $cleanPhone || strlen($cleanPhone) < 9) {
                return;
            }

            $now = now();
            $displayName = ($customerName && strcasecmp($customerName, 'No Name') !== 0)
                ? $customerName
                : ('Customer '.$cleanPhone);

            if (preg_match('/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i', $message, $nm)) {
                $displayName = trim($nm[1]);
            }

            // 1. Catat ke tabel whatsapp_chats
            $chat = WhatsAppChat::firstOrCreate(
                ['phone_number' => $cleanPhone],
                [
                    'customer_name' => $displayName,
                    'folder' => 'all',
                    'unread_count' => 0,
                ]
            );

            $chat->update([
                'customer_name' => $displayName,
                'last_message' => $message ?: ($mediaUrl ? '[Gambar]' : 'Pesan keluar'),
                'last_message_at' => $now,
            ]);

            // 2. Catat ke tabel whatsapp_messages
            WhatsAppMessage::create([
                'whatsapp_chat_id' => $chat->id,
                'message_id' => $msgId,
                'sender_type' => 'admin',
                'user_id' => $userId,
                'agent_name' => 'Admin',
                'message' => $message,
                'media_url' => $mediaUrl,
                'media_type' => $mediaUrl ? 'image' : null,
                'status' => 'sent',
            ]);

            // 3. Catat ke file cache live watzap_messages.json
            $storageDir = public_path('workspace-sosmed');
            if (! File::isDirectory($storageDir)) {
                @File::makeDirectory($storageDir, 0755, true);
            }
            $msgFile = $storageDir.DIRECTORY_SEPARATOR.'watzap_messages.json';
            $messages = File::exists($msgFile) ? (json_decode(File::get($msgFile), true) ?? []) : [];

            $resolvedBatch = $batchTitle ?: 'Test Baileys Broadcast';
            $entry = [
                'messageId' => $msgId,
                'phone' => $cleanPhone,
                'message' => $message,
                'media_url' => $mediaUrl,
                'media_type' => $mediaUrl ? 'image' : null,
                'timestamp' => time() * 1000,
                'status' => 'sent',
                'direction' => 'outbound',
                'sender' => 'ADMIN',
                'senderName' => $displayName,
                'gateway' => 'BAILEYS_GATEWAY',
                'is_broadcast' => true,
                'is_outbound' => true,
                'customer_name' => $displayName,
                'customer_code' => $customerCode ?? '-',
                'customer_cabang' => $cabang ?? '-',
                'batch_title' => $resolvedBatch,
                'template_name' => $resolvedBatch,
                'sent_at' => now()->toDateTimeString(),
            ];

            $messages[] = $entry;
            $trimmed = array_slice($messages, -1000);
            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
        } catch (\Throwable) {
            // Ignore error agar tidak menggagalkan broadcast flow
        }
    }

    /**
     * Process Spintax formatting: {option1|option2|option3}, including nested blocks.
     * Randomly picks one variation for each block while keeping system placeholders intact.
     */
    public function processSpintax(string $text): string
    {
        $maxPasses = 10;
        for ($pass = 0; $pass < $maxPasses; $pass++) {
            $replaced = false;
            $next = (string) preg_replace_callback('/\{([^{}]+)\}/', function (array $matches) use (&$replaced): string {
                $content = $matches[1];
                if (in_array(strtolower($content), ['nama', 'nama_pelanggan', 'item', 'kode'], true)) {
                    return '{'.$content.'}';
                }
                if (str_contains($content, '|')) {
                    $options = array_map('trim', explode('|', $content));
                    $filtered = array_values(array_filter($options, fn (string $opt): bool => $opt !== ''));
                    if (! empty($filtered)) {
                        $replaced = true;

                        return $filtered[array_rand($filtered)];
                    }
                }

                return $matches[0];
            }, $text);

            $text = $next;
            if (! $replaced) {
                break;
            }
        }

        return $text;
    }

    /**
     * Ambil batas kuota harian per nomor WA pengirim (default: 20 pesan/24j).
     */
    public function getPerDeviceDailyLimit(): int
    {
        return max(1, (int) Setting::get('broadcast_daily_limit', '20'));
    }

    /**
     * Kumpulkan pool nomor WA pengirim aktif untuk mode rotasi (prioritas yang connected).
     *
     * @return Collection<int, BroadcastDevice>
     */
    public function resolveRotationPool(?User $user = null): Collection
    {
        if (! Schema::hasTable('broadcast_devices')) {
            return collect();
        }

        $activeDevices = $this->watzap->getBroadcastDevices($user)
            ->where('is_active', true)
            ->filter(fn (BroadcastDevice $d): bool => $d->effectiveUrl() !== '')
            ->values();

        $connectedDevices = $activeDevices
            ->where('status', 'connected')
            ->values();

        return $connectedDevices->isNotEmpty() ? $connectedDevices : $activeDevices;
    }

    /**
     * Start the 24-hour cycle if it has not been started yet or if the previous cycle has expired.
     */
    public function recordCycleStart(?string $senderKey = null): void
    {
        $nowIso = now()->toIso8601String();
        $keysToCheck = ['broadcast_cycle_started_at'];
        if ($senderKey) {
            $keysToCheck[] = "broadcast_cycle_started_at:{$senderKey}";
        }

        foreach ($keysToCheck as $settingKey) {
            $cycleStartedAtStr = Setting::get($settingKey);
            $isActive = false;

            if ($cycleStartedAtStr) {
                try {
                    $started = Carbon::parse($cycleStartedAtStr);
                    if (now()->lessThan($started->copy()->addHours(24))) {
                        $isActive = true;
                    }
                } catch (Throwable $e) {
                    $isActive = false;
                }
            }

            if (! $isActive) {
                Setting::set($settingKey, $nowIso);
            }
        }
    }

    /**
     * Reset the 24-hour cycle manually (for all senders or a specific sender key).
     */
    public function resetCycle(?string $senderKey = null): void
    {
        $nowIso = now()->toIso8601String();

        if ($senderKey) {
            Setting::forget("broadcast_cycle_started_at:{$senderKey}");
            Setting::set("broadcast_cycle_floor:{$senderKey}", $nowIso);

            return;
        }

        Setting::forget('broadcast_cycle_started_at');
        Setting::set('broadcast_cycle_floor_global', $nowIso);
        Setting::where('key', 'like', 'broadcast_cycle_started_at:%')->delete();
        Setting::where('key', 'like', 'broadcast_cycle_floor:%')->delete();
    }

    /**
     * Ambil statistik siklus 1x24 jam per masing-masing sender_key.
     *
     * @param  array<int, string>  $senderKeys
     * @return array<string, array{
     *     sender_key: string,
     *     is_active: bool,
     *     started_at: ?Carbon,
     *     reset_at: ?Carbon,
     *     sent_count: int,
     *     daily_limit: int,
     *     remaining_quota: int
     * }>
     */
    public function getSenderCycleStats(array $senderKeys): array
    {
        $perDeviceLimit = $this->getPerDeviceDailyLimit();
        $now = now();
        $window24h = $now->copy()->subHours(24);
        $globalFloor = $this->parseFloorTimestamp(Setting::get('broadcast_cycle_floor_global'), $window24h);
        $hasSenderKeyCol = Schema::hasColumn('broadcast_reports', 'sender_key');

        $uniqueKeys = array_values(array_unique(array_filter($senderKeys, fn ($k): bool => $k !== '')));
        $results = [];

        foreach ($uniqueKeys as $key) {
            $senderFloor = $this->parseFloorTimestamp(Setting::get("broadcast_cycle_floor:{$key}"), $globalFloor);
            $effectiveFloor = $senderFloor->greaterThan($globalFloor) ? $senderFloor : $globalFloor;

            $query = BroadcastReport::query()
                ->where('status', 'sent')
                ->where('sent_at', '>=', $effectiveFloor);

            if ($hasSenderKeyCol) {
                $query->where(function ($q) use ($key): void {
                    $q->where('sender_key', $key);
                    if ($key === 'broadcast') {
                        $q->orWhereNull('sender_key');
                    }
                });
            } elseif ($key !== 'broadcast') {
                // Jika kolom sender_key belum dimigrasi, device terpisah belum punya log lama.
                $query->whereRaw('1 = 0');
            }

            $agg = $query->selectRaw('COUNT(*) as total_sent, MIN(sent_at) as first_sent_at')->first();
            $sentCount = (int) ($agg->total_sent ?? 0);
            $startedAt = ! empty($agg->first_sent_at) ? Carbon::parse($agg->first_sent_at) : null;

            // Fallback ke setting timestamp jika siklus baru saja ditandai (tanpa row sent)
            if (! $startedAt) {
                $settingKeys = ["broadcast_cycle_started_at:{$key}"];
                if ($key === 'broadcast') {
                    $settingKeys[] = 'broadcast_cycle_started_at';
                }
                foreach ($settingKeys as $sKey) {
                    $tsStr = Setting::get($sKey);
                    if (! $tsStr) {
                        continue;
                    }
                    try {
                        $parsed = Carbon::parse($tsStr);
                        if ($parsed->greaterThanOrEqualTo($effectiveFloor) && $now->lessThan($parsed->copy()->addHours(24))) {
                            $startedAt = $parsed;
                            break;
                        }
                    } catch (Throwable) {
                    }
                }
            }

            $isActive = false;
            $resetAt = null;
            if ($startedAt) {
                $resetAt = $startedAt->copy()->addHours(24);
                if ($now->lessThan($resetAt)) {
                    $isActive = true;
                } else {
                    $sentCount = 0;
                    $startedAt = null;
                    $resetAt = null;
                }
            }

            $results[$key] = [
                'sender_key' => $key,
                'is_active' => $isActive,
                'started_at' => $isActive ? $startedAt : null,
                'reset_at' => $isActive ? $resetAt : null,
                'sent_count' => $sentCount,
                'daily_limit' => $perDeviceLimit,
                'remaining_quota' => max(0, $perDeviceLimit - $sentCount),
            ];
        }

        return $results;
    }

    private function parseFloorTimestamp(?string $raw, Carbon $fallback): Carbon
    {
        if (! $raw) {
            return $fallback;
        }

        try {
            $parsed = Carbon::parse($raw);

            return $parsed->greaterThan($fallback) ? $parsed : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    /**
     * Get information about the current 1x24-hour broadcast cycle (per-nomor atau akumulasi multi-nomor).
     *
     * @return array{
     *     is_active: bool,
     *     started_at: ?Carbon,
     *     reset_at: ?Carbon,
     *     remaining_seconds: int,
     *     remaining_text: string,
     *     remaining_human: string,
     *     reset_time_formatted: string,
     *     status_description: string,
     *     sent_count: int,
     *     daily_limit: int,
     *     per_device_limit: int,
     *     device_count: int,
     *     remaining_quota: int,
     *     devices_quota: array<string, array<string, mixed>>
     * }
     */
    public function getCycleInfo(?User $user = null, ?string $gatewayTarget = null): array
    {
        $perDeviceLimit = $this->getPerDeviceDailyLimit();
        $now = now();

        $targetKeys = [];
        $devicesQuota = [];

        if ($gatewayTarget !== null && $gatewayTarget !== '' && $gatewayTarget !== 'rotate') {
            $targetKeys = [$gatewayTarget];
        } else {
            $pool = $this->resolveRotationPool($user);
            if ($pool->isNotEmpty()) {
                $targetKeys = $pool->map(fn (BroadcastDevice $d): string => 'device:'.$d->id)->all();
            } else {
                $targetKeys = ['broadcast'];
            }
        }

        $stats = $this->getSenderCycleStats($targetKeys);

        $isActive = false;
        $cycleStartedAt = null;
        $cycleResetAt = null;
        $totalSent = 0;
        $totalRemaining = 0;

        foreach ($targetKeys as $key) {
            $item = $stats[$key] ?? [
                'sender_key' => $key,
                'is_active' => false,
                'started_at' => null,
                'reset_at' => null,
                'sent_count' => 0,
                'daily_limit' => $perDeviceLimit,
                'remaining_quota' => $perDeviceLimit,
            ];

            $devicesQuota[$key] = $item;
            $totalSent += (int) $item['sent_count'];
            $totalRemaining += (int) $item['remaining_quota'];

            if ($item['is_active'] && $item['started_at']) {
                $isActive = true;
                if ($cycleStartedAt === null || $item['started_at']->lessThan($cycleStartedAt)) {
                    $cycleStartedAt = $item['started_at'];
                }
                if ($item['reset_at'] && ($cycleResetAt === null || $item['reset_at']->lessThan($cycleResetAt))) {
                    $cycleResetAt = $item['reset_at'];
                }
            }
        }

        $deviceCount = max(1, count($targetKeys));
        $effectiveDailyLimit = $deviceCount * $perDeviceLimit;

        $remainingSeconds = 0;
        if ($isActive && $cycleResetAt) {
            $remainingSeconds = (int) round(max(0, $now->diffInSeconds($cycleResetAt)));
            $hours = (int) floor($remainingSeconds / 3600);
            $minutes = (int) floor(($remainingSeconds % 3600) / 60);
            $seconds = (int) ($remainingSeconds % 60);

            if ($hours > 0) {
                $remainingText = "{$hours} jam {$minutes} mnt";
                $remainingHuman = "{$hours}j {$minutes}m";
            } elseif ($minutes > 0) {
                $remainingText = "{$minutes} menit {$seconds} dtk";
                $remainingHuman = "{$minutes}m {$seconds}s";
            } else {
                $remainingText = "{$seconds} detik";
                $remainingHuman = "{$seconds}s";
            }

            $resetTimeFormatted = $cycleResetAt->translatedFormat('d M H:i').' WIB';
            $statusDescription = "Reset otomatis pada {$resetTimeFormatted} (sisa {$remainingText})";
        } else {
            $remainingText = '1x24 jam sejak broadcast pertama';
            $remainingHuman = '24 jam';
            $resetTimeFormatted = 'Setelah broadcast pertama';
            $statusDescription = 'Siklus 24 jam belum berjalan (akan aktif otomatis 1x24 jam sejak broadcast pertama dikirim)';
        }

        return [
            'is_active' => $isActive,
            'started_at' => $isActive ? $cycleStartedAt : null,
            'reset_at' => $isActive ? $cycleResetAt : null,
            'remaining_seconds' => $remainingSeconds,
            'remaining_text' => $remainingText,
            'remaining_human' => $remainingHuman,
            'reset_time_formatted' => $resetTimeFormatted,
            'status_description' => $statusDescription,
            'sent_count' => $totalSent,
            'daily_limit' => $effectiveDailyLimit,
            'per_device_limit' => $perDeviceLimit,
            'device_count' => $deviceCount,
            'remaining_quota' => $totalRemaining,
            'devices_quota' => $devicesQuota,
        ];
    }
}
