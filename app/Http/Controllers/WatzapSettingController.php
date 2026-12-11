<?php

namespace App\Http\Controllers;

use App\Models\BroadcastDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\WatzapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WatzapSettingController extends Controller
{
    /**
     * Tampilan utama Pengaturan WhatsApp Gateway (Baileys Bot).
     */
    public function index(Request $request, WatzapService $watzap): View
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->canAccessFeature('watzap_settings') || $user->canAccessFeature('broadcasts_create')),
            403,
            'Akses terbatas: Fitur Setup WhatsApp Gateway tidak diaktifkan untuk akun Anda.'
        );

        $isSuperAdmin = $user->isSuperAdmin();
        $isManagerScope = $user->canViewAllOperationalData();

        // Kredensial Baileys Gateway Utama (Internal, Format Keep, Auto-FU H+1, Inbox)
        $baileysBotEnabled = $watzap->isBaileysEnabled();
        $baileysBotUrl = $isSuperAdmin ? $watzap->getBaileysUrl() : '';
        $baileysBotApiKey = $isSuperAdmin ? $watzap->getBaileysApiKey() : '';
        $baileysStatus = $isManagerScope ? $watzap->getBaileysStatus(forceFresh: true) : ['online' => false, 'status' => 'HIDDEN'];
        $baileysAuthSavedAt = $isSuperAdmin ? Setting::get('baileys_auth_saved_at') : null;
        $baileysHasSavedSession = $isSuperAdmin ? ! empty(Setting::get('baileys_auth_session')) : false;

        // Kredensial Baileys Broadcast Bot (Khusus WA Broadcast Activity Outbound)
        $baileysBroadcastEnabled = $watzap->isBaileysBroadcastEnabled();
        $baileysBroadcastUrl = $watzap->getBaileysBroadcastUrl();
        $baileysBroadcastApiKey = $isSuperAdmin ? $watzap->getBaileysBroadcastApiKey() : '';
        $baileysBroadcastStatus = $isManagerScope ? $watzap->getBaileysBroadcastStatus(forceFresh: true) : ['online' => false, 'status' => 'HIDDEN'];
        $baileysBroadcastAuthSavedAt = $isSuperAdmin ? Setting::get('baileys_broadcast_auth_saved_at') : null;
        $baileysBroadcastHasSavedSession = $isSuperAdmin ? ! empty(Setting::get('baileys_broadcast_auth_session')) : false;

        $broadcastDevices = $watzap->getBroadcastDevices($user, onlyOwnedForAdmin: true);
        foreach ($broadcastDevices as $device) {
            if ($device->session_key === 'broadcast' && $isManagerScope) {
                $device->syncStatus($baileysBroadcastStatus);
            } else {
                $watzap->getBroadcastDeviceStatus($device);
            }
        }

        if ($user->isGuest()) {
            $baileysBotApiKey = $baileysBotApiKey ? '********' : '';
            $baileysBroadcastApiKey = $baileysBroadcastApiKey ? '********' : '';
        }

        $canManageOwnDevices = ! $user->isGuest() && ($isSuperAdmin || $user->canAccessFeature('watzap_settings') || $user->canAccessFeature('broadcasts_create'));
        $adminUsers = collect();
        if ($isSuperAdmin || $user->isManager()) {
            $adminUsers = User::query()
                ->whereIn('role', ['superadmin', 'manager', 'admin', 'user'])
                ->orderBy('kode_sosmed_norm')
                ->orderBy('name')
                ->get(['id', 'name', 'username', 'role', 'kode_sosmed_norm']);
        }

        return view('settings.watzap', [
            'baileysBotEnabled' => $baileysBotEnabled,
            'baileysBotUrl' => $baileysBotUrl,
            'baileysBotApiKey' => $baileysBotApiKey,
            'baileysStatus' => $baileysStatus,
            'baileysAuthSavedAt' => $baileysAuthSavedAt,
            'baileysHasSavedSession' => $baileysHasSavedSession,
            'baileysBroadcastEnabled' => $baileysBroadcastEnabled,
            'baileysBroadcastUrl' => $baileysBroadcastUrl,
            'baileysBroadcastApiKey' => $baileysBroadcastApiKey,
            'baileysBroadcastStatus' => $baileysBroadcastStatus,
            'baileysBroadcastAuthSavedAt' => $baileysBroadcastAuthSavedAt,
            'baileysBroadcastHasSavedSession' => $baileysBroadcastHasSavedSession,
            'broadcastDevices' => $broadcastDevices,
            'isSuperAdmin' => $isSuperAdmin,
            'isManagerScope' => $isManagerScope,
            'canManageOwnDevices' => $canManageOwnDevices,
            'userKodeSosmed' => $user->normalizedKodeSosmed(),
            'adminUsers' => $adminUsers,
        ]);
    }

    /**
     * Simpan konfigurasi Baileys Gateway.
     */
    public function update(Request $request, WatzapService $watzap): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang dapat mengubah pengaturan ini.');

        $validated = $request->validate([
            'baileys_bot_enabled' => ['nullable', 'in:0,1'],
            'baileys_bot_url' => ['nullable', 'string', 'max:255'],
            'baileys_bot_api_key' => ['nullable', 'string', 'max:255'],
            'baileys_broadcast_enabled' => ['nullable', 'in:0,1'],
            'baileys_broadcast_url' => ['nullable', 'string', 'max:255'],
            'baileys_broadcast_api_key' => ['nullable', 'string', 'max:255'],
        ]);

        if ($request->has('baileys_bot_enabled')) {
            Setting::set('baileys_bot_enabled', $validated['baileys_bot_enabled'] ?? '1');
        }
        if ($request->has('baileys_bot_url')) {
            Setting::set('baileys_bot_url', trim($validated['baileys_bot_url'] ?? 'http://127.0.0.1:3000'));
        }
        if ($request->has('baileys_bot_api_key')) {
            Setting::set('baileys_bot_api_key', trim($validated['baileys_bot_api_key'] ?? ''));
        }

        if ($request->has('baileys_broadcast_enabled')) {
            Setting::set('baileys_broadcast_enabled', $validated['baileys_broadcast_enabled'] ?? '0');
        }
        if ($request->has('baileys_broadcast_url')) {
            Setting::set('baileys_broadcast_url', trim($validated['baileys_broadcast_url'] ?? ''));
        }
        if ($request->has('baileys_broadcast_api_key')) {
            Setting::set('baileys_broadcast_api_key', trim($validated['baileys_broadcast_api_key'] ?? ''));
        }

        // Hapus cache status agar ter-refresh
        cache()->forget('baileys_status_cache_v2');
        cache()->forget('baileys_broadcast_status_cache_v2');

        return redirect()->route('settings.watzap.index')->with(
            'success',
            'Pengaturan WhatsApp Gateway (Baileys) berhasil disimpan.',
        );
    }

    /**
     * Uji coba kirim pesan WhatsApp menggunakan Baileys Bot.
     */
    public function testSend(Request $request, WatzapService $watzap): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || (! $user->isSuperAdmin() && ! $user->canAccessFeature('watzap_settings') && ! $user->canAccessFeature('broadcasts_create')), 403, 'Akses terbatas.');

        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:9', 'max:25'],
            'message' => ['required', 'string', 'max:1000'],
            'target' => ['nullable', 'string', 'max:40'],
        ]);

        $target = (string) ($validated['target'] ?? 'default');
        if (str_starts_with($target, 'device:')) {
            $deviceId = (int) substr($target, 7);
            $device = BroadcastDevice::findOrFail($deviceId);
            abort_unless($device->isUsableForBroadcastBy($user), 403, 'Akses ditolak: Nomor pengirim ini bukan milik Anda.');
            $res = $watzap->sendViaBroadcastDevice($device, $validated['phone'], $validated['message']);
        } else {
            abort_unless($user->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat menguji kirim lewat Gateway Utama.');
            $useBroadcastBot = $target === 'broadcast';
            $res = $watzap->sendOmnichannel($validated['phone'], $validated['message'], null, null, null, null, $useBroadcastBot);
        }

        if (! empty($res['success'])) {
            return redirect()->route('settings.watzap.index')->with(
                'success',
                "Uji coba kirim pesan WhatsApp berhasil ke {$validated['phone']} via Baileys Bot! (" . ($res['message'] ?? 'Terkirim') . ')',
            );
        }

        return redirect()->route('settings.watzap.index')->with(
            'error',
            'Gagal mengirim pesan uji coba: ' . ($res['message'] ?? 'Periksa koneksi WhatsApp Bot.'),
        );
    }

    /**
     * AJAX endpoint untuk mengecek status dan QR Code Baileys secara real-time.
     */
    public function checkBaileys(Request $request, WatzapService $watzap): JsonResponse
    {
        $isBroadcast = $request->query('target', $request->input('target', 'default')) === 'broadcast';
        $res = $isBroadcast
            ? $watzap->getBaileysBroadcastStatus(forceFresh: true)
            : $watzap->getBaileysStatus(forceFresh: true);

        return response()->json([
            'success' => $res['online'],
            'status' => $res['status'],
            'phone' => $res['phone'] ?? null,
            'name' => $res['name'] ?? null,
            'message' => $res['message'],
            'hasQR' => $res['hasQR'] ?? false,
            'qr' => $res['qr'] ?? null,
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * AJAX endpoint untuk mereset sesi WhatsApp Baileys dan memunculkan QR Code baru.
     */
    public function resetBaileys(Request $request, WatzapService $watzap): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang dapat mereset sesi WhatsApp.');

        $isBroadcast = $request->query('target', $request->input('target', 'default')) === 'broadcast';
        $result = $isBroadcast
            ? $watzap->resetBaileysBroadcastSession()
            : $watzap->resetBaileysSession();

        return response()->json($result, $result['success'] ? 200 : 500);
    }

    /**
     * Tambah nomor perangkat WhatsApp Broadcast baru (multi-sesi per Admin atau Global).
     */
    public function storeDevice(Request $request, WatzapService $watzap): JsonResponse
    {
        $user = $request->user();
        abort_if(
            ! $user || $user->isGuest() || (! $user->isSuperAdmin() && ! $user->canAccessFeature('watzap_settings') && ! $user->canAccessFeature('broadcasts_create')),
            403,
            'Anda tidak memiliki izin menambah nomor WhatsApp Broadcast.'
        );

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'server_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $defaultUrl = $watzap->getBaileysBroadcastUrl() ?: $watzap->getBaileysUrl();
        $customUrl = $user->isSuperAdmin() ? trim((string) ($validated['server_url'] ?? '')) : '';
        if ($defaultUrl === '' && $customUrl === '') {
            return response()->json([
                'success' => false,
                'message' => 'URL Server Baileys Broadcast belum dikonfigurasi oleh Superadmin. Hubungi Superadmin untuk mengatur Konfigurasi Server Gateway terlebih dahulu.',
            ], 422);
        }

        $sessionKey = 'bc_' . Str::lower(Str::random(8));
        while (BroadcastDevice::where('session_key', $sessionKey)->exists()) {
            $sessionKey = 'bc_' . Str::lower(Str::random(8));
        }

        // Tentukan kepemilikan perangkat:
        // - Superadmin/Manager dapat menetapkan owner_user_id secara eksplisit (atau kosong untuk Global)
        // - Admin/Staff selalu otomatis terikat ke akun & kode_sosmed miliknya sendiri
        $ownerId = null;
        $ownerKodeNorm = null;
        if ($user->isSuperAdmin() || $user->isManager()) {
            if (! empty($validated['owner_user_id'])) {
                $ownerUser = User::find((int) $validated['owner_user_id']);
                if ($ownerUser) {
                    $ownerId = $ownerUser->id;
                    $norm = $ownerUser->normalizedKodeSosmed();
                    $ownerKodeNorm = $norm !== '' ? $norm : null;
                }
            }
        } else {
            $ownerId = $user->id;
            $norm = $user->normalizedKodeSosmed();
            $ownerKodeNorm = $norm !== '' ? $norm : null;
        }

        $createData = [
            'label' => trim($validated['label']),
            'session_key' => $sessionKey,
            'server_url' => $customUrl !== '' && rtrim($customUrl, '/') !== $defaultUrl ? rtrim($customUrl, '/') : null,
            'api_key' => $user->isSuperAdmin() ? (trim((string) ($validated['api_key'] ?? '')) ?: null) : null,
            'status' => 'disconnected',
            'is_active' => true,
        ];
        if (Schema::hasColumn('broadcast_devices', 'user_id')) {
            $createData['user_id'] = $ownerId;
        }
        if (Schema::hasColumn('broadcast_devices', 'kode_sosmed_norm')) {
            $createData['kode_sosmed_norm'] = $ownerKodeNorm;
        }

        $device = BroadcastDevice::create($createData);

        Setting::set('baileys_broadcast_enabled', '1');
        $status = $watzap->getBroadcastDeviceStatus($device, forceFresh: true, initSocket: true);

        return response()->json([
            'success' => true,
            'message' => 'Nomor broadcast berhasil ditambahkan. Silakan scan QR untuk menghubungkan.',
            'device' => $this->formatDeviceJson($device->fresh(), $status),
        ]);
    }

    /**
     * Perbarui nama/label perangkat Broadcast (inline edit).
     */
    public function updateDevice(Request $request, BroadcastDevice $device): JsonResponse
    {
        $user = $request->user();
        abort_unless($device->isManageableBy($user), 403, 'Akses ditolak: Perangkat ini dimiliki admin lain.');

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'server_url' => ['nullable', 'url', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'owner_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $updates = ['label' => trim($validated['label'])];
        if ($user->isSuperAdmin() && array_key_exists('server_url', $validated)) {
            $updates['server_url'] = trim((string) ($validated['server_url'] ?? '')) ?: null;
        }
        if (array_key_exists('is_active', $validated)) {
            $updates['is_active'] = (bool) $validated['is_active'];
        }
        if (($user->isSuperAdmin() || $user->isManager()) && array_key_exists('owner_user_id', $validated) && Schema::hasColumn('broadcast_devices', 'user_id')) {
            if (! empty($validated['owner_user_id'])) {
                $owner = User::find((int) $validated['owner_user_id']);
                $updates['user_id'] = $owner?->id;
                $updates['kode_sosmed_norm'] = $owner ? ($owner->normalizedKodeSosmed() ?: null) : null;
            } else {
                $updates['user_id'] = null;
                $updates['kode_sosmed_norm'] = null;
            }
        }

        $device->update($updates);

        return response()->json([
            'success' => true,
            'message' => 'Label perangkat berhasil diperbarui.',
            'device' => $this->formatDeviceJson($device->fresh()),
        ]);
    }

    /**
     * Periksa status koneksi & ambil QR Code real-time untuk perangkat Broadcast tertentu.
     */
    public function checkDevice(Request $request, BroadcastDevice $device, WatzapService $watzap): JsonResponse
    {
        abort_unless(
            $request->user() && ($device->isUsableForBroadcastBy($request->user()) || $request->user()->isManager()),
            403,
            'Akses ditolak.'
        );

        $init = $request->boolean('init', false);
        if ($init) {
            abort_unless($device->isManageableBy($request->user()), 403, 'Hanya pemilik perangkat atau Superadmin yang dapat menginisialisasi QR perangkat ini.');
        }

        $status = $watzap->getBroadcastDeviceStatus($device, forceFresh: true, initSocket: $init);

        return response()->json([
            'success' => $status['online'],
            'device' => $this->formatDeviceJson($device->fresh(), $status),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Minta kode pairing 8 digit untuk perangkat Broadcast tertentu.
     */
    public function pairDevice(Request $request, BroadcastDevice $device, WatzapService $watzap): JsonResponse
    {
        abort_unless($device->isManageableBy($request->user()), 403, 'Akses ditolak: Anda hanya dapat pairing perangkat milik Anda sendiri.');

        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:9', 'max:25'],
        ]);

        $res = $watzap->requestBroadcastDevicePairingCode($device, $validated['phone']);

        return response()->json($res, ! empty($res['success']) ? 200 : 422);
    }

    /**
     * Reset / Putuskan sesi WhatsApp pada perangkat Broadcast tertentu.
     */
    public function resetDevice(Request $request, BroadcastDevice $device, WatzapService $watzap): JsonResponse
    {
        abort_unless($device->isManageableBy($request->user()), 403, 'Akses ditolak: Anda hanya dapat mereset perangkat milik Anda sendiri.');

        $res = $watzap->resetBroadcastDeviceSession($device, destroy: false);

        return response()->json($res, $res['success'] ? 200 : 500);
    }

    /**
     * Hapus perangkat Broadcast beserta sesi SQL/socket-nya.
     */
    public function destroyDevice(Request $request, BroadcastDevice $device, WatzapService $watzap): JsonResponse
    {
        abort_unless($device->isManageableBy($request->user()), 403, 'Akses ditolak: Anda hanya dapat menghapus perangkat milik Anda sendiri.');

        $watzap->resetBroadcastDeviceSession($device, destroy: true);
        $device->delete();

        return response()->json([
            'success' => true,
            'message' => 'Perangkat WhatsApp Broadcast berhasil dihapus.',
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $status
     * @return array<string, mixed>
     */
    private function formatDeviceJson(BroadcastDevice $device, ?array $status = null): array
    {
        $connected = $status !== null ? ! empty($status['online']) : $device->isConnected();

        return [
            'id' => $device->id,
            'label' => $device->label,
            'session_key' => $device->session_key,
            'phone' => $device->phone,
            'wa_name' => $device->wa_name,
            'status' => $connected ? 'connected' : 'disconnected',
            'online' => $connected,
            'state' => $status['status'] ?? ($connected ? 'CONNECTED' : 'DISCONNECTED'),
            'hasQR' => ! empty($status['hasQR']),
            'qr' => $status['qr'] ?? null,
            'connected_at_formatted' => $device->connected_at?->format('d M Y, H:i') ?? '—',
            'server_url' => $device->server_url,
            'is_active' => $device->is_active,
        ];
    }

    /**
     * Tampilan Menu "Log Render Baileys" di Pengaturan.
     */
    public function baileysLogs(Request $request, WatzapService $watzap): View
    {
        abort_unless($request->user()->canAccessFeature('watzap_settings') || $request->user()->isSuperAdmin(), 403, 'Akses terbatas.');

        $logsData = $watzap->getBaileysLogs();
        $isSuperAdmin = $request->user()->isSuperAdmin();

        return view('settings.baileys-logs', [
            'logsData' => $logsData,
            'isSuperAdmin' => $isSuperAdmin,
            'baileysBotUrl' => $watzap->getBaileysUrl(),
        ]);
    }

    /**
     * AJAX endpoint untuk fetch live logs data secara realtime.
     */
    public function baileysLogsData(Request $request, WatzapService $watzap): JsonResponse
    {
        abort_unless($request->user()->canAccessFeature('watzap_settings') || $request->user()->isSuperAdmin(), 403, 'Akses terbatas.');

        $logsData = $watzap->getBaileysLogs();

        return response()->json($logsData);
    }

    /**
     * AJAX endpoint pemicu instan (Manual Trigger) Cron Follow-Up H+1.
     */
    public function triggerCron(Request $request, \App\Services\KeepAutoFollowUpService $service): JsonResponse
    {
        abort_unless($request->user()->canAccessFeature('watzap_settings') || $request->user()->isSuperAdmin(), 403, 'Akses terbatas.');

        if ($request->user()->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan memicu cron.'], 403);
        }

        try {
            @set_time_limit(300);
            $results = $service->sendStrict24hAlerts(force: $request->boolean('force', false));

            return response()->json([
                'success' => true,
                'message' => $results['message'] ?? 'Cron berhasil dipicu.',
                'data' => $results,
                'executed_at' => now()->format('d/m/Y H:i:s') . ' WITA',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memicu cron: ' . $e->getMessage(),
            ], 500);
        }
    }
}
