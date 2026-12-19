<?php

namespace App\Services;

use App\Models\BroadcastDevice;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WatzapService
{
    public function getApiKey(?string $channel = null): string
    {
        if ($channel === 'inbox' || $channel === 'inbox_fu') {
            $same = Setting::get('watzap_inbox_same_as_broadcast', '1');
            if ($same !== '1') {
                $inboxKey = trim((string) Setting::get('watzap_inbox_api_key', ''));
                if ($inboxKey !== '') {
                    return $inboxKey;
                }
            }
        }

        return trim((string) Setting::get('watzap_api_key', (string) config('services.watzap.api_key', '')));
    }

    public function getNumberKey(?string $channel = null): string
    {
        if ($channel === 'inbox' || $channel === 'inbox_fu') {
            $same = Setting::get('watzap_inbox_same_as_broadcast', '1');
            if ($same !== '1') {
                $inboxNum = trim((string) Setting::get('watzap_inbox_number_key', ''));
                if ($inboxNum !== '') {
                    return $inboxNum;
                }
            }
        }

        return trim((string) Setting::get('watzap_number_key', (string) config('services.watzap.number_key', '')));
    }

    public function getBaseUrl(): string
    {
        return rtrim((string) config('services.watzap.base_url', 'https://api.watzap.id/v1'), '/');
    }

    public function getWebUrl(): string
    {
        $custom = trim((string) Setting::get('watzap_web_url', ''));

        return $custom !== '' ? $custom : (string) config('services.watzap.web_url', 'https://watzap.chat');
    }

    public function isConfigured(?string $channel = null): bool
    {
        return $this->getApiKey($channel) !== '' && $this->getNumberKey($channel) !== '';
    }

    public function getWahaUrl(): string
    {
        return rtrim((string) Setting::get('waha_vps_url', (string) config('services.waha.url', 'http://178.83.188.100:3088')), '/');
    }

    public function getWahaApiKey(): string
    {
        return trim((string) Setting::get('waha_api_key', (string) config('services.waha.api_key', 'gadgetmart123')));
    }

    public function getWahaSession(): string
    {
        return trim((string) Setting::get('waha_session', 'default'));
    }

    public function isWahaEnabled(): bool
    {
        return (string) Setting::get('waha_enabled', '1') !== '0';
    }

    public function getBaileysUrl(): string
    {
        return rtrim((string) Setting::get('baileys_bot_url', (string) config('services.baileys.url', env('BAILEYS_BOT_URL', 'https://dcms-baileys-bot.onrender.com'))), '/');
    }

    public function getBaileysApiKey(): string
    {
        return trim((string) Setting::get('baileys_bot_api_key', (string) config('services.baileys.api_key', env('BAILEYS_BOT_API_KEY', 'dcms2026'))));
    }

    public function isBaileysEnabled(): bool
    {
        return (string) Setting::get('baileys_bot_enabled', (string) env('BAILEYS_BOT_ENABLED', '1')) === '1';
    }

    public function getBaileysBroadcastUrl(): string
    {
        return rtrim((string) Setting::get('baileys_broadcast_url', (string) env('BAILEYS_BROADCAST_URL', '')), '/');
    }

    public function getBaileysBroadcastApiKey(): string
    {
        return trim((string) Setting::get('baileys_broadcast_api_key', (string) env('BAILEYS_BROADCAST_API_KEY', $this->getBaileysApiKey())));
    }

    public function isBaileysBroadcastEnabled(): bool
    {
        return (string) Setting::get('baileys_broadcast_enabled', (string) env('BAILEYS_BROADCAST_ENABLED', '0')) === '1'
            && $this->getBaileysBroadcastUrl() !== '';
    }

    /**
     * Check status bot Baileys Gateway (Utama).
     *
     * @return array{online: bool, status: string, phone: string|null, name: string|null, message: string, hasQR?: bool, qr?: string|null}
     */
    public function getBaileysStatus(bool $forceFresh = false): array
    {
        return $this->fetchBaileysStatus(
            $this->getBaileysUrl(),
            $this->getBaileysApiKey(),
            'baileys_status_cache_v2',
            'baileys_bot_phone',
            'Bot DCMS',
            $forceFresh
        );
    }

    /**
     * Check status bot Baileys Broadcast (Outbound).
     *
     * @return array{online: bool, status: string, phone: string|null, name: string|null, message: string, hasQR?: bool, qr?: string|null}
     */
    public function getBaileysBroadcastStatus(bool $forceFresh = false): array
    {
        $url = $this->getBaileysBroadcastUrl();
        if ($url === '') {
            return [
                'online' => false,
                'status' => 'NOT_CONFIGURED',
                'phone' => null,
                'name' => 'Bot Broadcast DCMS',
                'message' => 'URL Server Baileys Broadcast belum dikonfigurasi.',
                'hasQR' => false,
                'qr' => null,
            ];
        }

        return $this->fetchBaileysStatus(
            $url,
            $this->getBaileysBroadcastApiKey(),
            'baileys_broadcast_status_cache_v2',
            'baileys_broadcast_phone',
            'Bot Broadcast DCMS',
            $forceFresh,
            'broadcast'
        );
    }

    /**
     * Helper terpadu untuk mengambil status socket & QR dari server Baileys.
     *
     * @return array{online: bool, status: string, phone: string|null, name: string|null, message: string, hasQR?: bool, qr?: string|null}
     */
    protected function fetchBaileysStatus(
        string $baileysUrl,
        string $apiKey,
        string $cacheKey,
        string $phoneCacheKey,
        string $defaultName,
        bool $forceFresh = false,
        ?string $sessionKey = null,
        bool $initSocket = false
    ): array {
        if (! $forceFresh && cache()->has($cacheKey)) {
            return (array) cache()->get($cacheKey);
        }

        try {
            $query = [];
            if ($sessionKey !== null && $sessionKey !== '') {
                $query['session'] = $sessionKey;
            }
            if ($initSocket) {
                $query['init'] = '1';
            }

            $res = Http::timeout($initSocket ? 5 : 2)
                ->withHeaders(['X-Api-Key' => $apiKey])
                ->get("{$baileysUrl}/api/status", $query);

            if ($res->ok()) {
                $data = $res->json();
                $result = [
                    'online' => ! empty($data['connected']),
                    'status' => (string) ($data['state'] ?? 'UNKNOWN'),
                    'phone' => ! empty($data['phone']) ? (string) $data['phone'] : null,
                    'name' => ! empty($data['name']) ? (string) $data['name'] : $defaultName,
                    'message' => ! empty($data['connected']) ? 'Baileys Bot Terhubung' : 'Baileys Bot Belum Terhubung (Scan QR)',
                    'hasQR' => ! empty($data['hasQR']),
                    'qr' => ! empty($data['qr']) ? (string) $data['qr'] : null,
                ];

                if (! empty($result['online'])) {
                    cache()->put($cacheKey, $result, now()->addSeconds(20));
                } else {
                    cache()->put($cacheKey, $result, now()->addSeconds(4));
                }
                if (! empty($result['phone'])) {
                    cache()->put($phoneCacheKey, preg_replace('/\D/', '', (string) $result['phone']), now()->addHours(1));
                }

                return $result;
            }
        } catch (Throwable $e) {
            $result = [
                'online' => false,
                'status' => 'OFFLINE',
                'phone' => null,
                'name' => null,
                'message' => 'Tidak dapat terhubung ke server Baileys: '.$e->getMessage(),
            ];
            cache()->put($cacheKey, $result, now()->addSeconds(10));

            return $result;
        }

        $result = [
            'online' => false,
            'status' => 'DISCONNECTED',
            'phone' => null,
            'name' => null,
            'message' => 'Status Baileys tidak aktif',
        ];
        cache()->put($cacheKey, $result, now()->addSeconds(10));

        return $result;
    }

    /**
     * Daftar perangkat WhatsApp Broadcast multi-sesi (ter-scope per admin bila bukan Superadmin/Manager).
     *
     * @return Collection<int, BroadcastDevice>
     */
    public function getBroadcastDevices(?\App\Models\User $user = null, bool $onlyOwnedForAdmin = false): Collection
    {
        if (! Schema::hasTable('broadcast_devices')) {
            return collect();
        }

        $defaultUrl = $this->getBaileysBroadcastUrl();
        if ($defaultUrl !== '' && ! BroadcastDevice::where('session_key', 'broadcast')->exists()) {
            $cached = cache()->get('baileys_broadcast_status_cache_v2', []);
            BroadcastDevice::create([
                'label' => 'Broadcast Utama',
                'session_key' => 'broadcast',
                'server_url' => null,
                'api_key' => null,
                'phone' => ! empty($cached['phone']) ? preg_replace('/\D/', '', (string) $cached['phone']) : null,
                'wa_name' => $cached['name'] ?? null,
                'status' => ! empty($cached['online']) ? 'connected' : 'disconnected',
                'connected_at' => ! empty($cached['online']) ? now() : null,
                'is_active' => true,
            ]);
        }

        $hasOwnerCols = Schema::hasColumn('broadcast_devices', 'user_id');

        if (! $user || $user->canViewAllOperationalData() || ! $hasOwnerCols) {
            return BroadcastDevice::query()
                ->when($hasOwnerCols, fn ($q) => $q->with('owner:id,name,username,kode_sosmed_norm'))
                ->orderBy('id')
                ->get();
        }

        $owned = BroadcastDevice::query()
            ->ownedBy($user)
            ->orderBy('id')
            ->get();

        if ($onlyOwnedForAdmin || $owned->isNotEmpty()) {
            return $owned;
        }

        // Fallback untuk Admin yang belum scan QR pribadi: pakai perangkat global tanpa pemilik khusus
        return BroadcastDevice::query()
            ->whereNull('user_id')
            ->where(function ($q): void {
                $q->whereNull('kode_sosmed_norm')->orWhere('kode_sosmed_norm', '');
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Cek status & QR untuk device broadcast spesifik dan sinkronkan ke DB.
     *
     * @return array<string, mixed>
     */
    public function getBroadcastDeviceStatus(BroadcastDevice $device, bool $forceFresh = false, bool $initSocket = false): array
    {
        $url = $device->effectiveUrl($this);
        if ($url === '') {
            return [
                'online' => false,
                'status' => 'NOT_CONFIGURED',
                'phone' => $device->phone,
                'name' => $device->label,
                'message' => 'URL server Baileys Broadcast belum dikonfigurasi.',
                'hasQR' => false,
                'qr' => null,
            ];
        }

        $status = $this->fetchBaileysStatus(
            $url,
            $device->effectiveApiKey($this),
            'baileys_device_status_' . $device->session_key,
            'baileys_device_phone_' . $device->session_key,
            $device->label,
            $forceFresh,
            $device->session_key,
            $initSocket
        );

        $device->syncStatus($status);

        return $status;
    }

    /**
     * Reset atau putus-hapus sesi device broadcast spesifik.
     *
     * @return array{success: bool, message: string}
     */
    public function resetBroadcastDeviceSession(BroadcastDevice $device, bool $destroy = false): array
    {
        $sessionKey = $device->session_key;
        $settingKeys = $sessionKey === 'broadcast'
            ? ['baileys_broadcast_auth_session', 'baileys_broadcast_auth_saved_at', 'baileys_broadcast_phone']
            : ["baileys_session_{$sessionKey}_auth", "baileys_session_{$sessionKey}_saved_at"];

        $cacheKeys = [
            'baileys_device_status_' . $sessionKey,
            'baileys_device_phone_' . $sessionKey,
        ];
        if ($sessionKey === 'broadcast') {
            $cacheKeys[] = 'baileys_broadcast_status_cache_v2';
            $cacheKeys[] = 'baileys_broadcast_phone';
        }

        foreach ($settingKeys as $k) {
            Setting::forget($k);
        }
        foreach ($cacheKeys as $k) {
            cache()->forget($k);
        }

        $url = $device->effectiveUrl($this);
        $apiKey = $device->effectiveApiKey($this);

        if ($url === '') {
            if (! $destroy) {
                $device->update(['status' => 'disconnected', 'phone' => null]);
            }

            return [
                'success' => true,
                'message' => 'Data lokal perangkat dibersihkan.',
            ];
        }

        try {
            $res = Http::timeout(12)
                ->withHeaders([
                    'X-Api-Key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post("{$url}/api/reset", [
                    'api_key' => $apiKey,
                    'session' => $sessionKey,
                    'destroy' => $destroy,
                ]);

            if (! $destroy) {
                $device->update(['status' => 'disconnected', 'phone' => null]);
            }

            if ($res->ok()) {
                $data = $res->json();

                return [
                    'success' => true,
                    'message' => (string) ($data['message'] ?? 'Sesi WhatsApp berhasil direset.'),
                ];
            }

            return [
                'success' => false,
                'message' => 'Server merespon status HTTP ' . $res->status(),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal menghubungi server Baileys: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Minta pairing code untuk device broadcast tertentu.
     *
     * @return array{success: bool, pairingCode?: string, message?: string}
     */
    public function requestBroadcastDevicePairingCode(BroadcastDevice $device, string $phone): array
    {
        $url = $device->effectiveUrl($this);
        if ($url === '') {
            return ['success' => false, 'message' => 'URL server Baileys belum dikonfigurasi.'];
        }

        try {
            $res = Http::timeout(15)
                ->withHeaders([
                    'X-Api-Key' => $device->effectiveApiKey($this),
                    'Content-Type' => 'application/json',
                ])
                ->post("{$url}/api/pair", [
                    'phone' => preg_replace('/\D/', '', $phone),
                    'session' => $device->session_key,
                ]);

            $json = $res->json();
            if ($res->ok() && ! empty($json['success'])) {
                return [
                    'success' => true,
                    'pairingCode' => (string) ($json['pairingCode'] ?? ''),
                ];
            }

            return [
                'success' => false,
                'message' => (string) ($json['message'] ?? 'Gagal meminta kode pairing.'),
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Kirim pesan langsung melalui perangkat BroadcastDevice spesifik.
     *
     * @return array<string, mixed>
     */
    public function sendViaBroadcastDevice(
        BroadcastDevice $device,
        string $rawPhone,
        string $message,
        ?string $mediaUrl = null,
        ?string $mediaType = null,
        ?array $replyTo = null,
        ?array $fileData = null
    ): array {
        $cleanPhone = $this->resolvePhoneOrLid($rawPhone);
        if (! $cleanPhone) {
            return [
                'success' => false,
                'message' => 'Nomor telepon tujuan tidak valid.',
                'status' => 'invalid_phone',
                'source' => 'NONE',
                'message_id' => 'err_' . uniqid(),
                'data' => [],
                'raw' => '',
            ];
        }

        $url = $device->effectiveUrl($this);
        if ($url === '') {
            return [
                'success' => false,
                'message' => "URL server untuk perangkat \"{$device->label}\" belum dikonfigurasi.",
                'status' => 'broadcast_gateway_disabled',
                'source' => 'BAILEYS_BROADCAST',
                'message_id' => 'err_' . uniqid(),
                'data' => [],
                'raw' => '',
            ];
        }

        $res = $this->dispatchToBaileysBot(
            $url,
            $device->effectiveApiKey($this),
            $cleanPhone,
            $message,
            $mediaUrl,
            $mediaType,
            $replyTo,
            $fileData,
            'BAILEYS_BROADCAST:' . $device->session_key,
            $device->session_key
        );

        $res['sender_label'] = $device->label;
        $res['sender_phone'] = $device->phone;

        return $res;
    }

    /**
     * Ambil data Live Log dan Status Cron dari server Render Baileys Bot.
     *
     * @return array
     */
    public function getBaileysLogs(): array
    {
        $baileysUrl = $this->getBaileysUrl();
        $apiKey = $this->getBaileysApiKey();

        try {
            $res = Http::timeout(6)
                ->withHeaders(['X-Api-Key' => $apiKey])
                ->get("{$baileysUrl}/api/logs");

            if ($res->ok()) {
                $data = $res->json();
                return [
                    'online' => true,
                    'server_url' => $baileysUrl,
                    'server_time' => $data['server_time'] ?? now()->toIso8601String(),
                    'server_time_wita' => $data['server_time_wita'] ?? now()->format('H:i:s') . ' WITA',
                    'uptime_seconds' => $data['uptime_seconds'] ?? 0,
                    'uptime_formatted' => $data['uptime_formatted'] ?? '0 menit',
                    'connection_state' => $data['connection_state'] ?? 'UNKNOWN',
                    'bot_phone' => $data['bot_phone'] ?? null,
                    'bot_name' => $data['bot_name'] ?? 'Bot Gadgetmart Sosmed',
                    'has_qr' => ! empty($data['has_qr']),
                    'cron_stats' => $data['cron_stats'] ?? [
                        'interval' => '5 Menit',
                        'total_runs' => 0,
                        'successful_runs' => 0,
                        'failed_runs' => 0,
                        'last_run_time' => null,
                        'last_status' => 'UNKNOWN',
                        'last_message' => 'Belum ada data',
                    ],
                    'logs' => $data['logs'] ?? [],
                    'reaction_logs' => $data['reaction_logs'] ?? [],
                    'message' => 'Log realtime berhasil dimuat dari server Render.',
                ];
            }

            return [
                'online' => false,
                'server_url' => $baileysUrl,
                'message' => 'Server Render merespon status HTTP ' . $res->status(),
                'logs' => [],
            ];
        } catch (Throwable $e) {
            return [
                'online' => false,
                'server_url' => $baileysUrl,
                'message' => 'Tidak dapat menghubungi server Render: ' . $e->getMessage(),
                'logs' => [],
            ];
        }
    }

    /**
     * Mereset sesi Baileys Utama: membersihkan auth cadangan di database DCMS & memicu
     * endpoint reset di server Baileys (Render) agar generate QR code baru untuk nomor baru.
     */
    public function resetBaileysSession(): array
    {
        return $this->performResetBaileysSession(
            $this->getBaileysUrl(),
            $this->getBaileysApiKey(),
            ['baileys_auth_session', 'baileys_auth_saved_at', 'baileys_bot_phone'],
            ['baileys_status_cache_v2', 'baileys_bot_phone']
        );
    }

    /**
     * Mereset sesi Baileys Broadcast (Outbound).
     */
    public function resetBaileysBroadcastSession(): array
    {
        $url = $this->getBaileysBroadcastUrl();
        if ($url === '') {
            return [
                'success' => false,
                'message' => 'URL Server Baileys Broadcast belum dikonfigurasi.',
            ];
        }

        return $this->performResetBaileysSession(
            $url,
            $this->getBaileysBroadcastApiKey(),
            ['baileys_broadcast_auth_session', 'baileys_broadcast_auth_saved_at', 'baileys_broadcast_phone'],
            ['baileys_broadcast_status_cache_v2', 'baileys_broadcast_phone'],
            'broadcast'
        );
    }

    /**
     * Helper terpadu untuk mereset sesi pada server Baileys tertentu.
     *
     * @param  array<int, string>  $settingKeys
     * @param  array<int, string>  $cacheKeys
     * @return array{success: bool, message: string}
     */
    protected function performResetBaileysSession(string $baileysUrl, string $apiKey, array $settingKeys, array $cacheKeys, ?string $sessionKey = null): array
    {
        try {
            foreach ($settingKeys as $settingKey) {
                Setting::forget($settingKey);
            }
            foreach ($cacheKeys as $cacheKey) {
                cache()->forget($cacheKey);
            }
        } catch (Throwable $e) {
            Log::warning('Gagal membersihkan cache setting Baileys: '.$e->getMessage());
        }

        try {
            $payload = [
                'api_key' => $apiKey,
            ];
            if ($sessionKey !== null && $sessionKey !== '') {
                $payload['session'] = $sessionKey;
            }

            $res = Http::timeout(12)
                ->withHeaders([
                    'X-Api-Key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post("{$baileysUrl}/api/reset", $payload);

            if ($res->ok()) {
                $data = $res->json();

                return [
                    'success' => true,
                    'message' => $data['message'] ?? 'Sesi WhatsApp berhasil direset. Silakan tunggu beberapa detik hingga QR Code baru muncul.',
                ];
            }

            return [
                'success' => false,
                'message' => $this->formatBaileysHttpError($res->status(), $res->json('message'), $res->body()),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Tidak dapat terhubung ke server Baileys di '.$baileysUrl.': '.$e->getMessage(),
            ];
        }
    }

    /**
     * Format pesan error HTTP dari server Baileys agar tidak menampilkan HTML mentah (seperti halaman 502 Render).
     */
    protected function formatBaileysHttpError(int $status, mixed $jsonMessage, string $rawBody): string
    {
        if (is_string($jsonMessage) && trim($jsonMessage) !== '') {
            return 'Server Baileys merespon error (HTTP '.$status.'): '.trim($jsonMessage);
        }

        $trimmed = ltrim($rawBody);
        if (in_array($status, [502, 503, 504], true) || $this->isHtmlPayload($trimmed)) {
            return "Server Baileys sedang restart atau dalam mode sleep (HTTP {$status}). Tunggu 15-30 detik lalu coba lagi.";
        }

        $plain = trim(strip_tags($rawBody));
        if ($plain !== '') {
            $short = mb_strlen($plain) > 200 ? mb_substr($plain, 0, 200).'...' : $plain;

            return "Server Baileys merespon error (HTTP {$status}): {$short}";
        }

        return "Server Baileys merespon error (HTTP {$status}).";
    }

    /**
     * Deteksi apakah body HTTP berupa dokumen HTML (seperti halaman error proxy).
     */
    protected function isHtmlPayload(string $body): bool
    {
        $trimmed = ltrim($body);

        return str_starts_with($trimmed, '<!DOCTYPE')
            || str_starts_with($trimmed, '<html')
            || str_contains($trimmed, '<title>');
    }

    /**
     * Format pesan error standar dari WatZap Cloud API.
     */
    protected function formatWatZapApiError(string $status, string $rawMsg, mixed $waNumber, string $default): string
    {
        if ($status === '1001') {
            return 'Parameter pengiriman gambar tidak sesuai (Wrong Parameters).';
        }
        if ($status === '1005' || str_contains(strtolower($rawMsg), 'not started')) {
            $numLabel = $waNumber ? " (Nomor: {$waNumber})" : '';

            return "WhatsApp Instance Not Started{$numLabel}. Sesi WhatsApp pada nomor ini di WatZap belum berjalan (status Offline). Silakan buka Member Area WatZap (https://app.watzap.id) -> menu WhatsApp (tab API) -> klik Connect dan Scan QR Code dengan WhatsApp di HP Anda agar statusnya Online.";
        }
        if ($status === '1002') {
            return 'API Key atau Number Key tidak valid / tidak cocok dengan akun WatZap.';
        }
        if ($status === '1003') {
            return 'Nomor pengirim di WatZap sedang Offline. Silakan buka member area WatZap dan lakukan scan ulang QR code.';
        }
        if ($status === '1004') {
            return 'Format nomor tujuan tidak valid.';
        }

        return $rawMsg !== '' ? $rawMsg : $default;
    }

    /**
     * Kirim pesan WhatsApp EKSKLUSIF via Baileys Bot Gateway (+62 851-1142-6699)
     * Tanpa fallback ke WatZap Cloud atau WAHA.
     * Digunakan khusus untuk modul Otomasi WhatsApp / Auto Follow-Up H+1.
     *
     * @return array{success: bool, source: string, message_id: string, status: string, message: string, data?: array, raw?: string}
     */
    public function sendViaBaileys(string $rawPhone, string $message, ?string $sender = '6285111426699'): array
    {
        $cleanPhone = preg_replace('/\D+/', '', $rawPhone);
        if (str_starts_with($cleanPhone, '08')) {
            $cleanPhone = '628' . substr($cleanPhone, 2);
        } elseif (str_starts_with($cleanPhone, '8')) {
            $cleanPhone = '628' . substr($cleanPhone, 1);
        }

        if (strlen($cleanPhone) < 9) {
            return [
                'success' => false,
                'source' => 'Baileys Bot (+62 851-1142-6699)',
                'message_id' => '',
                'status' => '422',
                'message' => 'Nomor WhatsApp tujuan (' . $rawPhone . ') tidak valid.',
            ];
        }

        $baileysUrl = $this->getBaileysUrl();
        $apiKey = $this->getBaileysApiKey();
        $senderNumber = $sender ?: '6285111426699';

        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Api-Key' => $apiKey,
                ])
                ->post("{$baileysUrl}/api/send-message", [
                    'phone' => $cleanPhone,
                    'message' => $message,
                    'sender' => $senderNumber,
                ]);

            if ($response->successful()) {
                $json = $response->json();
                $msgId = (string) ($json['message_id'] ?? $json['messageId'] ?? ('baileys_' . time()));

                return [
                    'success' => true,
                    'source' => 'Baileys Bot (+62 851-1142-6699)',
                    'message_id' => $msgId,
                    'status' => '200',
                    'message' => 'Pesan berhasil dikirim via Baileys Bot (+62 851-1142-6699).',
                    'data' => is_array($json) ? $json : [],
                    'raw' => $response->body(),
                ];
            }

            $body = $response->body();
            $json = $response->json();
            $errMsg = $json['message'] ?? $json['error'] ?? $body;

            return [
                'success' => false,
                'source' => 'Baileys Bot (+62 851-1142-6699)',
                'message_id' => '',
                'status' => (string) $response->status(),
                'message' => 'Gagal via Baileys Bot: ' . $errMsg,
                'raw' => $body,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'source' => 'Baileys Bot (+62 851-1142-6699)',
                'message_id' => '',
                'status' => '500',
                'message' => 'Koneksi ke Baileys Bot gagal: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Sinkronisasi chat dan pesan terbaru dari WAHA VPS ke sistem lokal.
     * Sangat penting agar chat fisik selalu tersinkronisasi realtime tanpa tergantung webhook!
     *
     * @return array<int, array>
     */
    public function syncWahaMessages(int $limitChats = 30, int $limitMessagesPerChat = 20): array
    {
        if (! $this->isWahaEnabled()) {
            return [];
        }

        $wahaUrl = $this->getWahaUrl();
        $apiKey = $this->getWahaApiKey();
        $session = $this->getWahaSession();

        try {
            $chatsRes = Http::timeout(4)
                ->withHeaders(['X-Api-Key' => $apiKey])
                ->get("{$wahaUrl}/api/{$session}/chats");

            if (! $chatsRes->ok()) {
                return [];
            }

            $chats = $chatsRes->json();
            if (! is_array($chats)) {
                return [];
            }

            $syncedEntries = [];
            $chatCount = 0;

            foreach ($chats as $chat) {
                if (! empty($chat['isGroup'])) {
                    continue;
                }

                $chatId = is_array($chat['id']) ? ($chat['id']['_serialized'] ?? '') : (string) ($chat['id'] ?? '');
                if ($chatId === '' || str_contains($chatId, '@g.us') || str_contains($chatId, 'broadcast')) {
                    continue;
                }

                $chatName = trim((string) ($chat['name'] ?? ''));
                $cleanPhone = $this->resolvePhoneOrLid($chatId);
                if (! $cleanPhone || strlen($cleanPhone) < 9) {
                    $cleanPhone = preg_replace('/@.*$/', '', $chatId);
                    $cleanPhone = preg_replace('/\D/', '', (string) $cleanPhone);
                }

                $chatCount++;
                if ($chatCount > $limitChats) {
                    break;
                }

                try {
                    $msgRes = Http::timeout(3)
                        ->withHeaders(['X-Api-Key' => $apiKey])
                        ->get("{$wahaUrl}/api/{$session}/chats/".urlencode($chatId)."/messages?limit={$limitMessagesPerChat}");

                    if ($msgRes->ok()) {
                        $messages = $msgRes->json();
                        if (is_array($messages)) {
                            foreach ($messages as $m) {
                                $msgId = (string) ($m['id'] ?? ('waha_'.uniqid()));
                                $isFromMe = ! empty($m['fromMe']) || ! empty($m['_data']['id']['fromMe']);
                                $direction = $isFromMe ? 'outbound' : 'inbound';
                                $senderRole = $isFromMe ? 'ADMIN' : 'PIC';

                                // Ekstrak profil asli pengirim dari notifyName / pushname WhatsApp
                                $profileName = trim((string) (
                                    $m['pushname']
                                    ?? ($m['_data']['notifyName'] ?? null)
                                    ?? ($m['_data']['pushname'] ?? null)
                                    ?? ($chat['name'] ?? null)
                                    ?? ''
                                ));
                                if (in_array(strtolower($profileName), ['admin', 'anda', 'pic', 'null', 'undefined', ''])) {
                                    $profileName = '';
                                }

                                // Deteksi nomor HP asli jika chatId berupa WhatsApp LID (15-18 digit)
                                $msgCleanPhone = $cleanPhone;
                                if (strlen($msgCleanPhone) > 13 || (! str_starts_with($msgCleanPhone, '628') && ! str_starts_with($msgCleanPhone, '08') && ! str_starts_with($msgCleanPhone, '8'))) {
                                    $authorRaw = (string) ($m['author'] ?? ($m['_data']['author'] ?? ($m['_data']['id']['participant'] ?? '')));
                                    if ($authorRaw !== '') {
                                        $candPhone = $this->resolvePhoneOrLid($authorRaw);
                                        if ($candPhone !== '' && (str_starts_with($candPhone, '628') || str_starts_with($candPhone, '08')) && strlen($candPhone) >= 10 && strlen($candPhone) <= 14) {
                                            $msgCleanPhone = $candPhone;
                                        }
                                    }
                                }

                                $senderName = $isFromMe ? 'Admin' : ($profileName ?: ($chatName ?: $msgCleanPhone));
                                $rawBody = trim((string) ($m['body'] ?? ($m['_data']['body'] ?? '')));
                                $ts = isset($m['timestamp']) ? (int) $m['timestamp'] : time();
                                $epochMs = $ts > 1e11 ? $ts : ($ts * 1000);

                                // Quoted Reply parsing
                                $replyTo = null;
                                if (! empty($m['replyTo']) && is_array($m['replyTo'])) {
                                    $replyTo = [
                                        'id' => (string) ($m['replyTo']['id'] ?? ''),
                                        'senderName' => $isFromMe ? 'PIC' : 'Admin',
                                        'text' => trim((string) ($m['replyTo']['body'] ?? '')),
                                    ];
                                }

                                $hasMedia = ! empty($m['hasMedia']) || ! empty($m['media']);
                                $mediaUrl = null;
                                $mediaType = null;
                                $filename = null;
                                if ($hasMedia) {
                                    $mime = is_array($m['media'] ?? null) ? ($m['media']['mimetype'] ?? '') : ($m['_data']['mimetype'] ?? '');
                                    $filename = is_array($m['media'] ?? null) ? ($m['media']['filename'] ?? null) : ($m['_data']['filename'] ?? null);
                                    $isImage = str_starts_with($mime, 'image/') || (! $mime && str_ends_with(strtolower((string) $filename), '.jpeg')) || (($m['type'] ?? '') === 'image');
                                    $mediaType = $isImage ? 'image' : 'document';

                                    if (is_array($m['media'] ?? null) && ! empty($m['media']['url'])) {
                                        $parsedPath = parse_url((string) $m['media']['url'], PHP_URL_PATH);
                                        if ($parsedPath && str_contains($parsedPath, '/api/files/')) {
                                            $subPath = substr($parsedPath, strpos($parsedPath, '/api/files/') + 11);
                                            $mediaUrl = '/api/watzap-media?file='.urlencode($subPath);
                                        } else {
                                            $mediaUrl = (string) $m['media']['url'];
                                        }
                                    } elseif (is_array($m['media'] ?? null) && ! empty($m['media']['filename'])) {
                                        $mediaUrl = '/api/watzap-media?file='.urlencode("{$session}/".$m['media']['filename']);
                                    } else {
                                        $mediaUrl = '/api/watzap-media?file='.urlencode("{$session}/{$msgId}".($isImage ? '.jpeg' : ''));
                                    }
                                }

                                $entry = [
                                    'messageId' => $msgId,
                                    'phone' => $msgCleanPhone,
                                    'lid' => $cleanPhone !== $msgCleanPhone ? $cleanPhone : null,
                                    'message' => $rawBody,
                                    'media_url' => $mediaUrl,
                                    'media_type' => $mediaType,
                                    'filename' => $filename,
                                    'reply_to' => $replyTo,
                                    'timestamp' => $epochMs,
                                    'status' => 'received',
                                    'direction' => $direction,
                                    'sender' => $senderRole,
                                    'senderName' => $senderName,
                                    'gateway' => 'WAHA_VPS',
                                    'raw' => $m,
                                ];

                                $syncedEntries[] = $entry;

                                try {
                                    if ($msgCleanPhone) {
                                        $dbChat = \App\Models\WhatsAppChat::firstOrCreate(
                                            ['phone_number' => $msgCleanPhone],
                                            [
                                                'customer_name' => $senderName ?: $msgCleanPhone,
                                                'folder' => 'all',
                                                'unread_count' => 0,
                                            ]
                                        );
                                        $dbChat->update([
                                            'last_message' => $rawBody ?: ($mediaType ? "[$mediaType]" : 'Pesan'),
                                            'last_message_at' => date('Y-m-d H:i:s', $ts),
                                        ]);

                                        \App\Models\WhatsAppMessage::firstOrCreate(
                                            ['message_id' => $msgId],
                                            [
                                                'whatsapp_chat_id' => $dbChat->id,
                                                'sender_type' => $isFromMe ? 'admin' : 'customer',
                                                'agent_name' => $senderName,
                                                'message' => $rawBody,
                                                'media_url' => $mediaUrl,
                                                'media_type' => $mediaType,
                                                'reply_to' => $replyTo,
                                                'raw_payload' => $m,
                                                'status' => 'received',
                                                'created_at' => date('Y-m-d H:i:s', $ts),
                                            ]
                                        );
                                    }
                                } catch (\Throwable) {
                                }
                            }
                        }
                    }
                } catch (\Throwable) {
                }
            }

            return $syncedEntries;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Resolves phone or WhatsApp LID (@lid) to a normalized WhatsApp phone number (e.g. 628xxx).
     */
    public function resolvePhoneOrLid(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $str = trim($raw);
        if ($str === '') {
            return '';
        }

        if (str_ends_with($str, '@lid') || (strlen($str) >= 13 && ! str_starts_with($str, '628') && ! str_starts_with($str, '08') && ! str_starts_with($str, '8'))) {
            $lidDigits = preg_replace('/@.*$/', '', $str) ?? '';
            $lidDigits = preg_replace('/\D/', '', $lidDigits) ?? '';

            // 1. Prioritas Resolusi: Cari nomor HP asli yang terhubung dengan LID di riwayat pesan JSON
            $msgFiles = [
                storage_path('app/watzap_messages.json'),
                public_path('workspace-sosmed/watzap_messages.json'),
            ];
            foreach ($msgFiles as $fPath) {
                if (file_exists($fPath)) {
                    $rawJson = @file_get_contents($fPath);
                    if ($rawJson && str_contains($rawJson, $lidDigits)) {
                        $list = json_decode($rawJson, true);
                        if (is_array($list)) {
                            foreach (array_reverse($list) as $item) {
                                $iStr = json_encode($item);
                                if (str_contains($iStr, $lidDigits)) {
                                    $cand = preg_replace('/\D/', '', (string) ($item['phone'] ?? ''));
                                    if (str_starts_with($cand, '628') || str_starts_with($cand, '08')) {
                                        return str_starts_with($cand, '08') ? ('62'.substr($cand, 1)) : $cand;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            // 2. Resolusi via WAHA Contacts API jika sesi WAHA aktif
            try {
                $q = str_contains($str, '@') ? $str : "{$str}@lid";
                $wahaUrl = $this->getWahaUrl().'/api/contacts?session='.urlencode($this->getWahaSession()).'&contactId='.urlencode($q);
                $res = Http::timeout(3)
                    ->withHeaders(['X-Api-Key' => $this->getWahaApiKey()])
                    ->get($wahaUrl);
                if ($res->ok()) {
                    $d = $res->json();
                    $num = $d['number'] ?? ($d['phone'] ?? ($d['id']['user'] ?? ($d['id'] ?? '')));
                    if (is_array($num)) {
                        $num = $num['_serialized'] ?? ($num['user'] ?? '');
                    }
                    $clean = preg_replace('/@.*$/', '', (string) $num) ?? '';
                    $clean = preg_replace('/\D/', '', $clean) ?? '';
                    if (strlen($clean) >= 9 && strlen($clean) <= 15) {
                        if (str_starts_with($clean, '08')) {
                            return '62'.substr($clean, 1);
                        }
                        if (str_starts_with($clean, '8')) {
                            return '62'.$clean;
                        }
                        if (str_starts_with($clean, '62') && strlen($clean) <= 14) {
                            return $clean;
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        $clean = preg_replace('/@.*$/', '', $str) ?? '';
        $clean = preg_replace('/\D/', '', $clean) ?? '';
        if (str_starts_with($clean, '08')) {
            $clean = '62'.substr($clean, 1);
        } elseif (str_starts_with($clean, '8') && strlen($clean) <= 13) {
            $clean = '62'.$clean;
        } elseif (! str_starts_with($clean, '62') && strlen($clean) >= 9 && strlen($clean) <= 13) {
            $clean = '62'.$clean;
        }

        return $clean;
    }

    /**
     * Kirim pesan beserta media/reply ke server Baileys tertentu.
     *
     * @param  array{id?: string, messageId?: string, senderName?: string, text?: string}|null  $replyTo
     * @param  array{base64?: string, mimetype?: string, filename?: string}|null  $fileData
     * @return array{success: bool, message: string, status: string, source: string, message_id: string, data: array, raw: string}
     */
    protected function dispatchToBaileysBot(
        string $baileysUrl,
        string $apiKey,
        string $cleanPhone,
        string $message,
        ?string $mediaUrl = null,
        ?string $mediaType = null,
        ?array $replyTo = null,
        ?array $fileData = null,
        string $source = 'BAILEYS_GATEWAY',
        ?string $sessionKey = null
    ): array {
        try {
            $payload = [
                'phone' => $cleanPhone,
                'message' => $message,
            ];
            if ($sessionKey !== null && $sessionKey !== '') {
                $payload['session'] = $sessionKey;
            }

            if ($fileData && ! empty($fileData['base64'])) {
                $payload['file_base64'] = (string) $fileData['base64'];
                $payload['mimetype'] = $fileData['mimetype'] ?? ($mediaType === 'image' ? 'image/jpeg' : 'application/octet-stream');
                $payload['filename'] = $fileData['filename'] ?? ('file_'.time());
                $payload['media_type'] = $mediaType ?: 'document';
            } elseif ($mediaUrl) {
                $payload['media_url'] = $mediaUrl;
                $payload['media_type'] = $mediaType ?: 'image';
            }

            $replyId = $replyTo['id'] ?? $replyTo['messageId'] ?? null;
            if ($replyId) {
                $payload['reply_to'] = (string) $replyId;
                $payload['reply_text'] = (string) ($replyTo['text'] ?? $replyTo['body'] ?? '');
            }

            $response = Http::timeout(25)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Api-Key' => $apiKey,
                ])
                ->post("{$baileysUrl}/api/send-message", $payload);

            if ($response->successful()) {
                $json = $response->json();
                $msgId = (string) ($json['message_id'] ?? $json['messageId'] ?? ('baileys_'.time()));

                return [
                    'success' => true,
                    'source' => $source,
                    'message_id' => $msgId,
                    'status' => '200',
                    'message' => 'Pesan berhasil dikirim via '.$source.'.',
                    'data' => is_array($json) ? $json : [],
                    'raw' => $response->body(),
                ];
            }

            $rawBody = $response->body();
            $jsonMsg = $response->json('message');
            $cleanError = $this->formatBaileysHttpError($response->status(), $jsonMsg, $rawBody);
            $safeRaw = $this->isHtmlPayload($rawBody) ? '' : (mb_strlen($rawBody) > 500 ? mb_substr($rawBody, 0, 500).'...' : $rawBody);

            return [
                'success' => false,
                'source' => $source,
                'message_id' => 'err_'.uniqid(),
                'status' => (string) $response->status(),
                'message' => $cleanError,
                'data' => [],
                'raw' => $safeRaw,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'source' => $source,
                'message_id' => 'err_'.uniqid(),
                'status' => '500',
                'message' => 'Gagal menghubungi server Baileys: '.$e->getMessage(),
                'data' => [],
                'raw' => '',
            ];
        }
    }

    /**
     * Send Omnichannel message with Dual-Gateway (WAHA VPS primary + WatZap fallback)
     * and native quoted reply support.
     *
     * @param  array{id?: string, messageId?: string, senderName?: string, text?: string}|null  $replyTo
     * @return array{success: bool, message: string, status: string, source: string, message_id: string, data: array, raw: string}
     */
    public function sendOmnichannel(string $rawPhone, string $message, ?string $mediaUrl = null, ?string $mediaType = null, ?array $replyTo = null, ?array $fileData = null, bool $useBroadcastBot = false, bool $exclusiveBaileys = false): array
    {
        $cleanPhone = $this->resolvePhoneOrLid($rawPhone);
        if (! $cleanPhone) {
            return [
                'success' => false,
                'message' => 'Nomor telepon tujuan tidak valid.',
                'status' => 'invalid_phone',
                'source' => 'NONE',
                'message_id' => 'err_'.uniqid(),
                'data' => [],
                'raw' => '',
            ];
        }

        // 0. Jika ditujukan khusus untuk WA Broadcast Outbound, gunakan Baileys Broadcast Bot secara eksklusif
        if ($useBroadcastBot) {
            if (! $this->isBaileysBroadcastEnabled()) {
                return [
                    'success' => false,
                    'message' => 'Gateway Baileys Broadcast belum aktif atau URL server belum dikonfigurasi.',
                    'status' => 'broadcast_gateway_disabled',
                    'source' => 'BAILEYS_BROADCAST',
                    'message_id' => 'err_'.uniqid(),
                    'data' => [],
                    'raw' => '',
                ];
            }

            return $this->dispatchToBaileysBot(
                $this->getBaileysBroadcastUrl(),
                $this->getBaileysBroadcastApiKey(),
                $cleanPhone,
                $message,
                $mediaUrl,
                $mediaType,
                $replyTo,
                $fileData,
                'BAILEYS_BROADCAST',
                'broadcast'
            );
        }

        // 1. Prioritaskan Baileys Bot Gateway jika aktif (Single Gateway Nomor Khusus)
        if ($this->isBaileysEnabled()) {
            $baileysResult = $this->dispatchToBaileysBot(
                $this->getBaileysUrl(),
                $this->getBaileysApiKey(),
                $cleanPhone,
                $message,
                $mediaUrl,
                $mediaType,
                $replyTo,
                $fileData,
                'BAILEYS_GATEWAY'
            );

            if ($baileysResult['success'] || $exclusiveBaileys) {
                return $baileysResult;
            }
            // Fallback lanjut ke WAHA VPS atau WatZap Cloud jika Baileys offline (khusus mode non-exclusive)
        }

        // 2. Prioritaskan Pengiriman via WAHA VPS (Super Cepat & Native Quoted Reply)
        if ($this->isWahaEnabled()) {
            try {
                $hasFile = ($fileData && ! empty($fileData['base64'])) || ! empty($mediaUrl);
                $endpoint = $hasFile
                    ? ($mediaType === 'image' ? '/api/sendImage' : '/api/sendFile')
                    : '/api/sendText';

                $wahaUrl = $this->getWahaUrl().$endpoint;
                $payload = [
                    'session' => $this->getWahaSession(),
                    'chatId' => "{$cleanPhone}@c.us",
                ];

                if ($fileData && ! empty($fileData['base64'])) {
                    $payload['file'] = [
                        'mimetype' => $fileData['mimetype'] ?? ($mediaType === 'image' ? 'image/jpeg' : 'application/octet-stream'),
                        'filename' => $fileData['filename'] ?? ('file_'.time()),
                        'data' => (string) $fileData['base64'],
                    ];
                    if ($message !== '') {
                        $payload['caption'] = $message;
                    }
                } elseif ($mediaUrl) {
                    $payload['file'] = ['url' => $mediaUrl];
                    if ($message !== '') {
                        $payload['caption'] = $message;
                    }
                } else {
                    $payload['text'] = $message;
                }

                $replyId = $replyTo['id'] ?? $replyTo['messageId'] ?? null;
                if ($replyId) {
                    $payload['reply_to'] = (string) $replyId;
                }

                $response = Http::timeout(6)
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'X-Api-Key' => $this->getWahaApiKey(),
                    ])
                    ->post($wahaUrl, $payload);

                if (! $response->successful() && isset($payload['reply_to'])) {
                    // Fallback retry tanpa reply_to jika ID pesan yang dibalas tidak ditemukan di memory WhatsApp
                    unset($payload['reply_to']);
                    $response = Http::timeout(6)
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'X-Api-Key' => $this->getWahaApiKey(),
                        ])
                        ->post($wahaUrl, $payload);
                }

                if ($response->successful()) {
                    $json = $response->json();
                    $msgId = 'waha_'.time();
                    if (isset($json['id'])) {
                        $msgId = is_array($json['id']) ? (string) ($json['id']['_serialized'] ?? $json['id']['id'] ?? $msgId) : (string) $json['id'];
                    }

                    return [
                        'success' => true,
                        'source' => 'WAHA_VPS',
                        'message_id' => $msgId,
                        'status' => '200',
                        'message' => 'Pesan berhasil dikirim via WAHA VPS.',
                        'data' => is_array($json) ? $json : [],
                        'raw' => $response->body(),
                    ];
                }
            } catch (Throwable) {
                // Lanjut fallback ke WatZap API
            }
        }

        // 2. Fallback ke WatZap Cloud API
        if ($mediaUrl) {
            if ($mediaType === 'image') {
                $result = $this->sendImage($cleanPhone, $mediaUrl, $message ?: null, 'inbox');
            } else {
                $result = $this->sendFile($cleanPhone, $mediaUrl, $message ?: null, 'inbox');
            }
        } else {
            $result = $this->sendMessage($cleanPhone, $message, 'inbox');
        }

        $result['source'] = 'WATZAP';
        $result['message_id'] = 'out_'.uniqid();

        return $result;
    }

    public function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '08')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Send a WhatsApp message via WatZap REST API.
     *
     * @return array{success: bool, message: string, status: string, data: array, raw: string}
     */
    public function sendMessage(string $rawPhone, string $message, ?string $channel = null): array
    {
        if (! $this->isConfigured($channel)) {
            return [
                'success' => false,
                'message' => 'WatZap belum dikonfigurasi. Silakan lengkapi API Key dan Number Key di halaman Setup WhatsApp.',
                'status' => 'unconfigured',
                'data' => [],
                'raw' => '',
            ];
        }

        $phone = $this->normalizePhone($rawPhone);
        if (! $phone) {
            return [
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid (harus 10-15 digit, diawali 08/62).',
                'status' => 'invalid_phone',
                'data' => [],
                'raw' => '',
            ];
        }

        try {
            $url = $this->getBaseUrl().'/send_message';
            $response = Http::timeout(20)
                ->asJson()
                ->acceptJson()
                ->post($url, [
                    'api_key' => $this->getApiKey($channel),
                    'number_key' => $this->getNumberKey($channel),
                    'phone_no' => $phone,
                    'message' => $message,
                ]);

            $json = $response->json();
            $rawBody = $response->body();

            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $rawMsg = (string) ($json['message'] ?? '');

            $msg = $isSuccess
                ? ($rawMsg ?: 'Pesan berhasil dikirim via WatZap.')
                : $this->formatWatZapApiError($status, $rawMsg, $json['wa_number'] ?? null, 'Gagal mengirim pesan via WatZap.');

            return [
                'success' => $isSuccess,
                'message' => $msg,
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $rawBody,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send a document/file with optional caption via WatZap REST API (/send_file_url).
     *
     * @return array{success: bool, message: string, status: string, data: array, raw: string}
     */
    public function sendFile(string $rawPhone, string $fileUrl, ?string $caption = null, ?string $channel = null): array
    {
        if (! $this->isConfigured($channel)) {
            return [
                'success' => false,
                'message' => 'WatZap belum dikonfigurasi. Silakan lengkapi API Key dan Number Key di halaman Setup WhatsApp.',
                'status' => 'unconfigured',
                'data' => [],
                'raw' => '',
            ];
        }

        $phone = $this->normalizePhone($rawPhone);
        if (! $phone) {
            return [
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid (harus 10-15 digit, diawali 08/62).',
                'status' => 'invalid_phone',
                'data' => [],
                'raw' => '',
            ];
        }

        try {
            $url = $this->getBaseUrl().'/send_file_url';
            $payload = [
                'api_key' => $this->getApiKey($channel),
                'number_key' => $this->getNumberKey($channel),
                'phone_no' => $phone,
                'url' => $fileUrl,
            ];

            if ($caption !== null && trim($caption) !== '') {
                $payload['message'] = $caption;
            }

            $response = Http::timeout(30)
                ->asJson()
                ->acceptJson()
                ->post($url, $payload);

            $json = $response->json();
            $rawBody = $response->body();

            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $rawMsg = (string) ($json['message'] ?? '');

            return [
                'success' => $isSuccess,
                'message' => $rawMsg ?: ($isSuccess ? 'File berhasil dikirim via WatZap.' : 'Gagal mengirim file via WatZap.'),
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $rawBody,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send an image with optional caption via WatZap REST API (/send_image_url).
     *
     * @return array{success: bool, message: string, status: string, data: array, raw: string}
     */
    public function sendImage(string $rawPhone, string $imageUrl, ?string $caption = null, ?string $channel = null): array
    {
        if (! $this->isConfigured($channel)) {
            return [
                'success' => false,
                'message' => 'WatZap belum dikonfigurasi. Silakan lengkapi API Key dan Number Key di halaman Setup WhatsApp.',
                'status' => 'unconfigured',
                'data' => [],
                'raw' => '',
            ];
        }

        $phone = $this->normalizePhone($rawPhone);
        if (! $phone) {
            return [
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid (harus 10-15 digit, diawali 08/62).',
                'status' => 'invalid_phone',
                'data' => [],
                'raw' => '',
            ];
        }

        try {
            $url = $this->getBaseUrl().'/send_image_url';
            $payload = [
                'api_key' => $this->getApiKey($channel),
                'number_key' => $this->getNumberKey($channel),
                'phone_no' => $phone,
                'url' => $imageUrl,
            ];

            if ($caption !== null && trim($caption) !== '') {
                $payload['message'] = $caption;
            }

            $response = Http::timeout(25)
                ->asJson()
                ->acceptJson()
                ->post($url, $payload);

            $json = $response->json();
            $rawBody = $response->body();

            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $rawMsg = (string) ($json['message'] ?? '');

            $msg = $isSuccess
                ? ($rawMsg ?: 'Gambar berhasil dikirim via WatZap.')
                : $this->formatWatZapApiError($status, $rawMsg, $json['wa_number'] ?? null, 'Gagal mengirim gambar via WatZap.');

            return [
                'success' => $isSuccess,
                'message' => $msg,
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $rawBody,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Validate whether a phone number is registered and active on WhatsApp via WatZap REST API.
     *
     * @return array{success: bool, is_valid: bool, message: string, status: string, data: array, raw: string}
     */
    public function validateNumber(string $rawPhone): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'is_valid' => false,
                'message' => 'WatZap belum dikonfigurasi. Silakan isi API Key dan Number Key di halaman Setup WhatsApp.',
                'status' => 'unconfigured',
                'data' => [],
                'raw' => '',
            ];
        }

        $phone = $this->normalizePhone($rawPhone);
        if (! $phone) {
            return [
                'success' => false,
                'is_valid' => false,
                'message' => 'Format nomor WhatsApp tidak valid (harus 10-15 digit, diawali 08/62).',
                'status' => 'invalid_phone',
                'data' => [],
                'raw' => '',
            ];
        }

        try {
            $url = $this->getBaseUrl().'/validate_number';
            $response = Http::timeout(15)
                ->asJson()
                ->acceptJson()
                ->post($url, [
                    'api_key' => $this->getApiKey(),
                    'number_key' => $this->getNumberKey(),
                    'phone_no' => $phone,
                ]);

            $json = $response->json();
            $rawBody = $response->body();

            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $rawMsg = (string) ($json['message'] ?? '');

            return [
                'success' => $isSuccess,
                'is_valid' => $isSuccess,
                'message' => $rawMsg ?: ($isSuccess ? 'Nomor terdaftar aktif di WhatsApp.' : 'Nomor tidak terdaftar di WhatsApp.'),
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $rawBody,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'is_valid' => false,
                'message' => 'Koneksi ke WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check API Key and get connected account/sender info.
     *
     * @return array{success: bool, message: string, status: string, data: array, raw: string}
     */
    public function checkingKey(?string $apiKey = null): array
    {
        $key = $apiKey !== null && trim($apiKey) !== '' ? trim($apiKey) : $this->getApiKey();
        if ($key === '') {
            return [
                'success' => false,
                'message' => 'API Key belum diisi.',
                'status' => 'empty_key',
                'data' => [],
                'raw' => '',
            ];
        }

        try {
            $url = $this->getBaseUrl().'/checking_key';
            $response = Http::timeout(15)
                ->asJson()
                ->acceptJson()
                ->post($url, [
                    'api_key' => $key,
                ]);

            $json = $response->json();
            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $rawMsg = strtolower((string) ($json['message'] ?? ''));
            $isSuccess = ($status === '200' || $status === '1' || ($json['status'] ?? null) === true || $ack === 'successfully' || $rawMsg === 'successfully');
            $msg = (string) ($json['message'] ?? ($isSuccess ? 'API Key valid' : 'API Key tidak valid'));

            return [
                'success' => $isSuccess,
                'message' => $msg,
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $response->body(),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke server WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
                'raw' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get summary status of the current sender device.
     */
    public function getDeviceStatus(?string $channel = null): array
    {
        if (! $this->isConfigured($channel)) {
            return [
                'configured' => false,
                'status' => 'Belum Dikonfigurasi',
                'online' => false,
                'phone' => '-',
                'account_name' => '-',
                'package' => '-',
            ];
        }

        $check = $this->checkingKey($this->getApiKey($channel));
        if (! $check['success']) {
            return [
                'configured' => true,
                'status' => 'Periksa API Key / Koneksi',
                'online' => false,
                'phone' => '-',
                'account_name' => '-',
                'package' => '-',
                'message' => $check['message'],
            ];
        }

        $data = $check['data']['data'] ?? $check['data'] ?? [];

        $accountData = $data['account'] ?? [];
        $accountName = $data['name'] ?? ($accountData['name'] ?? $accountData['email'] ?? $data['account_name'] ?? '-');

        $packageData = $data['package'] ?? [];
        $packageName = $data['plan'] ?? ($packageData['name'] ?? $packageData['status'] ?? $data['package_name'] ?? '-');

        $senders = $data['licenses_key'] ?? $data['senders'] ?? [];
        $currentNumberKey = $this->getNumberKey($channel);

        $senderMatch = null;
        if (is_array($senders)) {
            foreach ($senders as $s) {
                $key = (string) ($s['key'] ?? $s['number_key'] ?? '');
                if ($key !== '' && $key === $currentNumberKey) {
                    $senderMatch = $s;
                    break;
                }
            }
            if ($senderMatch === null && ! empty($senders)) {
                $senderMatch = $senders[0];
            }
        }

        $isConnected = isset($senderMatch['is_connected']) ? (bool) $senderMatch['is_connected'] : null;
        $senderStatus = (string) ($senderMatch['status'] ?? ($isConnected ? 'Online' : 'Offline'));
        $isOnline = $isConnected === true || strcasecmp($senderStatus, 'online') === 0;
        $phone = (string) ($senderMatch['wa_number'] ?? $senderMatch['sender_number'] ?? $senderMatch['phone_number'] ?? $senderMatch['phone'] ?? '-');

        return [
            'configured' => true,
            'status' => $isOnline ? 'Online' : ($senderStatus ?: 'Offline'),
            'online' => $isOnline,
            'phone' => $phone,
            'account_name' => $accountName,
            'package' => $packageName,
        ];
    }

    /**
     * Get list of all available sender devices from WatZap account.
     *
     * @return array<int, array{key: string, phone: string, is_connected: bool|null, is_online: bool, status: string, plan: string, label: string}>
     */
    public function getAvailableSenders(?string $apiKey = null): array
    {
        $check = $this->checkingKey($apiKey);
        if (! $check['success']) {
            return [];
        }

        $data = $check['data']['data'] ?? $check['data'] ?? [];
        $licenses = $data['licenses_key'] ?? $data['senders'] ?? [];
        if (! is_array($licenses)) {
            return [];
        }

        $results = [];
        foreach ($licenses as $lic) {
            $key = (string) ($lic['key'] ?? $lic['number_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $isConnected = isset($lic['is_connected']) ? (bool) $lic['is_connected'] : null;
            $status = (string) ($lic['status'] ?? ($isConnected ? 'Online' : 'Offline'));
            $isOnline = $isConnected === true || strcasecmp($status, 'online') === 0;
            $wa = (string) ($lic['wa_number'] ?? $lic['sender_number'] ?? $lic['phone'] ?? '');

            $results[] = [
                'key' => $key,
                'phone' => $wa,
                'is_connected' => $isConnected,
                'is_online' => $isOnline,
                'status' => $isOnline ? 'Online' : ($status ?: 'Offline'),
                'plan' => (string) ($lic['plan'] ?? ''),
                'label' => $wa !== '' ? "{$wa} (".($isOnline ? 'Online' : 'Offline').')' : $key,
            ];
        }

        return $results;
    }

    /**
     * Intelligently resolve input number key against connected WatZap licenses,
     * correcting font confusions (such as uppercase 'I' vs lowercase 'l' or digit '1'),
     * or looking up license by phone number.
     */
    public function resolveNumberKey(string $input, ?string $apiKey = null): string
    {
        $clean = trim($input);
        if ($clean === '') {
            return '';
        }

        $senders = $this->getAvailableSenders($apiKey);
        if (empty($senders)) {
            return $clean;
        }

        // 1. Direct exact match
        foreach ($senders as $s) {
            if ($s['key'] === $clean) {
                return $s['key'];
            }
        }

        // 2. Match by phone digits
        $phoneDigits = preg_replace('/[^0-9]/', '', $clean) ?? '';
        if (strlen($phoneDigits) >= 9) {
            foreach ($senders as $s) {
                $licPhone = preg_replace('/[^0-9]/', '', $s['phone']) ?? '';
                if ($licPhone === $phoneDigits || str_ends_with($licPhone, substr($phoneDigits, -9))) {
                    return $s['key'];
                }
            }
        }

        // 3. Match fuzzy (e.g. font confusion between 'l', 'I', '1')
        $cleanNormalized = strtolower(str_replace(['1', 'I', '|'], 'l', $clean));
        foreach ($senders as $s) {
            $keyNormalized = strtolower(str_replace(['1', 'I', '|'], 'l', $s['key']));
            if ($keyNormalized === $cleanNormalized) {
                return $s['key'];
            }
        }

        return $clean;
    }

    /**
     * Register / Set Webhook URL to WatZap API.
     *
     * @return array{success: bool, message: string, status: string, data: array}
     */
    public function setWebhook(string $webhookUrl, ?string $channel = 'inbox', ?string $overrideApiKey = null, ?string $overrideNumberKey = null): array
    {
        $apiKey = $overrideApiKey !== null && trim($overrideApiKey) !== ''
            ? trim($overrideApiKey)
            : $this->getApiKey($channel);

        $rawNumberKey = $overrideNumberKey !== null && trim($overrideNumberKey) !== ''
            ? trim($overrideNumberKey)
            : $this->getNumberKey($channel);

        $numberKey = $this->resolveNumberKey($rawNumberKey, $apiKey);

        if ($apiKey === '' || $numberKey === '') {
            return [
                'success' => false,
                'message' => 'API Key atau Number Key untuk channel ini belum dikonfigurasi.',
                'status' => 'not_configured',
                'data' => [],
            ];
        }

        try {
            $url = $this->getBaseUrl().'/set_webhook';
            $response = Http::timeout(15)
                ->asJson()
                ->acceptJson()
                ->post($url, [
                    'api_key' => $apiKey,
                    'number_key' => $numberKey,
                    'endpoint_url' => $webhookUrl,
                    'webhook_url' => $webhookUrl,
                ]);

            $json = $response->json();
            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $msg = (string) ($json['message'] ?? ($isSuccess ? 'Webhook berhasil didaftarkan ke WatZap.' : 'Gagal mendaftarkan webhook.'));

            return [
                'success' => $isSuccess,
                'message' => $msg,
                'status' => $status,
                'data' => is_array($json) ? $json : [],
                'raw' => $response->body(),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke server WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
            ];
        }
    }

    /**
     * Get currently registered Webhook from WatZap API.
     *
     * @return array{success: bool, message: string, status: string, data: array}
     */
    public function getWebhook(?string $channel = 'inbox', ?string $overrideApiKey = null, ?string $overrideNumberKey = null): array
    {
        $apiKey = $overrideApiKey !== null && trim($overrideApiKey) !== ''
            ? trim($overrideApiKey)
            : $this->getApiKey($channel);

        $rawNumberKey = $overrideNumberKey !== null && trim($overrideNumberKey) !== ''
            ? trim($overrideNumberKey)
            : $this->getNumberKey($channel);

        $numberKey = $this->resolveNumberKey($rawNumberKey, $apiKey);

        if ($apiKey === '' || $numberKey === '') {
            return [
                'success' => false,
                'message' => 'API Key atau Number Key belum diisi.',
                'status' => 'not_configured',
                'data' => [],
            ];
        }

        try {
            $url = $this->getBaseUrl().'/get_webhook';
            $response = Http::timeout(15)
                ->asJson()
                ->acceptJson()
                ->post($url, [
                    'api_key' => $apiKey,
                    'number_key' => $numberKey,
                ]);

            $json = $response->json();
            $status = (string) ($json['status'] ?? $response->status());
            $ack = strtolower((string) ($json['ack'] ?? ''));
            $isSuccess = ($status === '200' || $ack === 'successfully');
            $msg = (string) ($json['message'] ?? ($isSuccess ? 'Berhasil mengambil data webhook.' : 'Gagal mengambil webhook.'));

            return [
                'success' => $isSuccess,
                'message' => $msg,
                'status' => $status,
                'data' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Koneksi ke server WatZap gagal: '.$e->getMessage(),
                'status' => 'connection_error',
                'data' => [],
            ];
        }
    }
}
