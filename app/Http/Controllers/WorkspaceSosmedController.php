<?php

namespace App\Http\Controllers;

use App\Models\ActivityNotification;
use App\Models\BroadcastDevice;
use App\Models\BroadcastMedia;
use App\Models\BroadcastReport;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\SosmedKeep;
use App\Models\WhatsAppChat;
use App\Models\WhatsAppMessage;
use App\Services\KeepAutoFollowUpService;
use App\Services\WatzapService;
use App\Support\RouteCipher;
use App\Support\WorkspaceUrlCipher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceSosmedController extends Controller
{
    private string $storagePath;

    public function __construct()
    {
        $this->storagePath = public_path('workspace-sosmed');
    }

    public function index(Request $request, ?int $tab = null)
    {
        // Enkripsi routing: Jika diakses secara langsung bukan via gateway encrypted route dengan angka raw ?tab=9, otomatis redirect ke URL terenkripsi
        if (! $request->routeIs('encrypted.route')) {
            $rawTab = $request->query('tab');
            if ($rawTab !== null && is_numeric($rawTab) && (int) $rawTab >= 1 && (int) $rawTab <= 13) {
                return redirect()->to(RouteCipher::url('workspace-sosmed.index', [
                    'tab' => (int) $rawTab,
                ]));
            }
        }

        $activeTab = $tab
            ?? ($request->route('tab') ? (int) $request->route('tab') : null)
            ?? ($request->query('tab') && is_numeric($request->query('tab')) ? (int) $request->query('tab') : null)
            ?? RouteCipher::resolveWorkspaceTab($request)
            ?? WorkspaceUrlCipher::resolveTab($request)
            ?? 1;

        $tabFeatureMap = [
            1 => 'workspace_dashboard',
            2 => 'workspace_matrix',
            3 => 'workspace_cek_ar',
            4 => 'workspace_format_keep',
            5 => 'workspace_tracking_ar',
            6 => 'workspace_klaim_ar',
            7 => 'workspace_archives',
            8 => 'workspace_admin_settings',
            9 => 'workspace_inbox_fu',
            10 => 'workspace_ola_cabang',
            11 => 'workspace_customer_segmentation',
            12 => 'workspace_auto_fu_h1',
            13 => 'workspace_marketplace',
            14 => 'workspace_closing_rate_cabang',
        ];

        $user = $request->user();
        $targetFeature = $tabFeatureMap[$activeTab] ?? 'workspace_dashboard';

        if ($user && ! $user->canAccessFeature($targetFeature)) {
            $firstAllowedTab = null;
            foreach ($tabFeatureMap as $tabNum => $featureKey) {
                if ($user->canAccessFeature($featureKey)) {
                    $firstAllowedTab = $tabNum;
                    break;
                }
            }

            if ($firstAllowedTab !== null) {
                $activeTab = $firstAllowedTab;
            } else {
                abort(403, 'Akses terbatas: Fitur Workspace Sosmed tidak diaktifkan untuk akun Anda.');
            }
        }

        $initialWorkspaceSettings = $this->getWorkspaceSettingsData();

        return view('workspace-sosmed.index', [
            'activeTab' => $activeTab,
            'tabTokens' => WorkspaceUrlCipher::allTokens(),
            'encryptedTabUrls' => RouteCipher::allWorkspaceUrls(),
            'initialWorkspaceSettings' => $initialWorkspaceSettings,
        ]);
    }

    /**
     * Get centralized workspace settings (Employees & Matrix KPI Weights).
     */
    private function getWorkspaceSettingsData(): array
    {
        $matrixWeightsSetting = Setting::where('key', 'workspace_matrix_weights')->value('value');
        $matrixWeights = ! empty($matrixWeightsSetting) ? json_decode($matrixWeightsSetting, true) : [
            'omzet' => 35.0,
            'gp' => 35.0,
            'cross_selling' => 30.0,
        ];

        $monthlyTargetsSetting = Setting::where('key', 'workspace_monthly_targets')->value('value');
        $monthlyTargets = ! empty($monthlyTargetsSetting) ? json_decode($monthlyTargetsSetting, true) : [];
        if (! is_array($monthlyTargets)) {
            $monthlyTargets = [];
        }

        $isGuest = auth()->check() && (auth()->user()->role ?? '') === 'guest';
        if ($isGuest) {
            foreach ($monthlyTargets as $mKey => &$mVal) {
                if (is_array($mVal)) {
                    foreach ($mVal as $subKey => &$subVal) {
                        $subVal = 0;
                    }
                } else {
                    $mVal = 0;
                }
            }
            unset($mVal, $subVal);
        }

        $employeeQuery = Employee::query();
        if (Schema::hasColumn('employees', 'level')) {
            $employeeQuery->orderByRaw("CASE WHEN level = 'Internship' THEN 2 ELSE 1 END");
        }

        $employees = $employeeQuery
            ->orderBy('id')
            ->get()
            ->map(function ($emp) use ($isGuest) {
                return [
                    'id' => $emp->id,
                    'code' => $emp->nik,
                    'nik' => $emp->nik,
                    'name' => strtoupper($emp->name),
                    'target' => $isGuest ? 0 : (float) ($emp->target ?: 867261886.00),
                    'active' => $emp->status === 'active',
                    'status' => $emp->status,
                    'cabang' => $emp->cabang,
                    'role' => $emp->role,
                    'level' => $emp->level ?? 'Karyawan',
                    'phone' => $isGuest ? \App\Support\DataMasker::maskPhone($emp->phone) : $emp->phone,
                    'avatar_color' => $emp->avatar_color,
                ];
            })
            ->values()
            ->all();

        $followUpPics = Cache::remember('workspace_follow_up_pics_directory_v2', 300, function () {
            return SosmedKeep::whereNotNull('nama_tim_follow_up')
                ->where('nama_tim_follow_up', '!=', '')
                ->whereNotNull('nomor_follow_up')
                ->where('nomor_follow_up', '!=', '')
                ->selectRaw('TRIM(nama_tim_follow_up) as picName, TRIM(nomor_follow_up) as wa, TRIM(cabang) as cabang, count(*) as total')
                ->groupBy('picName', 'wa', 'cabang')
                ->orderByDesc('total')
                ->take(300)
                ->get()
                ->map(function ($item) {
                    return [
                        'picName' => $item->picName,
                        'wa' => $item->wa,
                        'cabang' => $item->cabang ?: '-',
                        'total' => (int) $item->total,
                    ];
                })
                ->all();
        });

        return [
            'matrix_weights' => $matrixWeights,
            'monthly_targets' => $monthlyTargets,
            'employees' => $employees,
            'follow_up_pics' => $followUpPics,
        ];
    }

    public function workspaceSettings(): JsonResponse
    {
        return response()->json($this->getWorkspaceSettingsData());
    }

    public function databaseStatus(): JsonResponse
    {
        $check = function (string $filename) {
            $path = $this->storagePath.DIRECTORY_SEPARATOR.$filename;
            if (File::exists($path)) {
                return [
                    'exists' => true,
                    'size' => File::size($path),
                    'mtimeMs' => File::lastModified($path) * 1000,
                    'mtime' => date('c', File::lastModified($path)),
                ];
            }

            return ['exists' => false, 'mtimeMs' => 0];
        };

        $turnoverStatus = $check('turnover.xlsx');
        $dbTurnoverMtime = (int) (Setting::where('key', 'workspace_turnover_mtime')->value('value') ?? 0);
        $dbTurnoverUploader = Setting::where('key', 'workspace_turnover_uploader')->value('value') ?? 'Superadmin';
        $dbTurnoverFilesize = (int) (Setting::where('key', 'workspace_turnover_filesize')->value('value') ?? 0);

        if ($dbTurnoverMtime > 0) {
            $turnoverStatus['exists'] = true;
            $turnoverStatus['mtimeMs'] = $dbTurnoverMtime;
            $turnoverStatus['mtime'] = date('c', (int) ($dbTurnoverMtime / 1000));
            if ($dbTurnoverFilesize > 0) {
                $turnoverStatus['size'] = $dbTurnoverFilesize;
            }
        }
        $turnoverStatus['uploader'] = $dbTurnoverUploader;

        $crossStatus = $check('CROSSELLING-12102026.xlsx');
        $dbCrossMtime = (int) (Setting::where('key', 'workspace_croselling_mtime')->value('value') ?? 0);
        $dbCrossUploader = Setting::where('key', 'workspace_croselling_uploader')->value('value') ?? 'Superadmin';
        $dbCrossFilesize = (int) (Setting::where('key', 'workspace_croselling_filesize')->value('value') ?? 0);

        if ($dbCrossMtime > 0) {
            $crossStatus['exists'] = true;
            $crossStatus['mtimeMs'] = $dbCrossMtime;
            $crossStatus['mtime'] = date('c', (int) ($dbCrossMtime / 1000));
            if ($dbCrossFilesize > 0) {
                $crossStatus['size'] = $dbCrossFilesize;
            }
        }
        $crossStatus['uploader'] = $dbCrossUploader;

        $keepStatus = $check('keep-data.csv');
        $keepLastSync = Setting::where('key', 'workspace_keep_last_sync')->value('value');
        $keepLastCount = Setting::where('key', 'workspace_keep_last_count')->value('value');
        $keepStatus['totalRows'] = (int) ($keepLastCount ?? \App\Models\SosmedKeep::count());
        $keepStatus['lastSync'] = $keepLastSync;
        $keepStatus['lastSyncFormatted'] = $keepLastSync ? \Carbon\Carbon::parse($keepLastSync)->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA' : 'Baru saja';

        return response()->json([
            'turnover' => $turnoverStatus,
            'croselling' => $crossStatus,
            'keep' => $keepStatus,
            'archives' => $check('monthly_archives.json'),
            'targets' => $check('monthly_targets.json'),
            'photos' => $check('sales_photos.json'),
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    public function monthlyTargets(Request $request): JsonResponse
    {
        $file = $this->storagePath.DIRECTORY_SEPARATOR.'monthly_targets.json';

        if ($request->isMethod('get')) {
            $dbVal = Setting::where('key', 'workspace_monthly_targets')->value('value');
            if (! empty($dbVal)) {
                $decoded = json_decode($dbVal, true);
                if (is_array($decoded)) {
                    return response()->json($decoded);
                }
            }
            if (File::exists($file)) {
                $content = File::get($file);
                $decoded = json_decode($content, true) ?? [];
                if (! empty($decoded)) {
                    Setting::updateOrCreate(['key' => 'workspace_monthly_targets'], ['value' => $content]);
                }

                return response()->json($decoded);
            }

            return response()->json([]);
        }

        $payload = $request->all();
        if (! empty($payload)) {
            $existingJson = Setting::where('key', 'workspace_monthly_targets')->value('value');
            $existingData = ! empty($existingJson) ? json_decode($existingJson, true) : [];
            if (! is_array($existingData)) {
                $existingData = [];
            }

            if (isset($payload['month'], $payload['year'])) {
                $key = sprintf('%04d-%02d', (int) $payload['year'], (int) $payload['month']);
                $existingData[$key] = $payload;
                $merged = $existingData;
            } elseif (is_array($payload)) {
                $merged = array_merge($existingData, $payload);
            } else {
                $merged = $payload;
            }

            $json = json_encode($merged, JSON_PRETTY_PRINT);
            @File::put($file, $json);
            Setting::updateOrCreate(['key' => 'workspace_monthly_targets'], ['value' => $json]);

            try {
                $actor = $request->user();
                $actorName = $actor ? $actor->name : 'Superadmin';
                ActivityNotification::log(
                    title: 'Pembaruan Target Bulanan',
                    message: "{$actorName} memperbarui target pencapaian bulanan Sosmed",
                    user: $actor,
                    type: 'info',
                    action: 'update_target',
                    icon: 'edit'
                );
            } catch (\Throwable $e) {}

            return response()->json([
                'success' => true,
                'message' => 'Monthly targets berhasil disimpan!',
                'data' => $merged,
            ]);
        }

        return response()->json(['error' => 'Data targets kosong.'], 400);
    }

    public function salesPhotos(Request $request): JsonResponse
    {
        $file = $this->storagePath.DIRECTORY_SEPARATOR.'sales_photos.json';

        if ($request->isMethod('get')) {
            $dbVal = Setting::where('key', 'workspace_sales_photos')->value('value');
            if (! empty($dbVal)) {
                $decoded = json_decode($dbVal, true);
                if (is_array($decoded)) {
                    return response()->json($decoded);
                }
            }
            if (File::exists($file)) {
                $content = File::get($file);
                $decoded = json_decode($content, true) ?? [];
                if (! empty($decoded)) {
                    Setting::updateOrCreate(['key' => 'workspace_sales_photos'], ['value' => $content]);
                }

                return response()->json($decoded);
            }

            return response()->json([]);
        }

        $payload = $request->all();
        if (is_array($payload)) {
            $json = json_encode($payload, JSON_PRETTY_PRINT);
            @File::put($file, $json);
            Setting::updateOrCreate(['key' => 'workspace_sales_photos'], ['value' => $json]);

            return response()->json(['success' => true, 'message' => 'Foto sales berhasil disimpan!']);
        }

        return response()->json(['error' => 'Data kosong.'], 400);
    }

    public function monthlyArchives(Request $request): JsonResponse
    {
        $file = $this->storagePath.DIRECTORY_SEPARATOR.'monthly_archives.json';

        if ($request->isMethod('get')) {
            $dbVal = Setting::where('key', 'workspace_monthly_archives')->value('value');
            if (! empty($dbVal)) {
                $decoded = json_decode($dbVal, true);
                if (is_array($decoded)) {
                    return response()->json($decoded);
                }
            }
            if (File::exists($file)) {
                $content = File::get($file);
                $decoded = json_decode($content, true) ?? [];
                if (! empty($decoded)) {
                    Setting::updateOrCreate(['key' => 'workspace_monthly_archives'], ['value' => $content]);
                }

                return response()->json($decoded);
            }

            return response()->json([]);
        }

        $payload = $request->all();
        if (is_array($payload)) {
            $json = json_encode($payload, JSON_PRETTY_PRINT);
            @File::put($file, $json);
            Setting::updateOrCreate(['key' => 'workspace_monthly_archives'], ['value' => $json]);

            return response()->json(['success' => true, 'message' => 'Arsip bulanan berhasil disimpan!']);
        }

        return response()->json(['error' => 'Data kosong.'], 400);
    }

    public function syncKeep(Request $request): JsonResponse
    {
        $rowCount = 0;
        $imported = false;

        if (\Illuminate\Support\Facades\Schema::hasTable('sosmed_keeps')) {
            $rowCount = \App\Models\SosmedKeep::count();
            if ($rowCount === 0) {
                $csvPath = public_path('workspace-sosmed' . DIRECTORY_SEPARATOR . 'keep-data.csv');
                if (file_exists($csvPath)) {
                    try {
                        @set_time_limit(180);
                        \Illuminate\Support\Facades\Artisan::call('keep:import-csv');
                        $rowCount = \App\Models\SosmedKeep::count();
                        $imported = $rowCount > 0;
                    } catch (\Throwable $impErr) {
                        \Illuminate\Support\Facades\Log::warning('Auto import CSV in syncKeep error: ' . $impErr->getMessage());
                    }
                }
            }
        }

        $syncedAt = now();
        $formattedTime = $syncedAt->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA';

        Setting::updateOrCreate(['key' => 'workspace_keep_last_sync'], ['value' => $syncedAt->toIso8601String()]);
        Setting::updateOrCreate(['key' => 'workspace_keep_last_count'], ['value' => (string) $rowCount]);

        return response()->json([
            'success' => true,
            'has_changed' => false,
            'imported' => $imported,
            'total_rows' => $rowCount,
            'total_rows_formatted' => number_format($rowCount, 0, ',', '.'),
            'synced_at' => $syncedAt->toIso8601String(),
            'synced_at_formatted' => $formattedTime,
            'message' => "Data transaksi aktif dari database DCMS MySQL ({$rowCount} data realtime).",
        ]);
    }

    public function updateKeepStatus(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa', '');
        $status = $request->input('status', '');
        $feedback = $request->input('feedback') ?? $request->input('feedbackTimFU');

        if (! $id && ! $nomorWA) {
            return response()->json(['error' => 'ID transaksi atau Nomor WA wajib diisi.'], 400);
        }

        // 1. Update ke MySQL SosmedKeep secara realtime (prioritaskan pencarian by ID)
        $cleanPhone = preg_replace('/\D/', '', (string) $nomorWA);
        $last9 = $cleanPhone !== '' ? substr($cleanPhone, -9) : '';

        $keep = null;
        if ($id) {
            $keep = \App\Models\SosmedKeep::find($id);
        } elseif ($cleanPhone !== '') {
            $keep = \App\Models\SosmedKeep::where(function ($q) use ($cleanPhone, $last9) {
                $q->where('nomor_wa', $cleanPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            })->latest('id')->first();
        }

        if ($id && ! $keep) {
            return response()->json([
                'success' => false,
                'error' => 'Data Format Keep dengan ID tersebut tidak ditemukan.',
            ], 404);
        }

        if ($keep) {
            if (($actor = $request->user()) && ! $keep->isAccessibleBy($actor)) {
                return response()->json(['error' => 'Akses ditolak: Anda hanya dapat mengelola Format Keep milik kode admin sosmed Anda.'], 403);
            }
            if ($status !== null && $status !== '') {
                $keep->status = trim((string) $status);
            }
            if ($feedback !== null) {
                $keep->feedback_tim_fu = trim((string) $feedback);
            }
            $keep->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Status keep berhasil diperbarui di database SQL!',
            'id' => $keep ? $keep->id : $id,
            'nomorWA' => $keep ? $keep->nomor_wa : $nomorWA,
            'status' => $keep ? $keep->status : $status,
            'mysql_updated' => (bool) $keep,
        ]);
    }

    public function updateReportAr(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa', '');
        $arDoc = $request->input('arDoc') ?? $request->input('reportAR') ?? $request->input('report_ar', '');

        if (! $id && ! $nomorWA) {
            return response()->json(['error' => 'ID transaksi atau Nomor WA wajib diisi.'], 400);
        }

        // 1. Update ke MySQL SosmedKeep secara realtime (prioritaskan pencarian by ID)
        $cleanPhone = preg_replace('/\D/', '', (string) $nomorWA);
        $last9 = $cleanPhone !== '' ? substr($cleanPhone, -9) : '';
        $cleanARDoc = trim((string) $arDoc);

        $keep = null;
        if ($id) {
            $keep = \App\Models\SosmedKeep::find($id);
        } elseif ($cleanPhone !== '') {
            $keep = \App\Models\SosmedKeep::where(function ($q) use ($cleanPhone, $last9) {
                $q->where('nomor_wa', $cleanPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            })->latest('id')->first();
        }

        if ($id && ! $keep) {
            return response()->json([
                'success' => false,
                'error' => 'Data Format Keep dengan ID tersebut tidak ditemukan.',
            ], 404);
        }

        if ($keep) {
            if (($actor = $request->user()) && ! $keep->isAccessibleBy($actor)) {
                return response()->json(['error' => 'Akses ditolak: Anda hanya dapat menginput AR Format Keep milik kode admin sosmed Anda.'], 403);
            }
            $keep->report_ar = $cleanARDoc;
            $keep->tanggal_input_ar = $cleanARDoc !== '' ? now() : null;
            if (\App\Models\SosmedKeep::hasValidReportAr($cleanARDoc)) {
                $keep->status = \App\Models\SosmedKeep::resolveAutoStatusFromReportAr($keep->status, $cleanARDoc, true);
            }
            $keep->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Dokumen AR berhasil diperbarui di database SQL!',
            'id' => $keep ? $keep->id : $id,
            'nomorWA' => $keep ? $keep->nomor_wa : $nomorWA,
            'arDoc' => $arDoc,
            'status' => $keep ? $keep->status : null,
            'mysql_updated' => (bool) $keep,
        ]);
    }

    /**
     * Memperbarui nomor HP / WhatsApp konsumen pada data Format Keep tertentu.
     */
    public function updateKeepPhone(Request $request, WatzapService $watzapService): JsonResponse
    {
        $actor = $request->user();
        if (! $actor || $actor->isGuest()) {
            return response()->json([
                'success' => false,
                'error' => 'Akses ditolak: Akun Guest tidak dapat mengubah nomor HP konsumen.',
            ], 403);
        }

        $id = $request->input('id');
        $rawPhone = trim((string) ($request->input('nomor_wa') ?? $request->input('nomorWA') ?? $request->input('phone', '')));

        if (! $id) {
            return response()->json([
                'success' => false,
                'error' => 'ID transaksi Format Keep wajib disertakan.',
            ], 422);
        }

        $cleanDigits = preg_replace('/\D/', '', $rawPhone) ?? '';
        $normalizedPhone = $watzapService->normalizePhone($cleanDigits) ?? '';
        if ($normalizedPhone === '') {
            $normalizedPhone = $cleanDigits;
        }

        if ($normalizedPhone === '' || strlen($normalizedPhone) < 8 || strlen($normalizedPhone) > 16) {
            return response()->json([
                'success' => false,
                'error' => 'Format nomor HP tidak valid (minimal 8 digit, contoh: 081234567890 atau 6281234567890).',
            ], 422);
        }

        $keep = \App\Models\SosmedKeep::find($id);
        if (! $keep) {
            return response()->json([
                'success' => false,
                'error' => 'Data Format Keep tidak ditemukan.',
            ], 404);
        }

        if (! $keep->isAccessibleBy($actor)) {
            return response()->json([
                'success' => false,
                'error' => 'Akses ditolak: Anda hanya dapat mengubah nomor HP Format Keep milik kode admin sosmed Anda.',
            ], 403);
        }

        $keep->nomor_wa = $normalizedPhone;
        $keep->save();

        return response()->json([
            'success' => true,
            'message' => 'Nomor HP konsumen berhasil diperbarui!',
            'id' => $keep->id,
            'nomor_wa' => $keep->nomor_wa,
            'nomorWA' => $keep->nomor_wa,
        ]);
    }

    public function assignKeepFU(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa', '');
        $namaFU = trim((string) ($request->input('nama_fu') ?? $request->input('nama_tim_follow_up') ?? ''));
        $nomorFU = trim((string) ($request->input('nomor_fu') ?? $request->input('nomor_follow_up') ?? ''));

        if (! $id && ! $nomorWA) {
            return response()->json(['error' => 'ID transaksi atau Nomor WA customer wajib diisi.'], 400);
        }

        if (empty($namaFU) && empty($nomorFU)) {
            return response()->json(['error' => 'Nama tim follow up atau nomor HP wajib diisi.'], 400);
        }

        $cleanNomorFU = preg_replace('/\D/', '', $nomorFU);
        if ($cleanNomorFU !== '') {
            if (str_starts_with($cleanNomorFU, '08')) {
                $cleanNomorFU = '628'.substr($cleanNomorFU, 2);
            } elseif (str_starts_with($cleanNomorFU, '8')) {
                $cleanNomorFU = '62'.$cleanNomorFU;
            }
        }

        $cleanCustPhone = preg_replace('/\D/', '', (string) $nomorWA);
        $last9 = $cleanCustPhone !== '' ? substr($cleanCustPhone, -9) : '';

        $keep = null;
        if ($id) {
            $keep = \App\Models\SosmedKeep::find($id);
        } elseif ($cleanCustPhone !== '') {
            $keep = \App\Models\SosmedKeep::where(function ($q) use ($cleanCustPhone, $last9) {
                $q->where('nomor_wa', $cleanCustPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            })->latest('id')->first();
        }

        if ($id && ! $keep) {
            return response()->json([
                'success' => false,
                'error' => 'Data Format Keep dengan ID tersebut tidak ditemukan.',
            ], 404);
        }

        if ($keep) {
            if (($actor = $request->user()) && ! $keep->isAccessibleBy($actor)) {
                return response()->json(['error' => 'Akses ditolak: Anda hanya dapat assign PIC untuk Format Keep milik kode admin sosmed Anda.'], 403);
            }
            $keep->nama_tim_follow_up = $namaFU ?: $keep->nama_tim_follow_up;
            $keep->nomor_fu = $cleanNomorFU ?: $keep->nomor_fu;
            $keep->nomor_follow_up = $cleanNomorFU ?: $keep->nomor_follow_up;

            $currStatus = strtoupper(trim((string) $keep->status));
            if (empty($currStatus) || in_array($currStatus, ['PENDING', 'BELUM DIINPUT', 'NEW'], true)) {
                $keep->status = 'ON PROGRESS';
            }
            $keep->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Tim Follow Up berhasil di-assign secara manual!',
            'id' => $keep ? $keep->id : $id,
            'customer' => $keep ? $keep->nomor_wa : $nomorWA,
            'pic_name' => $keep ? $keep->nama_tim_follow_up : $namaFU,
            'pic_phone' => $keep ? $keep->nomor_fu : $cleanNomorFU,
            'timestamp_fu' => $keep && $keep->timestamp_fu ? $keep->timestamp_fu->timezone('Asia/Makassar')->format('Y-m-d H:i:s') : null,
            'status' => $keep ? $keep->status : 'ON PROGRESS',
            'mysql_updated' => (bool) $keep,
        ]);
    }

    public function deleteKeep(Request $request): JsonResponse
    {
        if (! auth()->check() || ! auth()->user()->canAccessFeature('workspace_format_keep_delete')) {
            return response()->json(['error' => 'Akses ditolak: Anda tidak memiliki hak akses untuk menghapus data format keep.'], 403);
        }

        $id = $request->input('id');
        $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa');

        if (! $id && ! $nomorWA) {
            return response()->json(['error' => 'ID transaksi atau Nomor WA wajib diisi.'], 400);
        }

        $keep = null;
        if ($id) {
            $keep = \App\Models\SosmedKeep::find($id);
        }
        if (! $keep && $nomorWA) {
            $cleanPhone = preg_replace('/\D/', '', (string) $nomorWA);
            $last9 = substr($cleanPhone, -9);
            $keep = \App\Models\SosmedKeep::where(function ($q) use ($cleanPhone, $last9) {
                $q->where('nomor_wa', $cleanPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            })->latest('id')->first();
        }

        if (! $keep) {
            return response()->json(['error' => 'Data format keep tidak ditemukan di database.'], 404);
        }

        if (! $keep->isAccessibleBy($request->user())) {
            return response()->json(['error' => 'Akses ditolak: Anda hanya dapat menghapus Format Keep milik kode admin sosmed Anda.'], 403);
        }

        $deletedId = $keep->id;
        $keep->delete();

        return response()->json([
            'success' => true,
            'message' => "Data format keep ID {$deletedId} berhasil dihapus oleh Superadmin.",
            'id' => $deletedId,
        ]);
    }

    public function toggleKeepDeleteFeature(Request $request): JsonResponse
    {
        if (! auth()->check() || ! auth()->user()->isSuperAdmin()) {
            return response()->json(['error' => 'Akses ditolak.'], 403);
        }

        $enabled = filter_var($request->input('enabled', false), FILTER_VALIDATE_BOOLEAN);
        \App\Models\Setting::set('superadmin_keep_delete_enabled', $enabled ? '1' : '0');

        return response()->json([
            'success' => true,
            'enabled' => $enabled,
            'message' => $enabled ? 'Fitur Hapus Format Keep diaktifkan.' : 'Fitur Hapus Format Keep dinonaktifkan.',
        ]);
    }

    /**
     * Ambil status terakhir dan pengaturan sinkronisasi Google Sheet Data Keep.
     */
    public function googleSheetKeepStatus(\App\Services\GoogleSheetKeepSyncService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            ...$service->getStatus(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Jalankan Smart Sync / Import langsung dari Google Spreadsheet (Sheet DATA KEEP).
     */
    public function importKeepGoogleSheet(Request $request, \App\Services\GoogleSheetKeepSyncService $service): JsonResponse
    {
        if (! auth()->check() || auth()->user()->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak untuk akun tamu (Guest).'], 403);
        }

        $validated = $request->validate([
            'url' => ['nullable', 'string', 'max:500'],
            'scope' => ['nullable', 'in:latest,all,periode'],
            'periode' => ['nullable', 'string', 'max:50'],
            'auto_sync' => ['nullable'],
        ]);

        $rawUrl = trim((string) ($validated['url'] ?? ''));
        if ($rawUrl !== '' && ! preg_match('#^https://docs\.google\.com/spreadsheets/d/[a-zA-Z0-9-_]+#', $rawUrl)) {
            return response()->json([
                'success' => false,
                'message' => 'URL harus berupa tautan Google Spreadsheet yang valid (https://docs.google.com/spreadsheets/d/...).',
            ], 422);
        }

        if ($request->has('auto_sync')) {
            $autoSync = filter_var($request->input('auto_sync'), FILTER_VALIDATE_BOOLEAN);
            Setting::set(\App\Services\GoogleSheetKeepSyncService::SETTING_AUTO_SYNC_KEY, $autoSync ? '1' : '0');
        }

        @set_time_limit(180);
        $result = $service->sync([
            'url' => $rawUrl !== '' ? $rawUrl : null,
            'scope' => $validated['scope'] ?? 'latest',
            'periode' => $validated['periode'] ?? '',
            'trigger' => 'ui_manual',
        ]);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function chatAi(Request $request): JsonResponse
    {
        $prompt = $request->input('prompt', '');
        $systemInstruction = $request->input('systemInstruction', '');
        $apiKey = $request->input('apiKey') ?: env('GEMINI_API_KEY', '');
        $requestedModel = $request->input('model', 'gemini-2.5-flash');

        if (! $prompt) {
            return response()->json(['success' => false, 'error' => 'Prompt is required'], 400);
        }

        $models = array_unique(array_filter([
            $requestedModel,
            'gemini-2.5-flash',
            'gemini-1.5-flash',
            'gemini-2.0-flash',
        ]));

        $fullPrompt = $systemInstruction ? "{$systemInstruction}\n\nPertanyaan User: \"{$prompt}\"" : $prompt;

        foreach ($models as $m) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$m}:generateContent?key={$apiKey}";
                $res = Http::timeout(15)->post($url, [
                    'contents' => [
                        ['parts' => [['text' => $fullPrompt]]],
                    ],
                ]);

                if ($res->successful()) {
                    $json = $res->json();
                    $parts = $json['candidates'][0]['content']['parts'] ?? [];
                    $text = collect($parts)->pluck('text')->implode('');

                    return response()->json([
                        'success' => true,
                        'modelUsed' => $m,
                        'text' => $text,
                    ]);
                }
            } catch (\Throwable $e) {
                // Try next model
            }
        }

        return response()->json(['success' => false, 'error' => 'Gagal memproses dengan Gemini AI model.'], 500);
    }

    public function watzapSend(Request $request, WatzapService $watzapService): JsonResponse
    {
        if ($denied = $this->denyIfGuest($request)) {
            return $denied;
        }

        $rawPhone = $request->input('phone') ?: $request->input('phone_no');
        $message = trim((string) $request->input('message', ''));

        $uploadedFile = $request->file('file') ?: $request->file('media');
        $mediaUrl = $request->input('media_url') ?: $request->input('file_url');
        $mediaType = $request->input('media_type');
        $originalName = null;
        $fileSize = null;

        $replyTo = $request->input('reply_to') ?: $request->input('replyTo');
        if (is_string($replyTo)) {
            $replyTo = json_decode($replyTo, true);
        }

        if (! $rawPhone) {
            return response()->json(['success' => false, 'message' => 'Nomor telepon tujuan wajib diisi!'], 400);
        }

        if (! $message && ! $uploadedFile && ! $mediaUrl) {
            return response()->json(['success' => false, 'message' => 'Pesan atau file lampiran wajib diisi!'], 400);
        }

        $fileData = null;
        if ($uploadedFile) {
            $originalName = $uploadedFile->getClientOriginalName() ?: ('file_'.time());
            $mimeType = $uploadedFile->getMimeType() ?: 'application/octet-stream';
            $fileSize = $uploadedFile->getSize();
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

            $isImage = str_starts_with($mimeType, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
            $mediaType = $isImage ? 'image' : 'document';
            $rawBase64 = base64_encode($uploadedFile->getContent());

            $media = BroadcastMedia::create([
                'user_id' => $request->user()?->id,
                'filename' => $originalName,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'data' => $rawBase64,
            ]);

            $mediaUrl = route('broadcasts.media.show', [
                'media' => $media->id,
                'filename' => $originalName,
            ], true);

            $fileData = [
                'base64' => $rawBase64,
                'mimetype' => $mimeType,
                'filename' => $originalName,
            ];
        }

        if (! $mediaType && $mediaUrl) {
            $pathExt = strtolower(pathinfo(parse_url($mediaUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            $mediaType = in_array($pathExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'document';
        }

        // Kirim via Dual-Gateway Omnichannel (Baileys Bot primary + WAHA VPS + WatZap fallback)
        $cleanPhone = $watzapService->resolvePhoneOrLid($rawPhone);
        $targetPhone = $cleanPhone ?: $rawPhone;
        $result = $watzapService->sendOmnichannel($targetPhone, $message, $mediaUrl, $mediaType, is_array($replyTo) ? $replyTo : null, $fileData);

        $clientMsgId = $request->input('messageId') ?: $request->input('id');
        $clientTs = $request->input('timestamp');
        $msgId = $clientMsgId ?: ($result['message_id'] ?? ('out_'.uniqid()));
        $isSuccess = ! empty($result['success']);
        $currentGatewayPhone = cache()->get('baileys_bot_phone', '6285111426699');

        // Catat ke pesan keluar lokal & Database dengan messageId & timestamp persisten dari frontend
        $entry = [
            'messageId' => $msgId,
            'clientMessageId' => $clientMsgId,
            'phone' => $targetPhone,
            'lid' => ($rawPhone !== $targetPhone) ? $rawPhone : null,
            'message' => $message,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
            'filename' => $originalName,
            'file_size' => $fileSize,
            'reply_to' => is_array($replyTo) ? $replyTo : null,
            'timestamp' => $clientTs ? (is_numeric($clientTs) ? (int) $clientTs : (strtotime((string) $clientTs) * 1000)) : (time() * 1000),
            'status' => $isSuccess ? 'sent' : 'failed',
            'direction' => 'outbound',
            'sender' => 'ADMIN',
            'gateway' => $result['source'] ?? 'WATZAP',
            'gateway_phone' => $currentGatewayPhone,
        ];

        try {
            if ($cleanPhone) {
                $chat = WhatsAppChat::firstOrCreate(
                    ['phone_number' => $cleanPhone],
                    [
                        'customer_name' => 'PIC '.$cleanPhone,
                        'folder' => 'all',
                        'unread_count' => 0,
                    ]
                );
                $chat->update([
                    'last_message' => $message ?: ($mediaType ? "[$mediaType]" : 'Pesan keluar'),
                    'last_message_at' => now(),
                ]);
                WhatsAppMessage::create([
                    'whatsapp_chat_id' => $chat->id,
                    'message_id' => $msgId,
                    'sender_type' => 'admin',
                    'user_id' => $request->user()?->id,
                    'agent_name' => $request->user()?->name ?: 'Admin',
                    'message' => $message ?: ($mediaType ? "[$mediaType]" : ''),
                    'media_url' => $mediaUrl,
                    'media_type' => $mediaType,
                    'reply_to' => is_array($replyTo) ? $replyTo : null,
                    'status' => $isSuccess ? 'sent' : 'failed',
                ]);
            }
        } catch (\Throwable) {
        }

        try {
            $msgFile = $this->storagePath.DIRECTORY_SEPARATOR.'watzap_messages.json';
            $messages = File::exists($msgFile) ? json_decode(File::get($msgFile), true) ?? [] : [];
            $messages[] = $entry;
            $trimmed = array_slice($messages, -1000);
            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
        } catch (\Throwable) {
        }

        return response()->json([
            'success' => $isSuccess,
            'status' => $result['status'] ?? ($isSuccess ? '200' : '500'),
            'message' => $result['message'] ?? ($isSuccess ? 'Pesan terkirim' : 'Proses kirim selesai'),
            'entry' => $entry,
            'source' => $result['source'] ?? 'WATZAP',
            'raw' => $result['raw'] ?? [],
        ]);
    }

    /**
     * Berlangganan Presence Update (Status Sedang Mengetik) dari kontak WhatsApp.
     */
    public function watzapSubscribe(Request $request, WatzapService $watzapService): JsonResponse
    {
        if ($denied = $this->denyIfGuest($request)) {
            return $denied;
        }

        $phone = $request->input('phone');
        if ($phone && $watzapService->isBaileysEnabled()) {
            try {
                $baileysUrl = $watzapService->getBaileysUrl();
                \Illuminate\Support\Facades\Http::timeout(1)->post("{$baileysUrl}/api/subscribe-presence", [
                    'phone' => $phone,
                ]);
            } catch (\Throwable) {}
        }

        return response()->json(['success' => true]);
    }

    public function watzapStatus(WatzapService $watzapService): JsonResponse
    {
        $status = $watzapService->getDeviceStatus('inbox');
        $status['waha_enabled'] = $watzapService->isWahaEnabled();
        $status['waha_url'] = $watzapService->getWahaUrl();
        $status['baileys_enabled'] = $watzapService->isBaileysEnabled();
        $status['baileys_url'] = $watzapService->getBaileysUrl();

        if ($watzapService->isBaileysEnabled()) {
            $status['baileys_status'] = $watzapService->getBaileysStatus();
        }

        return response()->json($status);
    }

    /**
     * Endpoint API Sinkronisasi Sesi Baileys (Cloud Auto-Save).
     * Memungkinkan bot Baileys di cloud (Render.com) menyimpan dan memulihkan
     * kredensial multi-file auth ke database DCMS secara otomatis tanpa perlu scan QR ulang.
     */
    public function baileysSession(Request $request, WatzapService $watzapService): JsonResponse
    {
        $querySession = $request->query('session');
        $bodySession = $request->input('session');
        $rawScope = is_string($querySession) && trim($querySession) !== ''
            ? $querySession
            : (is_string($bodySession) && trim($bodySession) !== '' ? $bodySession : 'default');
        $rawScope = strtolower(trim($rawScope));
        $sessionScope = preg_replace('/[^a-z0-9_-]/', '', $rawScope) ?: 'default';

        $providedKey = (string) ($request->header('X-Api-Key') ?? $request->header('X-API-KEY') ?? $request->query('key') ?? $request->input('key'));
        $validKeys = array_values(array_unique(array_filter([
            $watzapService->getBaileysApiKey(),
            $watzapService->getBaileysBroadcastApiKey(),
        ])));

        $device = null;
        if (! in_array($sessionScope, ['default', 'broadcast'], true) && Schema::hasTable('broadcast_devices')) {
            $device = BroadcastDevice::where('session_key', $sessionScope)->first();
            if ($device && trim((string) $device->api_key) !== '') {
                $validKeys[] = trim((string) $device->api_key);
            }
        }

        $authorized = false;
        if (! empty($providedKey)) {
            foreach ($validKeys as $candidateKey) {
                if (hash_equals($candidateKey, $providedKey)) {
                    $authorized = true;
                    break;
                }
            }
        }

        if (! $authorized) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: API Key Baileys tidak valid.',
            ], 401);
        }

        // 0. Mode ?list=1: kembalikan daftar session_key aktif milik host pemanggil agar auto-boot saat restart
        if ($request->boolean('list') && $request->isMethod('get')) {
            $callerHost = strtolower((string) parse_url((string) $request->query('host', ''), PHP_URL_HOST));
            $sessionKeys = [];
            if (Schema::hasTable('broadcast_devices')) {
                $devices = BroadcastDevice::where('is_active', true)->get();
                foreach ($devices as $d) {
                    $deviceHost = strtolower((string) parse_url($d->effectiveUrl($watzapService), PHP_URL_HOST));
                    if ($callerHost === '' || $deviceHost === $callerHost) {
                        $sessionKeys[] = $d->session_key;
                    }
                }
            }

            return response()->json([
                'success' => true,
                'sessions' => array_values(array_unique($sessionKeys)),
            ]);
        }

        // 0b. Mode ?action=sync-tunnel-url (POST): sinkronisasi otomatis URL Quick Tunnel saat PC/bot restart
        if ($request->isMethod('post') && $request->query('action', $request->input('action')) === 'sync-tunnel-url') {
            $rawUrl = rtrim(trim((string) $request->input('url', '')), '/');
            if (
                $rawUrl === ''
                || strlen($rawUrl) > 255
                || ! filter_var($rawUrl, FILTER_VALIDATE_URL)
                || ! str_starts_with(strtolower($rawUrl), 'https://')
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'URL tunnel tidak valid (wajib HTTPS).',
                ], 422);
            }

            Setting::set('baileys_bot_url', $rawUrl);
            $syncBroadcast = $request->boolean('sync_broadcast', true);
            if ($syncBroadcast) {
                Setting::set('baileys_broadcast_url', $rawUrl);
            }

            cache()->forget('baileys_status_cache_v2');
            cache()->forget('baileys_broadcast_status_cache_v2');

            return response()->json([
                'success' => true,
                'baileys_bot_url' => $rawUrl,
                'baileys_broadcast_url' => $syncBroadcast ? $rawUrl : null,
                'synced_at' => now()->toIso8601String(),
            ]);
        }

        [$sessionSettingKey, $savedAtSettingKey] = match ($sessionScope) {
            'default' => ['baileys_auth_session', 'baileys_auth_saved_at'],
            'broadcast' => ['baileys_broadcast_auth_session', 'baileys_broadcast_auth_saved_at'],
            default => ["baileys_session_{$sessionScope}_auth", "baileys_session_{$sessionScope}_saved_at"],
        };

        // 1. GET: Ambil snapshot sesi auth yang tersimpan di database DCMS
        if ($request->isMethod('get')) {
            $rawSession = (string) Setting::get($sessionSettingKey, '');
            $session = ! empty($rawSession) ? json_decode($rawSession, true) : null;

            if (empty($session) || ! is_array($session) || empty($session['creds.json'])) {
                return response()->json([
                    'success' => true,
                    'exists' => false,
                    'session' => null,
                    'message' => 'Belum ada sesi auth Baileys tersimpan di database.',
                ]);
            }

            return response()->json([
                'success' => true,
                'exists' => true,
                'count' => count($session),
                'saved_at' => Setting::get($savedAtSettingKey),
                'session' => $session,
                'message' => 'Sesi auth Baileys berhasil dimuat dari database.',
            ]);
        }

        // 2. POST: Simpan atau perbarui snapshot sesi auth ke database DCMS (mendukung mode full & incremental diff)
        if ($request->isMethod('post')) {
            $session = $request->input('session');
            $isIncremental = $request->boolean('incremental', false);
            $deletedFiles = (array) $request->input('deleted', []);

            if (! is_array($session)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payload sesi tidak valid.',
                ], 422);
            }

            // Sanitasi nama file untuk keamanan (mencegah directory traversal)
            $cleanUpdates = [];
            foreach ($session as $fileName => $fileContent) {
                $baseName = basename((string) $fileName);
                if (preg_match('/^[a-zA-Z0-9_\-\.]+$/', $baseName) && is_string($fileContent)) {
                    $cleanUpdates[$baseName] = $fileContent;
                }
            }

            $cleanSession = $cleanUpdates;
            if ($isIncremental) {
                $existingRaw = (string) Setting::get($sessionSettingKey, '');
                $existingSession = $existingRaw !== '' ? json_decode($existingRaw, true) : null;
                if (! is_array($existingSession) || empty($existingSession['creds.json'])) {
                    if (empty($cleanUpdates['creds.json'])) {
                        return response()->json([
                            'success' => false,
                            'full_sync_required' => true,
                            'message' => 'Snapshot penuh belum tersedia, diperlukan sinkronisasi awal.',
                        ], 422);
                    }
                    $cleanSession = $cleanUpdates;
                } else {
                    $cleanSession = array_merge($existingSession, $cleanUpdates);
                    foreach ($deletedFiles as $delName) {
                        $delBase = basename((string) $delName);
                        if ($delBase !== '' && $delBase !== 'creds.json') {
                            unset($cleanSession[$delBase]);
                        }
                    }
                }
            }

            if (empty($cleanSession['creds.json'])) {
                return response()->json([
                    'success' => false,
                    'full_sync_required' => true,
                    'message' => 'Payload sesi tidak valid. File creds.json wajib disertakan.',
                ], 422);
            }

            Setting::set($sessionSettingKey, json_encode($cleanSession));
            Setting::set($savedAtSettingKey, now()->toIso8601String());

            return response()->json([
                'success' => true,
                'incremental' => $isIncremental,
                'updated_count' => count($cleanUpdates),
                'count' => count($cleanSession),
                'saved_at' => now()->toIso8601String(),
                'message' => 'Sesi auth Baileys berhasil disimpan ke database DCMS.',
            ]);
        }

        // 3. DELETE: Hapus sesi auth tersimpan (misal saat logout dari WhatsApp)
        if ($request->isMethod('delete')) {
            Setting::forget($sessionSettingKey);
            Setting::forget($savedAtSettingKey);

            return response()->json([
                'success' => true,
                'message' => 'Sesi auth Baileys berhasil dihapus dari database DCMS.',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Metode HTTP tidak didukung.',
        ], 405);
    }

    public function watzapWebhook(Request $request, WatzapService $watzapService): JsonResponse
    {
        $msgFile = $this->storagePath.DIRECTORY_SEPARATOR.'watzap_messages.json';
        $messages = File::exists($msgFile) ? json_decode(File::get($msgFile), true) ?? [] : [];

        // Mode GET: Polling dari frontend untuk mengambil chat masuk & riwayat pesan
        if ($request->isMethod('get')) {
            $since = $request->query('since');
            $phone = $request->query('phone');
            $inboundOnly = $request->boolean('inbound_only', false);
            $forceSync = $request->boolean('sync', false);

            // Sinkronisasi otomatis dari WAHA VPS hanya jika forceSync atau Baileys tidak aktif
            if ($watzapService->isWahaEnabled() && (! $watzapService->isBaileysEnabled() || $forceSync)) {
                // Throttle sinkronisasi ke WAHA VPS minimal 30 detik antar pemanggilan agar responsif & tidak flooding
                $lastWahaSync = (int) cache()->get('waha_last_sync_timestamp', 0);
                $shouldSync = $forceSync || (time() - $lastWahaSync) >= 30;
                if ($shouldSync) {
                    cache()->put('waha_last_sync_timestamp', time(), 120);
                    try {
                        $synced = $watzapService->syncWahaMessages(30, 20);
                        if (! empty($synced)) {
                            $existingIds = array_column($messages, 'messageId');
                            $existingIdMap = array_flip(array_filter($existingIds));
                            foreach ($synced as $sItem) {
                                if (! empty($sItem['messageId']) && isset($existingIdMap[$sItem['messageId']])) {
                                    continue;
                                }
                                $messages[] = $sItem;
                                if (! empty($sItem['messageId'])) {
                                    $existingIdMap[$sItem['messageId']] = true;
                                }
                            }
                            usort($messages, function ($a, $b) {
                                $tA = is_numeric($a['timestamp'] ?? 0) ? (int) $a['timestamp'] : strtotime((string) ($a['timestamp'] ?? ''));
                                $tB = is_numeric($b['timestamp'] ?? 0) ? (int) $b['timestamp'] : strtotime((string) ($b['timestamp'] ?? ''));

                                return $tA <=> $tB;
                            });
                            $trimmed = array_slice($messages, -1000);
                            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
                            $messages = $trimmed;
                        }
                    } catch (\Throwable) {
                    }
                }
            }

            // Sinkronkan riwayat Broadcast yang terkirim ke daftar chat Inbox & Live Widget jika belum tercatat
            try {
                $lastBroadcastSync = (int) cache()->get('broadcast_inbox_sync_ts', 0);
                if ((time() - $lastBroadcastSync) >= 10 || $forceSync) {
                    cache()->put('broadcast_inbox_sync_ts', time(), 60);
                    $broadcastQuery = BroadcastReport::where('status', 'sent')
                        ->where('created_at', '>=', now()->subDays(3))
                        ->with(['prediction', 'batch'])
                        ->latest('id')
                        ->take(50);

                    if (($actor = $request->user()) && ! $actor->canViewAllOperationalData()) {
                        $actorNorm = $actor->normalizedKodeSosmed();
                        $broadcastQuery->where(function ($q) use ($actor, $actorNorm): void {
                            $q->where('user_id', $actor->id);
                            if ($actorNorm !== '') {
                                $q->orWhereHas('prediction', fn ($pq) => $pq->where('kode_sosmed_norm', $actorNorm));
                            }
                        });
                    }

                    $recentBroadcasts = $broadcastQuery->get();
                    $deletedPhoneMap = $this->getOmniDeletedPhoneMap();

                    if ($recentBroadcasts->isNotEmpty()) {
                        $existingIds = array_column($messages, 'messageId');
                        $existingIdMap = array_flip(array_filter($existingIds));
                        $hasNewBroadcast = false;

                        foreach ($recentBroadcasts as $br) {
                            $cleanP = preg_replace('/\D/', '', (string) $br->phone_number);
                            if (str_starts_with($cleanP, '0')) {
                                $cleanP = '62'.substr($cleanP, 1);
                            }
                            if (! $cleanP || strlen($cleanP) < 9) {
                                continue;
                            }

                            $bMsgId = 'bc_'.$br->id;
                            if (isset($existingIdMap[$bMsgId])) {
                                continue;
                            }

                            $bTimestamp = $br->sent_at ? ($br->sent_at->timestamp * 1000) : ($br->created_at ? ($br->created_at->timestamp * 1000) : (time() * 1000));
                            $last9Key = substr($cleanP, -9);
                            $deletedAtMs = max((int) ($deletedPhoneMap[$cleanP] ?? 0), (int) ($deletedPhoneMap[$last9Key] ?? 0));
                            if ($deletedAtMs > 0 && $bTimestamp <= $deletedAtMs) {
                                continue;
                            }

                            $custName = $br->prediction?->customer_vendor_name;
                            if (preg_match('/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i', (string) $br->message, $nm)) {
                                $custName = trim($nm[1]);
                            } elseif (empty($custName) || strcasecmp($custName, 'No Name') === 0) {
                                $custName = 'Customer '.$cleanP;
                            }

                            $batchTitle = $br->batch?->title ?: 'Test Baileys Broadcast';
                            $custCode = $br->customer_vendor_code ?: ($br->prediction?->customer_vendor_code ?? '-');
                            $custCabang = $br->prediction?->cabang ?? '-';

                            $messages[] = [
                                'messageId' => $bMsgId,
                                'phone' => $cleanP,
                                'message' => (string) $br->message,
                                'media_url' => $br->image_url,
                                'media_type' => $br->image_url ? 'image' : null,
                                'timestamp' => $bTimestamp,
                                'status' => 'sent',
                                'direction' => 'outbound',
                                'sender' => 'ADMIN',
                                'senderName' => $custName,
                                'gateway' => 'BAILEYS_GATEWAY',
                                'is_broadcast' => true,
                                'is_outbound' => true,
                                'customer_name' => $custName,
                                'customer_code' => $custCode,
                                'customer_cabang' => $custCabang,
                                'batch_title' => $batchTitle,
                                'template_name' => $batchTitle,
                                'sent_at' => $br->sent_at ? $br->sent_at->toDateTimeString() : null,
                            ];

                            $existingIdMap[$bMsgId] = true;
                            $hasNewBroadcast = true;

                            // Pastikan juga kontak terdaftar di tabel whatsapp_chats
                            try {
                                $chat = WhatsAppChat::firstOrCreate(
                                    ['phone_number' => $cleanP],
                                    [
                                        'customer_name' => $custName,
                                        'folder' => 'all',
                                        'unread_count' => 0,
                                    ]
                                );
                                $chat->update([
                                    'customer_name' => $custName,
                                    'last_message' => (string) $br->message ?: ($br->image_url ? '[Gambar]' : 'Pesan broadcast'),
                                    'last_message_at' => $br->sent_at ?: now(),
                                ]);
                            } catch (\Throwable) {
                            }
                        }

                        // Bersihkan juga entri lama yang terlanjur tercatat sebagai 'Broadcast DCMS' atau outbound
                        foreach ($messages as &$exM) {
                            $isBc = !empty($exM['is_broadcast']) || str_starts_with((string)($exM['messageId'] ?? ''), 'bc_') || ($exM['gateway'] ?? '') === 'BAILEYS_GATEWAY';
                            if ($isBc || ($exM['senderName'] ?? '') === 'Broadcast DCMS' || str_contains((string)($exM['message'] ?? ''), 'kami dari Gadgetmart')) {
                                $exM['is_broadcast'] = true;
                                $exM['is_outbound'] = true;
                                if (empty($exM['batch_title'])) {
                                    $exM['batch_title'] = 'Test Baileys Broadcast';
                                }
                                if (empty($exM['template_name'])) {
                                    $exM['template_name'] = $exM['batch_title'] ?? 'Template Promo WhatsApp';
                                }
                                if (($exM['senderName'] ?? '') === 'Broadcast DCMS' || empty($exM['senderName']) || str_starts_with((string)$exM['senderName'], 'Customer 62')) {
                                    $pClean = preg_replace('/\D/', '', (string) ($exM['phone'] ?? ''));
                                    if (preg_match('/hallo\s+kaka?\s+([A-Za-z0-9\s\.\-_]+?)\s+kami\s+dari/i', (string) ($exM['message'] ?? ''), $nm)) {
                                        $exM['senderName'] = trim($nm[1]);
                                        $exM['customer_name'] = trim($nm[1]);
                                    } else {
                                        $exM['senderName'] = 'Customer '.$pClean;
                                        $exM['customer_name'] = 'Customer '.$pClean;
                                    }
                                    $hasNewBroadcast = true;
                                }
                            }
                        }
                        unset($exM);

                        if ($hasNewBroadcast) {
                            usort($messages, function ($a, $b) {
                                $tA = is_numeric($a['timestamp'] ?? 0) ? (int) $a['timestamp'] : strtotime((string) ($a['timestamp'] ?? ''));
                                $tB = is_numeric($b['timestamp'] ?? 0) ? (int) $b['timestamp'] : strtotime((string) ($b['timestamp'] ?? ''));

                                return $tA <=> $tB;
                            });
                            $trimmed = array_slice($messages, -1000);
                            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
                            $messages = $trimmed;
                        }
                    }
                }
            } catch (\Throwable) {
            }

            $parseEpochMs = function ($val): int {
                if (empty($val)) return 0;
                if (is_numeric($val)) {
                    $n = (int) $val;
                    return $n < 1e11 ? $n * 1000 : $n;
                }
                $t = strtotime((string) $val);
                return ($t !== false && $t > 0) ? ($t * 1000) : 0;
            };

            $filtered = array_values(array_filter($messages, function ($m) use ($since, $phone, $inboundOnly, $parseEpochMs) {
                if ($inboundOnly && ($m['direction'] ?? '') !== 'inbound') {
                    return false;
                }
                if ($phone && isset($m['phone'])) {
                    $p1 = preg_replace('/\D/', '', (string) $m['phone']);
                    $p2 = preg_replace('/\D/', '', (string) $phone);
                    if ($p1 && $p2 && ! str_contains($p1, $p2) && ! str_contains($p2, $p1)) {
                        return false;
                    }
                }
                if ($since) {
                    $mTime = $parseEpochMs($m['timestamp'] ?? null);
                    $statusTime = (int) ($m['status_updated_at'] ?? 0);
                    $sTime = $parseEpochMs($since);
                    // Loloskan jika timestamp pesan baru ATAU status receipt-nya baru diperbarui
                    if ($mTime <= ($sTime - 30000) && $statusTime <= ($sTime - 30000)) {
                        return false;
                    }
                }

                return true;
            }));

            // Pastikan pesan selalu terurut secara kronologis (pesan lama di atas, terbaru di bawah)
            usort($filtered, function ($a, $b) use ($parseEpochMs) {
                return $parseEpochMs($a['timestamp'] ?? 0) <=> $parseEpochMs($b['timestamp'] ?? 0);
            });

            // Ambil nomor gateway dari cache untuk respon instan tanpa blocking HTTP network call
            $gatewayPhone = cache()->get('baileys_bot_phone');
            if (! $gatewayPhone) {
                try {
                    $bStatus = $watzapService->getBaileysStatus();
                    if (! empty($bStatus['phone'])) {
                        $gatewayPhone = preg_replace('/\D/', '', (string) $bStatus['phone']);
                        if ($gatewayPhone) {
                            cache()->put('baileys_bot_phone', $gatewayPhone, now()->addDays(7));
                        }
                    }
                } catch (\Throwable) {}
            }
            if (! $gatewayPhone) {
                $gatewayPhone = '6285111426699';
            }

            // Filter opsional berdasarkan nomor gateway aktif jika diminta client
            $requestedGateway = $request->query('gateway_phone');
            if ($requestedGateway) {
                $cleanReqGw = preg_replace('/\D/', '', (string) $requestedGateway);
                if ($cleanReqGw) {
                    $filtered = array_values(array_filter($filtered, function ($m) use ($cleanReqGw) {
                        if (empty($m['gateway_phone'])) {
                            return true; // legacy message tetap diizinkan
                        }
                        $mGw = preg_replace('/\D/', '', (string) $m['gateway_phone']);
                        return $mGw === $cleanReqGw;
                    }));
                }
            }

            // Ambil status pengguna yang sedang online & sedang mengetik (realtime presence)
            $now = time();
            $typingUsers = (array) cache()->get('omni_typing_users', []);
            $activeTyping = [];
            foreach ($typingUsers as $k => $v) {
                if (($v['expires_at'] ?? 0) >= $now) {
                    $activeTyping[$k] = $v['type'] ?? 'composing';
                }
            }

            $onlineUsers = (array) cache()->get('omni_online_users', []);
            $activeOnline = [];
            foreach ($onlineUsers as $k => $exp) {
                if ($exp >= $now) {
                    $activeOnline[$k] = true;
                }
            }

            return response()->json([
                'success' => true,
                'gateway_phone' => $gatewayPhone,
                'messages' => $filtered,
                'total' => count($filtered),
                'typing' => $activeTyping,
                'online' => $activeOnline,
                'resolvedChats' => $this->resolveOmniResolvedMap(),
            ]);
        }

        // Mode POST: Webhook masuk (WAHA VPS atau WatZap Cloud API / Baileys Gateway)
        $data = $request->all();

        // 0. Dukungan Event Presence Update (Status Sedang Mengetik & Online/Offline)
        if (isset($data['event']) && $data['event'] === 'presence.update') {
            $p = $data['payload'] ?? [];
            $rawPhone = (string) ($p['phone'] ?? $p['id'] ?? '');
            $cleanPhone = preg_replace('/\D/', '', $rawPhone);
            $presence = (string) ($p['presence'] ?? 'paused');
            if ($cleanPhone) {
                $typingUsers = (array) cache()->get('omni_typing_users', []);
                $onlineUsers = (array) cache()->get('omni_online_users', []);
                $now = time();

                // Typing Status
                if (in_array($presence, ['composing', 'recording'], true)) {
                    $typingUsers[$cleanPhone] = [
                        'type' => $presence,
                        'expires_at' => $now + 7,
                    ];
                    $onlineUsers[$cleanPhone] = $now + 300;
                } else {
                    unset($typingUsers[$cleanPhone]);
                }

                // Online/Offline Status
                if (in_array($presence, ['available', 'composing', 'recording'], true)) {
                    $onlineUsers[$cleanPhone] = $now + 300;
                } elseif ($presence === 'unavailable') {
                    unset($onlineUsers[$cleanPhone]);
                }

                foreach ($typingUsers as $k => $v) {
                    if (($v['expires_at'] ?? 0) < $now) {
                        unset($typingUsers[$k]);
                    }
                }
                foreach ($onlineUsers as $k => $exp) {
                    if ($exp < $now) {
                        unset($onlineUsers[$k]);
                    }
                }

                cache()->put('omni_typing_users', $typingUsers, now()->addMinutes(2));
                cache()->put('omni_online_users', $onlineUsers, now()->addMinutes(10));
            }

            return response()->json(['success' => true, 'presence' => $presence]);
        }

        // 0A. Dukungan Status Pengiriman & Tanda Baca Pesan (Sent Centang 1, Delivered Centang 2 Abu, Read Centang 2 Biru)
        if ((isset($data['event']) && in_array($data['event'], ['message.status_update', 'message.ack', 'message_ack'], true)) ||
            (isset($data['action']) && $data['action'] === 'MESSAGE_STATUS_UPDATE')) {
            $p = $data['payload'] ?? $data;
            $msgId = (string) ($p['id'] ?? $p['messageId'] ?? $p['key']['id'] ?? '');
            $status = (string) ($p['status'] ?? $p['ackName'] ?? '');
            $rawAck = $p['ack'] ?? $p['update']['status'] ?? null;
            if ($rawAck !== null) {
                if ($rawAck == 2 || $rawAck == 1) $status = 'sent';
                elseif ($rawAck == 3) $status = 'delivered';
                elseif ($rawAck >= 4) $status = 'read';
            }
            if ($msgId && $status) {
                $status = strtolower($status);
                $updated = false;
                $nowMs = time() * 1000;
                foreach ($messages as &$m) {
                    if (! empty($m['messageId']) && $m['messageId'] === $msgId) {
                        $m['status'] = $status;
                        $m['status_updated_at'] = $nowMs;
                        $updated = true;
                        break;
                    }
                }
                unset($m);
                if ($updated) {
                    @File::put($msgFile, json_encode(array_values($messages), JSON_PRETTY_PRINT));
                }

                try {
                    WhatsAppMessage::where('message_id', $msgId)->update(['status' => $status]);
                } catch (\Throwable) {}

                if (in_array($status, ['sent', 'delivered', 'read'], true)) {
                    try {
                        $statusPhone = (string) ($p['phone'] ?? $p['remoteJid'] ?? '');
                        app(\App\Services\CrmFollowUpService::class)->recordBroadcastStatusUpdate(
                            $msgId,
                            $status,
                            $statusPhone
                        );
                    } catch (\Throwable) {}
                }
            }

            return response()->json(['success' => true, 'status' => $status, 'messageId' => $msgId]);
        }

        // 1. Dukungan Webhook Resmi WAHA (WhatsApp HTTP API di VPS)
        if (isset($data['event']) && in_array($data['event'], ['message', 'message.any'], true) && isset($data['payload']) && is_array($data['payload'])) {
            $p = $data['payload'];
            $isFromMe = ! empty($p['fromMe']);
            $senderType = $isFromMe ? 'admin' : 'customer';
            $direction = $isFromMe ? 'outbound' : 'inbound';
            $senderRole = $isFromMe ? 'ADMIN' : 'PIC';

            $targetJid = $isFromMe
                ? (string) ($p['to'] ?? $p['_data']['id']['remote'] ?? $p['_data']['to'] ?? '')
                : (string) ($p['from'] ?? $p['_data']['id']['remote'] ?? '');

            // Abaikan grup WA & broadcast
            if (str_contains($targetJid, '@g.us') || str_contains($targetJid, 'broadcast') || str_contains((string) ($p['from'] ?? ''), '@g.us')) {
                return response()->json(['status' => 200, 'message' => 'Group or broadcast ignored']);
            }

            $cleanPhone = $watzapService->resolvePhoneOrLid($targetJid);
            $cleanPhone = preg_replace('/@.*$/', '', (string) $cleanPhone);
            $cleanPhone = preg_replace('/\D/', '', (string) $cleanPhone);
            if (! $cleanPhone || strlen($cleanPhone) < 9) {
                return response()->json(['status' => 200, 'message' => 'Invalid phone ignored']);
            }

            // Hapus status typing karena kontak sudah mengirim pesannya, dan tandai online
            $typingUsers = (array) cache()->get('omni_typing_users', []);
            if (isset($typingUsers[$cleanPhone])) {
                unset($typingUsers[$cleanPhone]);
                cache()->put('omni_typing_users', $typingUsers, now()->addMinutes(2));
            }
            if (! $isFromMe) {
                $onlineUsers = (array) cache()->get('omni_online_users', []);
                $onlineUsers[$cleanPhone] = time() + 300;
                cache()->put('omni_online_users', $onlineUsers, now()->addMinutes(10));
            }

            $messageId = (string) ($p['id'] ?? ('baileys_'.time()));
            $senderName = $isFromMe
                ? 'Admin'
                : (string) ($p['_data']['notifyName'] ?? $p['pushname'] ?? $p['author'] ?? 'PIC');

            $rawText = trim((string) ($p['body'] ?? ''));
            $mediaUrl = null;
            $mediaType = null;
            $mediaFilename = null;
            $mediaFileSize = null;

            $pMedia = $p['media'] ?? null;
            if (! empty($p['hasMedia']) || ! empty($pMedia)) {
                if (is_array($pMedia) && ! empty($pMedia['base64'])) {
                    $rawDecoded = base64_decode((string) $pMedia['base64'], true);
                    if ($rawDecoded !== false && strlen($rawDecoded) > 0 && strlen($rawDecoded) <= 5 * 1024 * 1024) {
                        $mimeType = trim((string) ($pMedia['mimetype'] ?? 'application/octet-stream')) ?: 'application/octet-stream';
                        $mediaFilename = trim((string) ($pMedia['filename'] ?? ($messageId.'.bin')));
                        $mediaFileSize = strlen($rawDecoded);
                        $media = BroadcastMedia::create([
                            'user_id' => null,
                            'filename' => $mediaFilename,
                            'mime_type' => $mimeType,
                            'file_size' => $mediaFileSize,
                            'data' => base64_encode($rawDecoded),
                        ]);
                        $mediaUrl = route('broadcasts.media.show', [
                            'media' => $media->id,
                            'filename' => $mediaFilename,
                        ], false);
                    }
                } elseif (is_array($pMedia) && ! empty($pMedia['url'])) {
                    $mediaUrl = (string) $pMedia['url'];
                    $mediaFilename = ! empty($pMedia['filename']) ? (string) $pMedia['filename'] : null;
                } elseif (is_array($pMedia) && ! empty($pMedia['filename'])) {
                    $mediaFilename = (string) $pMedia['filename'];
                    $mediaUrl = '/api/watzap-media?file=default/'.$mediaFilename;
                } elseif (is_string($pMedia)) {
                    $mediaUrl = $pMedia;
                }

                if ($mediaUrl === null) {
                    $mediaUrl = '/api/watzap-media?file=default/'.$messageId.'.jpeg';
                }

                $mediaType = trim((string) ($p['mediaType'] ?? 'image')) ?: 'image';
                if ($rawText === '') {
                    $rawText = $mediaType === 'document' ? '[Dokumen]' : '[Foto/Gambar]';
                }
            } elseif (! empty($p['mediaType'])) {
                $mediaType = trim((string) $p['mediaType']);
            }

            // Abaikan paket protokol/enkripsi kosong (mis. senderKeyDistributionMessage) agar tidak tercatat sebagai balasan palsu
            if ($rawText === '' && $mediaType === null) {
                return response()->json([
                    'status' => '200',
                    'message' => 'Protocol or empty message ignored',
                ]);
            }

            // Quoted Reply Extraction
            $replyTo = null;
            if (! empty($p['replyTo']) && is_array($p['replyTo'])) {
                $quotedText = trim((string) ($p['replyTo']['body'] ?? $p['replyTo']['text'] ?? ''));
                $quotedId = trim((string) ($p['replyTo']['id'] ?? ''));
                $quotedSender = trim((string) ($p['replyTo']['senderName'] ?? ''));
                if ($quotedText !== '' || $quotedId !== '') {
                    $replyTo = [
                        'senderName' => $quotedSender !== '' ? $quotedSender : ($isFromMe ? 'PIC' : 'Admin'),
                        'text' => $quotedText !== '' ? $quotedText : '[Pesan yang dibalas]',
                        'id' => $quotedId,
                    ];
                }
            }

            if (! $replyTo) {
                $parsedQuote = $this->parseQuotedFromText($rawText);
                $rawText = $parsedQuote['cleanText'];
                $replyTo = $parsedQuote['replyTo'];
            }

            // Deduplikasi Cerdas: Cegah pesan tercatat ganda (misal pesan outbound yang dikirim dari DCMS)
            $isDuplicate = false;
            foreach ($messages as $existing) {
                if (! empty($existing['messageId']) && $existing['messageId'] === $messageId) {
                    $isDuplicate = true;
                    break;
                }
                if ($isFromMe && ($existing['direction'] ?? '') === 'outbound') {
                    $exPhone = preg_replace('/\D/', '', (string) ($existing['phone'] ?? ''));
                    $exText = trim((string) ($existing['message'] ?? $existing['text'] ?? ''));
                    $exTs = is_numeric($existing['timestamp'] ?? 0) ? (int) $existing['timestamp'] : (strtotime((string) ($existing['timestamp'] ?? '')) * 1000);
                    $curTs = time() * 1000;
                    if ($exPhone === $cleanPhone && $exText === $rawText && abs($curTs - $exTs) < 45000) {
                        $isDuplicate = true;
                        break;
                    }
                }
            }

            if ($isDuplicate) {
                return response()->json([
                    'status' => '200',
                    'message' => 'Duplicate message ignored (already recorded)',
                    'messageId' => $messageId,
                ]);
            }

            $sessionKey = strtolower(trim((string) ($p['session'] ?? $data['session'] ?? 'default')));
            $myJid = $isFromMe
                ? (string) ($p['from'] ?? '')
                : (string) ($p['to'] ?? '');

            $detectedGateway = '';
            if ($myJid) {
                $cleanGw = preg_replace('/@.*$/', '', $myJid);
                $cleanGw = preg_replace('/\D/', '', $cleanGw);
                if ($cleanGw && strlen($cleanGw) >= 9 && strlen($cleanGw) <= 15) {
                    $detectedGateway = $cleanGw;
                    if ($sessionKey === '' || $sessionKey === 'default') {
                        cache()->put('baileys_bot_phone', $cleanGw, now()->addDays(7));
                    }
                }
            }
            if (! $detectedGateway) {
                $detectedGateway = cache()->get('baileys_bot_phone', '6285111426699');
            }

            $entry = [
                'messageId' => $messageId,
                'phone' => $cleanPhone,
                'message' => $rawText,
                'media_url' => $mediaUrl,
                'media_type' => $mediaType,
                'filename' => $mediaFilename,
                'file_size' => $mediaFileSize,
                'reply_to' => $replyTo,
                'timestamp' => now()->toIso8601String(),
                'status' => $isFromMe ? 'sent' : 'received',
                'direction' => $direction,
                'sender' => $senderRole,
                'senderName' => $senderName,
                'gateway' => 'BAILEYS_GATEWAY',
                'gateway_phone' => $detectedGateway,
                'session' => $sessionKey ?: 'default',
                'raw' => $data,
            ];

            try {
                $chat = WhatsAppChat::firstOrCreate(
                    ['phone_number' => $cleanPhone],
                    [
                        'customer_name' => $senderName ?: ('PIC '.$cleanPhone),
                        'folder' => 'all',
                        'unread_count' => 0,
                    ]
                );

                $chat->update([
                    'last_message' => $rawText ?: ($mediaType ? "[$mediaType]" : ($isFromMe ? 'Pesan keluar' : 'Pesan masuk')),
                    'last_message_at' => now(),
                    'unread_count' => $direction === 'inbound' ? ($chat->unread_count + 1) : $chat->unread_count,
                ]);

                WhatsAppMessage::create([
                    'whatsapp_chat_id' => $chat->id,
                    'message_id' => $messageId,
                    'sender_type' => $senderType,
                    'agent_name' => $senderName,
                    'message' => $rawText ?: ($mediaType ? "[$mediaType]" : ''),
                    'media_url' => $mediaUrl,
                    'media_type' => $mediaType,
                    'reply_to' => $replyTo,
                    'raw_payload' => $data,
                    'status' => $isFromMe ? 'sent' : 'received',
                ]);
            } catch (\Throwable) {
            }

            // Smart Read Inference: Jika kontak/PIC membalas chat (inbound), tandai semua pesan outbound sebelumnya ke nomor ini sebagai 'read' (Centang 2 Biru)
            if (! $isFromMe && $cleanPhone) {
                $nowMs = time() * 1000;
                foreach ($messages as &$prevM) {
                    $mPhone = preg_replace('/\D/', '', (string) ($prevM['phone'] ?? ''));
                    if ($mPhone === $cleanPhone && ($prevM['direction'] ?? '') === 'outbound' && ($prevM['status'] ?? '') !== 'read') {
                        $prevM['status'] = 'read';
                        $prevM['status_updated_at'] = $nowMs;
                    }
                }
                unset($prevM);

                try {
                    if (isset($chat)) {
                        WhatsAppMessage::where('whatsapp_chat_id', $chat->id)
                            ->where('sender_type', 'admin')
                            ->where('status', '!=', 'read')
                            ->update(['status' => 'read']);
                    }
                } catch (\Throwable) {}

                $replySnippet = trim((string) ($rawText ?: ($mediaType ? "[{$mediaType}]" : '')));
                if ($replySnippet !== '') {
                    try {
                        app(\App\Services\CrmFollowUpService::class)->markCustomerReplied(
                            (string) $cleanPhone,
                            $replySnippet
                        );
                    } catch (\Throwable) {}
                }
            }

            try {
                $messages[] = $entry;
                $trimmed = array_slice($messages, -1000);
                @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
            } catch (\Throwable) {
            }

            return response()->json([
                'status' => '200',
                'message' => 'Baileys/WAHA webhook received and processed',
                'entry' => $entry,
            ]);
        }

        // 2. Dukungan Webhook WatZap Cloud API Standar
        $payload = (isset($data['data']) && is_array($data['data'])) ? $data['data'] : $data;

        $rawPhone = $payload['phone_no'] ?? $payload['sender_number'] ?? $payload['phone'] ?? $payload['from'] ?? $payload['wa_number'] ?? $data['phone_no'] ?? $data['sender_number'] ?? $data['phone'] ?? '';
        $cleanPhone = $watzapService->resolvePhoneOrLid((string) $rawPhone);
        $message = $payload['message'] ?? $payload['text'] ?? $payload['caption'] ?? $payload['body'] ?? $data['message'] ?? $data['text'] ?? '';
        $mediaUrl = $payload['media_url'] ?? $payload['url'] ?? $payload['image_url'] ?? $payload['file_url'] ?? $data['media_url'] ?? $data['url'] ?? null;
        $mediaType = $payload['media_type'] ?? $payload['type'] ?? $data['media_type'] ?? null;
        $filename = $payload['filename'] ?? $payload['file_name'] ?? $data['filename'] ?? null;
        $fileSize = $payload['file_size'] ?? $data['file_size'] ?? null;
        $senderName = $payload['sender_name'] ?? $payload['name'] ?? $payload['pushname'] ?? $data['sender_name'] ?? $data['name'] ?? null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = $file->getClientOriginalName() ?: ('file_'.time());
            $mimeType = $file->getMimeType() ?: 'application/octet-stream';
            $fileSize = $file->getSize();
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isImage = str_starts_with($mimeType, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
            $mediaType = $isImage ? 'image' : 'document';

            $media = BroadcastMedia::create([
                'user_id' => $request->user()?->id,
                'filename' => $filename,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'data' => base64_encode($file->getContent()),
            ]);

            $mediaUrl = route('broadcasts.media.show', [
                'media' => $media->id,
                'filename' => $filename,
            ], true);
        }

        if (! $mediaType && $mediaUrl) {
            $pathExt = strtolower(pathinfo(parse_url($mediaUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            $mediaType = in_array($pathExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'document';
        }

        // Quoted reply parser from text
        $parsedQuote = $this->parseQuotedFromText((string) $message);
        $message = $parsedQuote['cleanText'];
        $replyTo = $parsedQuote['replyTo'];

        $entry = [
            'messageId' => $data['message_id'] ?? ('in_'.uniqid()),
            'phone' => $cleanPhone ?: $rawPhone,
            'message' => $message,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
            'filename' => $filename,
            'file_size' => $fileSize,
            'reply_to' => $replyTo,
            'timestamp' => now()->toIso8601String(),
            'status' => 'received',
            'direction' => 'inbound',
            'sender' => 'PIC',
            'senderName' => $senderName,
            'gateway' => 'WATZAP',
            'raw' => $data,
        ];

        try {
            if ($cleanPhone) {
                $chat = WhatsAppChat::firstOrCreate(
                    ['phone_number' => $cleanPhone],
                    [
                        'customer_name' => $senderName ?: ('PIC '.$cleanPhone),
                        'folder' => 'all',
                        'unread_count' => 0,
                    ]
                );
                $chat->update([
                    'last_message' => $message,
                    'last_message_at' => now(),
                    'unread_count' => $chat->unread_count + 1,
                ]);
                WhatsAppMessage::create([
                    'whatsapp_chat_id' => $chat->id,
                    'message_id' => $entry['messageId'],
                    'sender_type' => 'customer',
                    'agent_name' => $senderName,
                    'message' => $message,
                    'media_url' => $mediaUrl,
                    'media_type' => $mediaType,
                    'reply_to' => $replyTo,
                    'raw_payload' => $data,
                    'status' => 'received',
                ]);
            }
        } catch (\Throwable) {
        }

        try {
            $messages[] = $entry;
            $trimmed = array_slice($messages, -1000);
            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
        } catch (\Throwable) {
        }

        return response()->json([
            'status' => '200',
            'message' => 'Webhook received',
            'entry' => $entry,
        ]);
    }

    public function omniResolve(Request $request): JsonResponse
    {
        $localFile = $this->storagePath.DIRECTORY_SEPARATOR.'omni_resolved_chats.json';

        if ($request->isMethod('get')) {
            return response()->json([
                'success' => true,
                'resolvedChats' => $this->resolveOmniResolvedMap(),
            ]);
        }

        if ($denied = $this->denyIfGuest($request)) {
            return $denied;
        }

        // Mode POST: Toggle status resolved chat
        $body = $request->all();
        $rawPhone = $body['phone'] ?? $body['picKey'] ?? '';
        $phone = preg_replace('/\D/', '', (string) $rawPhone);
        if (str_starts_with($phone, '08')) {
            $phone = '62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62'.$phone;
        }

        if (! $phone || strlen($phone) < 9) {
            return response()->json(['success' => false, 'error' => 'Nomor telepon tidak valid'], 400);
        }

        $isResolved = $request->boolean('is_resolved') || $request->boolean('isResolved') || ($body['action'] ?? '') === 'resolve';
        $resolvedBy = trim((string) ($body['resolvedBy'] ?? ($request->user()?->name ?: 'Admin')));
        $now = now();

        try {
            WhatsAppChat::updateOrCreate(
                ['phone_number' => $phone],
                [
                    'customer_name' => 'PIC '.$phone,
                    'is_resolved' => $isResolved,
                    'resolved_by' => $resolvedBy,
                    'resolved_at' => $isResolved ? $now : null,
                ]
            );
        } catch (\Throwable) {
        }

        try {
            $localData = File::exists($localFile) ? json_decode(File::get($localFile), true) ?: [] : [];
            if ($isResolved) {
                $localData[$phone] = [
                    'isResolved' => true,
                    'resolvedAt' => $now->getTimestampMs(),
                    'resolvedBy' => $resolvedBy,
                ];
            } else {
                unset($localData[$phone]);
            }
            @File::put($localFile, json_encode($localData, JSON_PRETTY_PRINT));
        } catch (\Throwable) {
        }

        return response()->json([
            'success' => true,
            'phone' => $phone,
            'is_resolved' => $isResolved,
            'isResolved' => $isResolved,
            'resolvedAt' => $now->getTimestampMs(),
            'resolvedBy' => $resolvedBy,
        ]);
    }

    public function deleteOmniChats(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfGuest($request)) {
            return $denied;
        }

        $phones = (array) $request->input('phones', []);
        if (empty($phones)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada nomor yang dipilih'], 422);
        }

        $cleanPhones = array_unique(array_filter(array_map(function ($p) {
            $c = preg_replace('/\D/', '', (string) $p);
            return $c ?: null;
        }, $phones)));

        if (empty($cleanPhones)) {
            return response()->json(['success' => false, 'message' => 'Nomor tidak valid'], 422);
        }

        $expandedPhones = [];
        foreach ($cleanPhones as $cp) {
            $expandedPhones[$cp] = true;
            if (str_starts_with($cp, '08')) {
                $expandedPhones['62'.substr($cp, 1)] = true;
            } elseif (str_starts_with($cp, '628')) {
                $expandedPhones['0'.substr($cp, 2)] = true;
            }
            if (strlen($cp) >= 9) {
                $expandedPhones[substr($cp, -9)] = true;
            }
        }
        $phoneMap = $expandedPhones;

        // Catat timestamp penghapusan per nomor agar sync BroadcastReport lama tidak memunculkan chat terhapus kembali
        $this->recordOmniDeletedPhones(array_keys($expandedPhones));

        // 1. Hapus dari watzap_messages.json
        try {
            $msgFile = $this->storagePath.DIRECTORY_SEPARATOR.'watzap_messages.json';
            if (File::exists($msgFile)) {
                $messages = json_decode(File::get($msgFile), true) ?? [];
                $filtered = array_values(array_filter($messages, function ($m) use ($phoneMap) {
                    $p = preg_replace('/\D/', '', (string) ($m['phone'] ?? ''));
                    if ($p === '') {
                        return true;
                    }
                    $last9 = strlen($p) >= 9 ? substr($p, -9) : '';
                    return ! isset($phoneMap[$p]) && ($last9 === '' || ! isset($phoneMap[$last9]));
                }));
                @File::put($msgFile, json_encode($filtered, JSON_PRETTY_PRINT));
            }
        } catch (\Throwable $e) {}

        // 2. Hapus dari database WhatsAppChat & WhatsAppMessage
        try {
            $lookupList = array_values(array_unique(array_merge($cleanPhones, array_keys($expandedPhones))));
            $chats = WhatsAppChat::whereIn('phone_number', $lookupList)->get();
            foreach ($chats as $chat) {
                WhatsAppMessage::where('whatsapp_chat_id', $chat->id)->delete();
                $chat->delete();
            }
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'message' => count($cleanPhones).' obrolan berhasil dihapus.',
            'deleted_count' => count($cleanPhones),
        ]);
    }

    private function denyIfGuest(Request $request): ?JsonResponse
    {
        if ($request->user()?->isGuest()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Akun Tamu (Guest) hanya memiliki izin melihat data.',
            ], 403);
        }

        return null;
    }

    /**
     * @return array<string, array{isResolved: bool, resolvedAt: int, resolvedBy: string}>
     */
    private function resolveOmniResolvedMap(): array
    {
        $localFile = $this->storagePath.DIRECTORY_SEPARATOR.'omni_resolved_chats.json';
        $resolvedMap = [];

        try {
            $chats = WhatsAppChat::where('is_resolved', true)->get(['phone_number', 'resolved_at', 'resolved_by']);
            foreach ($chats as $c) {
                $phone = $c->phone_number;
                if ($phone) {
                    $resolvedMap[$phone] = [
                        'isResolved' => true,
                        'resolvedAt' => $c->resolved_at ? $c->resolved_at->getTimestampMs() : (time() * 1000),
                        'resolvedBy' => $c->resolved_by ?: 'Admin',
                    ];
                }
            }
        } catch (\Throwable) {
            if (File::exists($localFile)) {
                $resolvedMap = json_decode(File::get($localFile), true) ?: [];
            }
        }

        return $resolvedMap;
    }

    /**
     * @return array<string, int>
     */
    private function getOmniDeletedPhoneMap(): array
    {
        $file = $this->storagePath.DIRECTORY_SEPARATOR.'omni_deleted_phones.json';
        if (! File::exists($file)) {
            return [];
        }

        $decoded = json_decode((string) File::get($file), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function recordOmniDeletedPhones(array $keys): void
    {
        try {
            $file = $this->storagePath.DIRECTORY_SEPARATOR.'omni_deleted_phones.json';
            $map = $this->getOmniDeletedPhoneMap();
            $nowMs = now()->getTimestampMs();
            foreach ($keys as $k) {
                if ($k !== '') {
                    $map[$k] = $nowMs;
                }
            }
            @File::put($file, json_encode($map, JSON_PRETTY_PRINT));
        } catch (\Throwable) {
        }
    }

    public function watzapMedia(Request $request, WatzapService $watzapService): Response
    {
        $file = ltrim((string) $request->query('file', ''), '/\\');
        if ($file === '') {
            return response('Parameter file is required', 400);
        }

        try {
            $session = $watzapService->getWahaSession();
            $path = (str_starts_with($file, 'default/') || str_starts_with($file, "{$session}/"))
                ? $file
                : "{$session}/{$file}";

            $wahaUrl = $watzapService->getWahaUrl().'/api/files/'.$path;
            $res = Http::timeout(10)
                ->withHeaders(['X-Api-Key' => $watzapService->getWahaApiKey()])
                ->get($wahaUrl);

            if (! $res->successful()) {
                $fallbackUrl = $watzapService->getWahaUrl().'/api/files/'.$file;
                $res = Http::timeout(10)
                    ->withHeaders(['X-Api-Key' => $watzapService->getWahaApiKey()])
                    ->get($fallbackUrl);
            }

            if (! $res->successful()) {
                return response('Failed to fetch file from WAHA: '.$res->status(), $res->status());
            }

            $contentType = $res->header('Content-Type') ?: 'application/octet-stream';

            return response($res->body(), 200, [
                'Content-Type' => $contentType,
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        } catch (\Throwable $e) {
            return response('Internal media proxy error: '.$e->getMessage(), 500);
        }
    }

    /**
     * Dapatkan URL foto profil WhatsApp kontak secara non-blocking via Baileys atau WAHA
     */
    public function whatsappProfilePic(Request $request, WatzapService $watzapService): \Illuminate\Http\JsonResponse
    {
        $rawPhone = (string) $request->query('phone', '');
        $phone = preg_replace('/\D/', '', $rawPhone);
        if (! $phone) {
            return response()->json(['success' => false, 'url' => null, 'message' => 'Phone required']);
        }

        if (str_starts_with($phone, '08')) {
            $phone = '628' . substr($phone, 2);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62' . $phone;
        }

        $cacheKey = "wa_profile_pic_{$phone}";
        $cachedUrl = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if ($cachedUrl !== null) {
            return response()->json([
                'success' => ! empty($cachedUrl),
                'url' => $cachedUrl ?: null,
                'cached' => true,
            ]);
        }

        $profilePicUrl = null;

        // 1. Coba ambil via Baileys Bot Gateway jika aktif
        if ($watzapService->isBaileysEnabled()) {
            try {
                $baileysUrl = $watzapService->getBaileysUrl();
                $res = Http::timeout(4)
                    ->withHeaders(['X-Api-Key' => $watzapService->getBaileysApiKey()])
                    ->get("{$baileysUrl}/api/profile-picture", ['phone' => $phone]);

                if ($res->successful() && ! empty($res->json('url'))) {
                    $profilePicUrl = (string) $res->json('url');
                }
            } catch (\Throwable) {}
        }

        // 2. Fallback via WAHA VPS jika Baileys tidak memiliki foto
        if (! $profilePicUrl && $watzapService->isWahaEnabled()) {
            try {
                $wahaUrl = $watzapService->getWahaUrl();
                $session = $watzapService->getWahaSession();
                $res = Http::timeout(4)
                    ->withHeaders(['X-Api-Key' => $watzapService->getWahaApiKey()])
                    ->get("{$wahaUrl}/api/contacts/profile-picture", [
                        'session' => $session,
                        'contactId' => "{$phone}@c.us",
                    ]);

                if ($res->successful() && ! empty($res->json('url') ?? $res->json('profilePictureURL'))) {
                    $profilePicUrl = (string) ($res->json('url') ?? $res->json('profilePictureURL'));
                }
            } catch (\Throwable) {}
        }

        if ($profilePicUrl) {
            // Cache foto profil selama 3 hari agar hemat kuota dan super cepat
            \Illuminate\Support\Facades\Cache::put($cacheKey, $profilePicUrl, now()->addDays(3));
            return response()->json(['success' => true, 'url' => $profilePicUrl]);
        }

        // Jika tidak ada foto atau privasi disembunyikan, cache selama 1 jam agar tidak berulang-ulang query
        \Illuminate\Support\Facades\Cache::put($cacheKey, '', now()->addHours(1));

        return response()->json(['success' => false, 'url' => null]);
    }

    /**
     * Parse smart WhatsApp quoted text (> *Sender*:\n> message\n\nReply)
     *
     * @return array{cleanText: string, replyTo: array{senderName: string, text: string}|null}
     */
    protected function parseQuotedFromText(?string $rawText): array
    {
        if (! $rawText) {
            return ['cleanText' => '', 'replyTo' => null];
        }

        $trimmed = trim($rawText);
        if (! str_starts_with($trimmed, '>')) {
            return ['cleanText' => $rawText, 'replyTo' => null];
        }

        if (preg_match('/^>(?: \*(.*?)\*:?)?\s*([\s\S]*?)\n\n([\s\S]*)$/', $trimmed, $m1)) {
            $sender = trim($m1[1] ?: 'Pesan');
            $quoted = trim(preg_replace('/^>\s?/m', '', $m1[2]));
            $actual = trim($m1[3]);

            return [
                'cleanText' => $actual,
                'replyTo' => ['senderName' => $sender, 'text' => $quoted],
            ];
        }

        if (preg_match('/^> \[(.*?)\]\s*([\s\S]*?)\n\n([\s\S]*)$/', $trimmed, $m2)) {
            $sender = trim($m2[1] ?: 'Pesan');
            $quoted = trim(preg_replace('/^>\s?/m', '', $m2[2]));
            $actual = trim($m2[3]);

            return [
                'cleanText' => $actual,
                'replyTo' => ['senderName' => $sender, 'text' => $quoted],
            ];
        }

        if (preg_match('/^> ([\s\S]*?)\n\n([\s\S]*)$/', $trimmed, $m3)) {
            $quoted = trim(preg_replace('/^>\s?/m', '', $m3[1]));
            $actual = trim($m3[2]);

            return [
                'cleanText' => $actual,
                'replyTo' => ['senderName' => 'Pesan', 'text' => $quoted],
            ];
        }

        return ['cleanText' => $rawText, 'replyTo' => null];
    }

    public function watzapSimulateReceive(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfGuest($request)) {
            return $denied;
        }

        $phone = $request->input('phone') ?: '6281234567890';
        $message = trim((string) $request->input('message', ''));
        $senderName = $request->input('sender_name') ?: 'PIC FU Gadgetmart';
        $mediaType = $request->input('media_type');
        $mediaUrl = $request->input('media_url');
        $filename = $request->input('filename');
        $fileSize = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = $file->getClientOriginalName() ?: ('sim_'.time());
            $mimeType = $file->getMimeType() ?: 'application/octet-stream';
            $fileSize = $file->getSize();
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isImage = str_starts_with($mimeType, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
            $mediaType = $isImage ? 'image' : 'document';

            $media = BroadcastMedia::create([
                'user_id' => $request->user()?->id,
                'filename' => $filename,
                'mime_type' => $mimeType,
                'file_size' => $fileSize,
                'data' => base64_encode($file->getContent()),
            ]);

            $mediaUrl = route('broadcasts.media.show', [
                'media' => $media->id,
                'filename' => $filename,
            ], true);
        }

        if (! $message && ! $mediaUrl) {
            $message = 'Halo Admin, ini chat simulasi konfirmasi follow-up customer.';
        }

        $entry = [
            'messageId' => 'sim_in_'.uniqid(),
            'phone' => $phone,
            'message' => $message,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
            'filename' => $filename,
            'file_size' => $fileSize,
            'timestamp' => now()->toIso8601String(),
            'status' => 'received',
            'direction' => 'inbound',
            'sender' => 'PIC',
            'senderName' => $senderName,
        ];

        try {
            $msgFile = $this->storagePath.DIRECTORY_SEPARATOR.'watzap_messages.json';
            $messages = File::exists($msgFile) ? json_decode(File::get($msgFile), true) ?? [] : [];
            $messages[] = $entry;
            $trimmed = array_slice($messages, -1000);
            @File::put($msgFile, json_encode($trimmed, JSON_PRETTY_PRINT));
        } catch (\Throwable $e) {
        }

        return response()->json([
            'success' => true,
            'message' => 'Simulasi pesan WhatsApp masuk berhasil dibuat!',
            'entry' => $entry,
        ]);
    }

    public function getExcel(Request $request): BinaryFileResponse|Response|JsonResponse
    {
        $fileType = $request->query('type', 'turnover');
        $targetFileName = $fileType === 'croselling' ? 'CROSSELLING-12102026.xlsx' : 'turnover.xlsx';
        $path = $this->storagePath.DIRECTORY_SEPARATOR.$targetFileName;

        $prefix = $fileType === 'croselling' ? 'workspace_croselling' : 'workspace_turnover';

        if ($request->isMethod('delete')) {
            $user = $request->user();
            if (! $user || ! $user->isSuperAdmin()) {
                return response()->json(['error' => 'Akses ditolak: Hanya Superadmin yang dapat mereset data.'], 403);
            }
            Setting::whereIn('key', [
                "{$prefix}_mtime",
                "{$prefix}_uploader",
                "{$prefix}_file_base64",
                "{$prefix}_filesize",
                "{$prefix}_filename",
            ])->delete();

            return response()->json(['success' => true, 'message' => "File {$fileType} di-reset ke default."]);
        }

        // Check if database has custom file uploaded by user
        $dbMtime = (int) (Setting::where('key', "{$prefix}_mtime")->value('value') ?? 0);
        $uploader = Setting::where('key', "{$prefix}_uploader")->value('value') ?? 'Superadmin';

        if ($dbMtime > 0) {
            $base64 = Setting::where('key', "{$prefix}_file_base64")->value('value');
            if (! empty($base64)) {
                $binary = base64_decode($base64);

                return response($binary, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => "attachment; filename=\"{$targetFileName}\"",
                    'X-Custom-File' => 'true',
                    'X-File-Timestamp' => date('c', (int) ($dbMtime / 1000)),
                    'X-File-Uploader' => $uploader,
                ]);
            }
        }

        if (File::exists($path)) {
            return response()->download($path, $targetFileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Custom-File' => 'true',
                'X-File-Timestamp' => date('c', File::lastModified($path)),
                'X-File-Uploader' => $uploader,
            ]);
        }

        return response()->json(['error' => 'File tidak ditemukan'], 404);
    }

    public function saveExcel(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return response()->json([
                'error' => 'Akses ditolak: Hanya pengguna dengan akses Superadmin yang dapat memperbarui database Cross Selling.',
            ], 403);
        }

        $fileType = $request->query('type', 'turnover');
        $targetFileName = $fileType === 'croselling' ? 'CROSSELLING-12102026.xlsx' : 'turnover.xlsx';
        $targetPath = $this->storagePath.DIRECTORY_SEPARATOR.$targetFileName;

        $content = $request->getContent();
        if (empty($content)) {
            return response()->json(['error' => 'Data file kosong.'], 400);
        }

        @File::put($targetPath, $content);

        $nowMs = (string) round(microtime(true) * 1000);
        $prefix = $fileType === 'croselling' ? 'workspace_croselling' : 'workspace_turnover';
        try {
            Setting::updateOrCreate(['key' => "{$prefix}_mtime"], ['value' => $nowMs]);
            Setting::updateOrCreate(['key' => "{$prefix}_uploader"], ['value' => $user->name]);
            Setting::updateOrCreate(['key' => "{$prefix}_filesize"], ['value' => (string) strlen($content)]);
            try {
                Setting::updateOrCreate(['key' => "{$prefix}_file_base64"], ['value' => base64_encode($content)]);
            } catch (\Throwable $b64Err) {
                \Illuminate\Support\Facades\Log::warning("Workspace saveExcel base64 warning: {$b64Err->getMessage()}");
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Workspace saveExcel error: {$e->getMessage()}");
        }

        return response()->json([
            'success' => true,
            'message' => "File {$targetFileName} berhasil disimpan dan disinkronkan ke seluruh perangkat!",
            'mtimeMs' => (int) $nowMs,
            'uploader' => $user->name,
        ]);
    }

    public function uploadExcelChunk(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return response()->json([
                'error' => 'Akses ditolak: Hanya pengguna dengan akses Superadmin yang dapat memperbarui database Cross Selling.',
            ], 403);
        }

        $uploadId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($request->input('upload_id') ?: $request->header('X-Upload-Id', '')));
        $chunkIndex = (int) ($request->input('chunk_index') ?? $request->header('X-Chunk-Index', -1));
        $totalChunks = (int) ($request->input('total_chunks') ?? $request->header('X-Total-Chunks', 0));
        $fileType = (string) ($request->input('file_type') ?: $request->header('X-File-Type', 'croselling'));
        $originalName = (string) ($request->input('original_name') ?: $request->header('X-Original-Filename', 'CROSSELLING-12102026.xlsx'));

        if (empty($uploadId) || $chunkIndex < 0 || $totalChunks <= 0) {
            return response()->json(['error' => 'Parameter chunk upload tidak valid.'], 400);
        }

        if ($request->hasFile('chunk')) {
            $content = File::get($request->file('chunk')->getRealPath());
        } elseif ($request->filled('chunk')) {
            $content = (string) $request->input('chunk');
        } else {
            $content = $request->getContent();
        }

        if (empty($content)) {
            return response()->json(['error' => 'Isi chunk data kosong.'], 400);
        }

        $tempDir = storage_path("app/tmp_chunks/{$uploadId}");
        File::ensureDirectoryExists($tempDir);
        File::put("{$tempDir}/chunk_{$chunkIndex}", $content);

        // Check if all chunks have been received
        $receivedAll = true;
        for ($i = 0; $i < $totalChunks; $i++) {
            if (! File::exists("{$tempDir}/chunk_{$i}")) {
                $receivedAll = false;
                break;
            }
        }

        if (! $receivedAll) {
            return response()->json([
                'success' => true,
                'chunk_index' => $chunkIndex,
                'completed' => false,
                'message' => "Chunk {$chunkIndex} berhasil diunggah.",
            ]);
        }

        // Reassemble full file
        $fullBuffer = '';
        for ($i = 0; $i < $totalChunks; $i++) {
            $fullBuffer .= File::get("{$tempDir}/chunk_{$i}");
        }

        // Save to public workspace folder (skip writing real static file in testing environment)
        $targetFileName = $fileType === 'croselling' ? 'CROSSELLING-12102026.xlsx' : 'turnover.xlsx';
        $targetPath = $this->storagePath.DIRECTORY_SEPARATOR.$targetFileName;
        if (! app()->environment('testing')) {
            @File::put($targetPath, $fullBuffer);
        }

        $nowMs = (string) round(microtime(true) * 1000);
        $prefix = $fileType === 'croselling' ? 'workspace_croselling' : 'workspace_turnover';
        try {
            Setting::updateOrCreate(['key' => "{$prefix}_mtime"], ['value' => $nowMs]);
            Setting::updateOrCreate(['key' => "{$prefix}_uploader"], ['value' => $user->name]);
            Setting::updateOrCreate(['key' => "{$prefix}_filename"], ['value' => $originalName]);
            Setting::updateOrCreate(['key' => "{$prefix}_filesize"], ['value' => (string) strlen($fullBuffer)]);
            try {
                Setting::updateOrCreate(['key' => "{$prefix}_file_base64"], ['value' => base64_encode($fullBuffer)]);
            } catch (\Throwable $b64Err) {
                \Illuminate\Support\Facades\Log::warning("Workspace uploadExcelChunk base64 warning: {$b64Err->getMessage()}");
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Workspace uploadExcelChunk error: {$e->getMessage()}");
        }

        // Clean up temporary chunks
        File::deleteDirectory($tempDir);

        return response()->json([
            'success' => true,
            'completed' => true,
            'message' => "File {$originalName} berhasil diunggah dan disinkronkan ke seluruh perangkat!",
            'mtimeMs' => (int) $nowMs,
            'uploader' => $user->name,
        ]);
    }

    public function searchAr(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('query', ''));
        if ($query === '') {
            return response()->json(['rows' => []]);
        }

        $digits = preg_replace('/\D/', '', $query);
        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $activeCrossImportIds = DB::table('cross_selling_imports')
            ->where('status', 'completed')
            ->groupBy('batch_label')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        $crossQuery = DB::table('cross_sellings')
            ->where(function ($q) use ($query, $digits, $likeOp) {
                if ($digits !== '') {
                    $q->where('document_number', $digits)
                        ->orWhere('no_hp_customer', 'like', "%{$digits}%");
                }
                $q->orWhere('document_number', $query)
                    ->orWhere('name', $likeOp, "%{$query}%")
                    ->orWhere('customer_vendor_name', $likeOp, "%{$query}%");
            });

        if ($activeCrossImportIds->isNotEmpty()) {
            $results = (clone $crossQuery)
                ->whereIn('cross_selling_import_id', $activeCrossImportIds)
                ->orderByDesc('cross_selling_import_id')
                ->limit(200)
                ->get();

            if ($results->isEmpty()) {
                $results = (clone $crossQuery)
                    ->orderByDesc('cross_selling_import_id')
                    ->limit(200)
                    ->get();
            }
        } else {
            $results = $crossQuery
                ->orderByDesc('id')
                ->limit(200)
                ->get();
        }

        // Jika satu nomor AR muncul pada lebih dari satu batch upload aktif, ambil hanya batch terbaru agar item tidak ganda.
        if ($results->isNotEmpty()) {
            $latestImportPerDoc = [];
            foreach ($results as $row) {
                $docKey = strtoupper(trim((string) ($row->document_number ?? '')));
                $impId = (int) ($row->cross_selling_import_id ?? 0);
                if (! isset($latestImportPerDoc[$docKey]) || $impId > $latestImportPerDoc[$docKey]) {
                    $latestImportPerDoc[$docKey] = $impId;
                }
            }

            $results = $results->filter(function ($row) use ($latestImportPerDoc) {
                $docKey = strtoupper(trim((string) ($row->document_number ?? '')));
                return (int) ($row->cross_selling_import_id ?? 0) === $latestImportPerDoc[$docKey];
            })->take(100)->values();
        }

        // Fallback ke tabel turnovers bila dokumen AR belum ada di cross_sellings (mis. hanya diupload di turnover).
        if ($results->isEmpty() && $digits !== '') {
            $activeTurnoverImportIds = DB::table('turnover_imports')
                ->where('status', 'completed')
                ->groupBy('batch_label')
                ->selectRaw('MAX(id) as id')
                ->pluck('id');

            $turnoverQuery = DB::table('turnovers')
                ->where(function ($q) use ($query, $digits) {
                    $q->where('document_number', $digits)
                        ->orWhere('document_number', $query);
                });

            if ($activeTurnoverImportIds->isNotEmpty()) {
                $turnoverRows = (clone $turnoverQuery)
                    ->whereIn('turnover_import_id', $activeTurnoverImportIds)
                    ->orderByDesc('turnover_import_id')
                    ->limit(50)
                    ->get();

                if ($turnoverRows->isEmpty()) {
                    $turnoverRows = (clone $turnoverQuery)
                        ->orderByDesc('turnover_import_id')
                        ->limit(50)
                        ->get();
                }
            } else {
                $turnoverRows = $turnoverQuery
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get();
            }

            if ($turnoverRows->isNotEmpty()) {
                $latestTurnoverImport = (int) $turnoverRows->max('turnover_import_id');
                $results = $turnoverRows
                    ->filter(fn ($row) => (int) ($row->turnover_import_id ?? 0) === $latestTurnoverImport)
                    ->map(function ($row) {
                        $cabangLabel = trim((string) ($row->sales_cabang ?: ($row->cabang ?: 'POS')));
                        $remarksText = trim((string) ($row->remarks ?? ''));

                        return (object) [
                            'document_number' => $row->document_number,
                            'no_hp_customer' => null,
                            'name' => null,
                            'customer_vendor_name' => null,
                            'customer_vendor_code' => null,
                            'dscription' => 'Transaksi Penjualan SAP (' . $cabangLabel . ')' . ($remarksText !== '' ? ' - ' . $remarksText : ''),
                            'item_code' => null,
                            'itms_grp_nam' => null,
                            'group' => null,
                            'brand' => null,
                            'quantity' => 1,
                            'harga_jual' => (float) ($row->total ?? 0),
                            'gross_profit' => (float) ($row->gross_profit ?? 0),
                            'sc_hl_code' => $row->slp_name,
                            'slp_name' => $row->slp_name,
                            'remarks' => $row->remarks,
                            'posting_date' => $row->posting_date,
                            'waktu' => null,
                            'cabang' => $row->cabang,
                            'source_table' => 'turnovers',
                        ];
                    })
                    ->values();
            }
        }

        $isGuest = $request->user()?->isGuest();
        if ($isGuest) {
            $results = $results->map(function ($row) {
                $row->no_hp_customer = \App\Support\DataMasker::maskPhone($row->no_hp_customer ?? null);
                $row->harga_jual = 0;
                $row->gross_profit = 0;
                return $row;
            });
        }

        return response()->json([
            'query' => $query,
            'count' => $results->count(),
            'rows' => $results,
        ]);
    }

    public function turnoverRecords(Request $request): JsonResponse
    {
        $month = $request->query('month');
        $date = $request->query('date');
        $sales = $request->query('sales');
        $format = $request->query('format');
        $sosmedOnly = $request->boolean('sosmed_only') || $request->query('sosmed_only') === '1';
        $limit = min((int) ($request->query('limit', 100)), 500);

        $query = DB::table('turnovers');

        // Pastikan hanya membaca batch turnover terbaru per periode/label agar tidak terjadi dobel perhitungan
        $activeTurnoverImportIds = DB::table('turnover_imports')
            ->where('status', 'completed')
            ->groupBy('batch_label')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        if ($activeTurnoverImportIds->isNotEmpty()) {
            $query->whereIn('turnover_import_id', $activeTurnoverImportIds);
        }

        if ($date) {
            $query->whereDate('posting_date', $date);
        } elseif ($month) {
            if (is_numeric($month) && strlen((string) $month) <= 2) {
                $query->whereMonth('posting_date', (int) $month);
            } else {
                $query->where('period_label', (string) $month);
            }
        }

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        if ($sales && $sales !== 'all') {
            $query->where('slp_name', $likeOp, "%{$sales}%");
        }

        if ($sosmedOnly) {
            $query->where(function ($sub) use ($likeOp) {
                $sub->where('slp_name', $likeOp, '%bjm.sos%')
                    ->orWhere('remarks', $likeOp, '%bjm.sos%')
                    ->orWhere('sales_cabang', $likeOp, '%bjm.sos%');
            });
        }

        $isGuest = $request->user()?->isGuest();

        if ($format === 'client') {
            $clientLimit = (int) $request->query('limit', 0);
            if ($clientLimit > 0) {
                $query->limit(min($clientLimit, 50000));
            }

            $rows = $query->orderBy('posting_date', 'asc')->get()->map(function ($r) use ($isGuest) {
                return [
                    'Cabang' => $r->cabang ?? '',
                    'Posting Date' => $r->posting_date,
                    'Document Number' => $r->document_number,
                    'Sales Employee Name' => $r->slp_name,
                    'Remarks' => $r->remarks ?? '',
                    'SalesCabang' => $r->sales_cabang ?? '',
                    'DPP' => $isGuest ? 0 : (float) $r->dpp,
                    'GrossProfit' => $isGuest ? 0 : (float) $r->gross_profit,
                    'Total' => (float) $r->total,
                ];
            });

            $mtimeMs = (int) (Setting::where('key', 'workspace_turnover_mtime')->value('value') ?? 0);
            $uploader = Setting::where('key', 'workspace_turnover_uploader')->value('value') ?? 'Superadmin';
            $filename = Setting::where('key', 'workspace_turnover_filename')->value('value') ?? 'turnover.xlsx';

            return response()->json([
                'success' => true,
                'total_count' => $rows->count(),
                'last_uploaded_at' => $mtimeMs > 0 ? date('c', (int) ($mtimeMs / 1000)) : null,
                'last_uploader' => $uploader,
                'filename' => $filename,
                'rows' => $rows,
            ]);
        }

        $totalCount = (clone $query)->count();
        $totalDpp = (float) ((clone $query)->sum('dpp') ?? 0);
        $totalGp = (float) ((clone $query)->sum('gross_profit') ?? 0);

        $rows = $query->orderBy('posting_date', 'desc')->limit($limit)->get();

        $availablePeriods = DB::table('turnovers')
            ->select('period_label', DB::raw('count(*) as count'), DB::raw('sum(dpp) as dpp_sum'))
            ->whereNotNull('period_label')
            ->groupBy('period_label')
            ->orderBy('period_label', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'total_count' => $totalCount,
            'total_dpp' => $totalDpp,
            'total_gp' => $totalGp,
            'available_periods' => $availablePeriods,
            'rows' => $rows,
        ]);
    }

    /**
     * Endpoint API JSON untuk membaca rekaman cross-selling langsung dari Database SQL MySQL.
     * Mendukung auto-lookup cepat O(1) untuk Report 2 & Tab 3 Cek AR tanpa harus download 6.6MB file Excel.
     */
    public function crosellingRecords(Request $request): JsonResponse
    {
        $month = $request->query('month');
        $format = $request->query('format');
        $sosmedOnly = $request->boolean('sosmed_only') || $request->query('sosmed_only') === '1';

        $query = DB::table('cross_sellings');

        // Pastikan hanya membaca batch cross-selling terbaru per periode/label
        $activeCrossImportIds = DB::table('cross_selling_imports')
            ->where('status', 'completed')
            ->groupBy('batch_label')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        if ($activeCrossImportIds->isNotEmpty()) {
            $query->whereIn('cross_selling_import_id', $activeCrossImportIds);
        }

        if ($month) {
            if (is_numeric($month) && strlen((string) $month) <= 2) {
                $query->whereMonth('posting_date', (int) $month);
            } else {
                $query->where('period_label', (string) $month);
            }
        }

        // Jika sosmed_only=1, hanya ambil baris yang document_number-nya tercatat di turnover sosmed
        if ($sosmedOnly) {
            $sosmedDocNumbers = DB::table('turnovers')
                ->where(function ($sub) {
                    $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                    $sub->where('slp_name', $likeOp, '%bjm.sos%')
                        ->orWhere('remarks', $likeOp, '%bjm.sos%')
                        ->orWhere('sales_cabang', $likeOp, '%bjm.sos%');
                })
                ->whereNotNull('document_number')
                ->distinct()
                ->pluck('document_number');

            if ($sosmedDocNumbers->isNotEmpty()) {
                $query->whereIn('document_number', $sosmedDocNumbers);
            }
        }

        $isGuest = $request->user()?->isGuest();

        if ($format === 'client') {
            $rows = $query->orderBy('posting_date', 'asc')->get()->map(function ($r) use ($isGuest) {
                $maskedPhone = $isGuest ? \App\Support\DataMasker::maskPhone($r->no_hp_customer ?? null) : $r->no_hp_customer;
                $qty = (float) ($r->quantity ?? 0);

                return [
                    'Document Number' => $r->document_number,
                    'document_number' => $r->document_number,
                    'ItemCode' => $r->item_code,
                    'Item Code' => $r->item_code,
                    'Dscription' => $r->dscription,
                    'Item/Service Description' => $r->dscription,
                    'ItmsGrpNam' => $r->itms_grp_nam,
                    'Group Name' => $r->group ?: $r->itms_grp_nam,
                    'Group' => $r->group ?: $r->itms_grp_nam,
                    'Brand' => $r->brand,
                    'Quantity' => $qty > 0 ? $qty : 1,
                    'Harga Jual' => $isGuest ? 0 : (float) $r->harga_jual,
                    'Total' => $isGuest ? 0 : (float) $r->harga_jual,
                    'GrossProfit' => $isGuest ? 0 : (float) $r->gross_profit,
                    'Posting Date' => $r->posting_date,
                    'Waktu' => $r->waktu ?? '',
                    'No HP Customer' => $maskedPhone,
                    'no_hp_customer' => $maskedPhone,
                    'Name' => $r->name ?: $r->customer_vendor_name,
                    'name' => $r->name,
                    'Customer/Vendor Code' => $r->customer_vendor_code,
                    'Customer/Vendor Name' => $r->customer_vendor_name,
                    'SC/HL Code' => $r->sc_hl_code,
                    'SlpName' => $r->slp_name,
                    'Sales Employee Name' => $r->slp_name,
                    'Remarks' => $r->remarks,
                    'Cabang' => $r->cabang,
                ];
            });

            $mtimeMs = (int) (Setting::where('key', 'workspace_croselling_mtime')->value('value') ?? 0);
            $uploader = Setting::where('key', 'workspace_croselling_uploader')->value('value') ?? 'Superadmin';
            $filename = Setting::where('key', 'workspace_croselling_filename')->value('value') ?? 'CROSSELLING-12102026.xlsx';

            $latestImport = DB::table('cross_selling_imports')
                ->where('status', 'completed')
                ->orderByDesc('id')
                ->first();

            $uploadTimestamp = $mtimeMs > 0 ? date('c', (int) ($mtimeMs / 1000)) : ($latestImport?->created_at ?? null);
            $uploadUploader = $mtimeMs > 0 ? $uploader : ($latestImport?->uploaded_by ?? 'Superadmin');
            $uploadFilename = $filename ?: ($latestImport?->file_name ?? 'CROSSELLING.xlsx');

            return response()->json([
                'success' => true,
                'total_count' => $rows->count(),
                'last_uploaded_at' => $uploadTimestamp,
                'last_uploader' => $uploadUploader,
                'filename' => $uploadFilename,
                'batch_label' => $latestImport?->batch_label ?? 'Batch 1x Upload',
                'rows' => $rows,
            ]);
        }

        $totalCount = (clone $query)->count();
        $limit = min((int) ($request->query('limit', 100)), 500);
        $rows = $query->orderBy('posting_date', 'desc')->limit($limit)->get();

        return response()->json([
            'success' => true,
            'total_count' => $totalCount,
            'rows' => $rows,
        ]);
    }

    /**
     * Endpoint API JSON untuk membaca dan menyimpan data Klaim AR & Pengawasan Denda secara persisten di server.
     * Memastikan seluruh admin berbagi data keranjang klaim yang sama dan tidak hilang saat ganti perangkat.
     */
    public function arClaims(Request $request): JsonResponse
    {
        $filePath = storage_path('app/ar_claims.json');

        if ($request->isMethod('POST')) {
            if (! auth()->check()) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
            }

            if ($request->user()?->isGuest()) {
                return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan mengubah data klaim AR.'], 403);
            }

            $data = $request->json()->all();
            if (! is_array($data)) {
                $data = json_decode((string) $request->getContent(), true) ?? [];
            }

            // Cegah penghapusan tidak sengaja jika kiriman kosong namun file server sudah memiliki data klaim
            if (empty($data) && file_exists($filePath) && ! $request->boolean('force_empty')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data klaim lama dipertahankan karena payload kiriman kosong.',
                    'count' => 0,
                ]);
            }

            $dir = dirname($filePath);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            // Cadangkan file sebelum overwrite jika file valid & ada isi (> 10 bytes)
            if (file_exists($filePath) && filesize($filePath) > 10) {
                @copy($filePath, storage_path('app/ar_claims.backup.json'));
            }

            // Atomic file write: tulis ke temporary file terlebih dahulu lalu rename
            // Menggunakan compact JSON tanpa PRETTY_PRINT untuk menghemat ukuran file & I/O disk
            $tempFile = $filePath . '.' . uniqid('tmp_', true);
            $jsonEncoded = json_encode($data, JSON_UNESCAPED_UNICODE);
            if (@file_put_contents($tempFile, $jsonEncoded, LOCK_EX) !== false) {
                @rename($tempFile, $filePath);
            } else {
                @file_put_contents($filePath, $jsonEncoded, LOCK_EX);
            }

            return response()->json([
                'success' => true,
                'message' => 'Data klaim AR berhasil disimpan di server',
                'count' => count($data),
            ]);
        }

        // GET request: Hanya boleh diakses pengguna yang sudah login
        if (! auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        if (! file_exists($filePath)) {
            $fallback = public_path('workspace-sosmed/ar_claims.json');
            if (file_exists($fallback)) {
                $raw = @file_get_contents($fallback);
                $list = json_decode((string) $raw, true);
                return response()->json(is_array($list) ? $list : []);
            }

            return response()->json([]);
        }

        // Support ETag / If-None-Match untuk efisiensi transfer data klaim AR
        $fileMtime = filemtime($filePath);
        $etag = '"' . md5($fileMtime . filesize($filePath)) . '"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->noContent(304);
        }

        $raw = @file_get_contents($filePath);
        $list = json_decode((string) $raw, true);

        return response()->json(is_array($list) ? $list : [])
            ->header('ETag', $etag)
            ->header('Cache-Control', 'private, must-revalidate');
    }

    /**
     * Get Auto Follow-Up H+1 Dashboard Data.
     */
    public function autoFuH1Data(Request $request, KeepAutoFollowUpService $service): JsonResponse
    {
        $date = $request->input('date');
        $data = $service->getDashboardData($date);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Send Auto Follow-Up H+1 WhatsApp Digest to PIC(s).
     */
    public function autoFuH1SendDigest(Request $request, KeepAutoFollowUpService $service): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Sesi telah berakhir. Silakan login kembali.'], 401);
        }

        if ($request->user()?->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan mengirim pesan WhatsApp.'], 403);
        }

        $target = strtoupper((string) $request->input('target', 'ALL'));
        $date = $request->input('date');
        $force = (bool) $request->boolean('force', false);

        try {
            if ($target === 'SINGLE') {
                $picPhone = (string) $request->input('pic_phone');
                $picName = (string) $request->input('pic_name', 'Tim Sales');
                $keeps = (array) $request->input('items', []);

                if (empty($keeps) && ! empty($picPhone)) {
                    $dashboardData = $service->getDashboardData($date);
                    foreach ($dashboardData['pic_groups'] as $g) {
                        if ($g['pic_phone'] === $picPhone || $g['pic_name'] === $picName) {
                            $keeps = $g['items'];
                            break;
                        }
                    }
                }

                $res = $service->sendDigestToPic($picPhone, $picName, $keeps, $service->resolveTargetDate($date));
                return response()->json($res);
            }

            if ($target === 'STRICT_24H') {
                @set_time_limit(300);
                $res = $service->sendStrict24hAlerts($force);

                return response()->json([
                    'success' => true,
                    'message' => $res['message'] ?? 'Proses pengiriman selesai.',
                    'data' => $res,
                ]);
            }

            @set_time_limit(300);
            $res = $service->sendAllPendingDigests($date, $force);

            return response()->json([
                'success' => true,
                'message' => "Proses pengiriman selesai: {$res['sent_count']} PIC terkirim, {$res['failed_count']} gagal, {$res['skipped_count']} dilewati.",
                'data' => $res,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Auto FU H+1 Send Digest API Error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan di server saat memproses pengiriman: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Save Auto Follow-Up H+1 Settings.
     */
    public function autoFuH1SaveSettings(Request $request, KeepAutoFollowUpService $service): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Sesi telah berakhir. Silakan login kembali.'], 401);
        }

        if ($request->user()?->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan mengubah konfigurasi.'], 403);
        }

        try {
            $service->saveSettings($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Pengaturan jadwal dan template pesan berhasil disimpan!',
                'settings' => $service->getSettings(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Auto FU H+1 Save Settings Error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pengaturan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update/Koreksi nomor WhatsApp PIC yang terkena LID atau salah nomor
     */
    public function autoFuH1UpdatePicPhone(Request $request, KeepAutoFollowUpService $service): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Sesi telah berakhir. Silakan login kembali.'], 401);
        }

        if ($request->user()?->isGuest()) {
            return response()->json(['success' => false, 'message' => 'Akun Guest tidak diizinkan mengubah data.'], 403);
        }

        $picName = trim((string) $request->input('pic_name', ''));
        $oldPhone = trim((string) $request->input('old_phone', ''));
        $newPhoneRaw = trim((string) $request->input('new_phone', ''));

        $cleanNewPhone = $service->normalizePhone($newPhoneRaw);

        if (! $cleanNewPhone || strlen($cleanNewPhone) < 9 || strlen($cleanNewPhone) > 15 || $service->isLidPhone($cleanNewPhone)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp baru tidak valid. Pastikan format nomor seluler aktif (contoh: 0812xxxx / 62812xxxx).',
            ], 422);
        }

        $updatedKeepsCount = 0;
        $updatedEmployee = null;

        // 1. Update di tabel sosmed_keeps
        $query = \App\Models\SosmedKeep::query();
        if ($picName) {
            $query->where('nama_tim_follow_up', $picName);
        } elseif ($oldPhone) {
            $query->where('nomor_fu', $oldPhone);
        }

        $updatedKeepsCount = $query->update([
            'nomor_fu' => $cleanNewPhone,
            'fu_h1_status' => 'PENDING',
            'fu_h1_note' => 'Nomor PIC dikoreksi manual menjadi ' . $cleanNewPhone . ' (Siap dikirim)',
        ]);

        // 2. Update atau sinkronkan ke Master Karyawan (Employee) jika nama cocok
        if ($picName) {
            $namePart = $picName;
            if (str_contains($picName, '-')) {
                $parts = explode('-', $picName);
                $namePart = trim(end($parts));
            }

            try {
                $emp = \App\Models\Employee::where('name', 'LIKE', '%' . $namePart . '%')->first();
                if ($emp) {
                    $emp->update(['phone' => $cleanNewPhone]);
                    $updatedEmployee = $emp->name;
                }
            } catch (\Throwable) {}
        }

        return response()->json([
            'success' => true,
            'message' => "Nomor WhatsApp untuk {$picName} berhasil diperbarui menjadi {$cleanNewPhone}." . 
                         ($updatedEmployee ? " Tersinkron ke Data Karyawan ({$updatedEmployee})." : '') .
                         " {$updatedKeepsCount} data keep diperbarui dan siap dikirim.",
            'new_phone' => $cleanNewPhone,
        ]);
    }
}
