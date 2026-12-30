@php
    $activeBroadcastDevices = collect($broadcastDevices ?? [])
        ->where('is_active', true)
        ->values();
    $connectedDeviceCount = $activeBroadcastDevices->where('status', 'connected')->count();
    $rotationPoolCount = $connectedDeviceCount >= 2 ? $connectedDeviceCount : $activeBroadcastDevices->count();

    $quotaService = app(\App\Services\BroadcastService::class);
    $perDeviceLimit = $quotaService->getPerDeviceDailyLimit();
    $senderKeys = $activeBroadcastDevices->map(fn ($d): string => 'device:'.$d->id)->merge(['broadcast', 'default'])->all();
    $senderStats = $quotaService->getSenderCycleStats($senderKeys);

    $rotationDevices = $connectedDeviceCount >= 2
        ? $activeBroadcastDevices->where('status', 'connected')->values()
        : $activeBroadcastDevices;
    $rotationRemainingSum = $rotationDevices->sum(fn ($d): int => (int) ($senderStats['device:'.$d->id]['remaining_quota'] ?? $perDeviceLimit));
    $rotationTotalCap = $rotationDevices->count() * $perDeviceLimit;

    $isManagerScope = ! auth()->check() || auth()->user()->canViewAllOperationalData();

    if ($rotationPoolCount >= 2) {
        $defaultGwTarget = 'rotate';
    } elseif ($activeBroadcastDevices->isNotEmpty()) {
        $firstConnected = $activeBroadcastDevices->firstWhere('status', 'connected') ?? $activeBroadcastDevices->first();
        $defaultGwTarget = 'device:'.$firstConnected->id;
    } elseif (! $isManagerScope) {
        $defaultGwTarget = '';
    } elseif (! empty($broadcastGateway['enabled'])) {
        $defaultGwTarget = 'broadcast';
    } elseif (! empty($primaryGateway['enabled'])) {
        $defaultGwTarget = 'default';
    } else {
        $defaultGwTarget = 'broadcast';
    }

    $selectedGwTarget = old('gateway_target', $defaultGwTarget);
    $broadcastPhoneLabel = ! empty($broadcastGateway['phone']) ? '+'.$broadcastGateway['phone'] : 'Belum terhubung';
    $primaryPhoneLabel = ! empty($primaryGateway['phone']) ? '+'.$primaryGateway['phone'] : 'Belum terhubung';
    $labelClass = $labelClass ?? 'block text-xs font-bold text-slate-700 mb-1';
    $selectClass = $selectClass ?? 'dcms-input text-xs font-semibold';
    $bcRem = (int) ($senderStats['broadcast']['remaining_quota'] ?? $perDeviceLimit);
    $defRem = (int) ($senderStats['default']['remaining_quota'] ?? $perDeviceLimit);
@endphp
<div>
    <label for="{{ $selectId }}" class="{{ $labelClass }}">Nomor Pengirim Broadcast</label>
    <select id="{{ $selectId }}" name="gateway_target" class="{{ $selectClass }}">
        @if($rotationPoolCount >= 2)
            <option value="rotate" @selected($selectedGwTarget === 'rotate')>
                🔄 Rotasi Otomatis ({{ $connectedDeviceCount >= 2 ? $connectedDeviceCount.' Nomor Terhubung' : $activeBroadcastDevices->count().' Nomor Aktif' }}) • Sisa {{ $rotationRemainingSum }}/{{ $rotationTotalCap }}
            </option>
        @endif

        @foreach($activeBroadcastDevices as $bDevice)
            @php
                $devPhone = $bDevice->phone ? '+'.$bDevice->phone : 'Belum Scan QR';
                $devStatus = $bDevice->isConnected() ? '• Terhubung' : '• Terputus';
                $devRem = (int) ($senderStats['device:'.$bDevice->id]['remaining_quota'] ?? $perDeviceLimit);
            @endphp
            <option value="device:{{ $bDevice->id }}" @selected($selectedGwTarget === 'device:'.$bDevice->id)>
                {{ $bDevice->label }} ({{ $devPhone }}) {{ $devStatus }} • Sisa {{ $devRem }}/{{ $perDeviceLimit }}
            </option>
        @endforeach

        @if($activeBroadcastDevices->isEmpty() && ! $isManagerScope)
            <option value="" selected disabled>⚠️ Belum ada nomor WA Anda — Scan QR di Pengaturan WhatsApp</option>
        @endif

        @if($activeBroadcastDevices->isEmpty() && $isManagerScope)
            <option value="broadcast" @selected($selectedGwTarget === 'broadcast')>
                QR 2 — Broadcast Outbound ({{ $broadcastPhoneLabel }})@if(isset($broadcastGateway['online'])) {{ ! empty($broadcastGateway['online']) ? '• Online' : '• Offline' }}@endif • Sisa {{ $bcRem }}/{{ $perDeviceLimit }}
            </option>
        @endif

        @if($isManagerScope)
            <option value="default" @selected($selectedGwTarget === 'default')>
                QR 1 — Gateway Utama ({{ $primaryPhoneLabel }})@if(isset($primaryGateway['online'])) {{ ! empty($primaryGateway['online']) ? '• Online' : '• Offline' }}@endif • Sisa {{ $defRem }}/{{ $perDeviceLimit }}
            </option>
        @endif
    </select>
    @if($activeBroadcastDevices->isEmpty() && ! $isManagerScope)
        <p class="mt-1 text-[11px] font-medium text-amber-700">
            Hubungkan nomor WhatsApp Anda terlebih dahulu di menu
            <a href="{{ \App\Support\RouteCipher::url('settings.watzap.index') }}" class="underline font-bold hover:text-amber-900">Pengaturan WhatsApp</a>.
        </p>
    @endif
</div>
