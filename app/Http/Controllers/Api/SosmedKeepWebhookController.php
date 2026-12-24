<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\SosmedKeep;
use App\Services\FonnteService;
use App\Services\KeepKpiSummaryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class SosmedKeepWebhookController extends Controller
{
    public function __construct(
        protected FonnteService $fonnteService
    ) {}

    /**
     * Webhook Handler Fonnte & Direct API (GET / POST compatible)
     * Menggantikan doGet dan doPost dari Google Apps Script secara realtime ke SQL.
     */
    public function handle(Request $request): Response|JsonResponse
    {
        $action = strtoupper((string) ($request->input('action') ?? ''));

        // =========================================================================
        // 1. UPDATE STATUS DARI DASHBOARD (WIN / LOSS / ON PROGRESS)
        // =========================================================================
        if ($action === 'UPDATE_STATUS') {
            $id = $request->input('id');
            $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa');
            $status = $request->input('status');
            $feedback = $request->input('feedback') ?? $request->input('feedbackTimFU');

            return response()->json($this->updateStatusKeep($nomorWA, $status, $feedback, $id));
        }

        // =========================================================================
        // 2. UPDATE REPORT AR DARI DASHBOARD
        // =========================================================================
        if ($action === 'UPDATE_REPORT_AR') {
            $id = $request->input('id');
            $nomorWA = $request->input('nomorWA') ?? $request->input('nomor_wa');
            $arDoc = $request->input('arDoc') ?? $request->input('reportAR') ?? $request->input('report_ar');

            return response()->json($this->updateReportAR($nomorWA, $arDoc, $id));
        }

        // =========================================================================
        // 3. FITUR BOT BAILEYS / VPS: AUTO-CLAIM REACTION JEMPOL (UPDATE KOLOM AC & STATUS ON PROGRESS)
        // =========================================================================
        if ($action === 'UPDATE_REACTION_FU') {
            $messageId = $request->input('message_id') ?? $request->input('messageId');
            $custPhone = $request->input('customerPhone') ?? $request->input('customer_phone') ?? $request->input('nomorWA');
            $nomorFU = $request->input('nomorFU') ?? $request->input('nomor_fu');
            $salesName = $request->input('salesName') ?? $request->input('sales_name') ?? $request->input('nama_sales');
            $id = $request->input('id');
            $emoji = trim((string) ($request->input('emoji') ?? ''));
            $reactionTimestampMs = $request->input('reaction_timestamp_ms')
                ?? $request->input('senderTimestampMs')
                ?? $request->input('reactionTimestampMs');

            return response()->json($this->updateNomorFUByCustomerPhone(
                $custPhone,
                $nomorFU,
                $messageId,
                $salesName,
                $id,
                $emoji,
                $reactionTimestampMs
            ));
        }

        // =========================================================================
        // 4. FITUR BATAL JEMPOL: KOSONGKAN KOLOM AC & KEMBALIKAN STATUS KE PENDING
        // =========================================================================
        if ($action === 'CLEAR_REACTION_FU') {
            $messageId = $request->input('message_id') ?? $request->input('messageId');
            $custPhone = $request->input('customerPhone') ?? $request->input('customer_phone') ?? $request->input('nomorWA');
            $nomorFU = $request->input('nomorFU') ?? $request->input('nomor_fu');
            $salesName = $request->input('salesName') ?? $request->input('sales_name') ?? $request->input('nama_sales');
            $id = $request->input('id');

            return response()->json($this->clearNomorFUByCustomerPhone($custPhone, $nomorFU, $messageId, $id, $salesName));
        }

        // =========================================================================
        // 4B. FITUR HAPUS BARIS KEEP (KOMPATIBEL DENGAN TRIGGER ONEDIT SHEET)
        // =========================================================================
        if ($action === 'DELETE_KEEP' || $action === 'HAPUS_KEEP') {
            $custPhone = $request->input('customerPhone') ?? $request->input('customer_phone') ?? $request->input('nomorWA');
            $id = $request->input('id');

            return response()->json($this->deleteKeep($custPhone, $id));
        }

        // =========================================================================
        // 4C. FITUR TANDAI FORMAT KEEP DIHAPUS DARI GRUP WA (NON-KPI)
        // =========================================================================
        if (in_array($action, ['MARK_KEEP_DELETED_IN_GROUP', 'KEEP_REVOKED', 'REVOKE_KEEP'], true)) {
            $messageId = $request->input('message_id') ?? $request->input('messageId');
            $custPhone = $request->input('customerPhone') ?? $request->input('customer_phone') ?? $request->input('nomorWA');
            $groupId = $request->input('group_id') ?? $request->input('groupId');

            return response()->json($this->markKeepDeletedInGroup($messageId, $custPhone, $groupId));
        }

        // =========================================================================
        // 5. FORMAT KEEP / KREDIT DARI FONNTE + INPUT MESSAGE ID
        // =========================================================================
        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            return response('IGNORED', 200)->header('Content-Type', 'text/plain');
        }

        // Filter rekap harian
        if (preg_match('/total chat sosmed|yang handle|alasan lost\/deal/i', $message)) {
            Log::info('Fonnte Webhook Ignored: DAILY_REPORT', ['sender' => $request->input('sender')]);
            return response('IGNORED_DAILY_REPORT', 200)->header('Content-Type', 'text/plain');
        }

        // Filter wajib ada kata remaks/remarks/kode sosmed/sosmed
        if (! preg_match('/remar?ks?|kode\s*sosmed|admin\s*sosmed|cs\s*sosmed|\bsosmed\s*\d+/i', $message)) {
            Log::info('Fonnte Webhook Ignored: NO_REMARKS', [
                'sender' => $request->input('sender'),
                'preview' => substr($message, 0, 100),
            ]);
            return response('IGNORED_NO_REMAKS', 200)->header('Content-Type', 'text/plain');
        }

        $keep = $this->parseKeep($message);

        if (! isset($keep['remaks']) || trim($keep['remaks']) === '') {
            Log::info('Fonnte Webhook Ignored: NO_REMAKS_AFTER_PARSE', [
                'sender' => $request->input('sender'),
                'preview' => substr($message, 0, 100),
            ]);
            return response('IGNORED_NO_REMAKS', 200)->header('Content-Type', 'text/plain');
        }

        $isMarketplace = (bool) preg_match('/shopee|tokopedia|tiktok/i', $message);
        if (! $isMarketplace && (! isset($keep['nomor']) || trim($keep['nomor']) === '')) {
            // Toleransi jika nomor WA dikosongkan (misal saat sampling/testing atau CS belum isi),
            // tetap izinkan simpan jika nama atau barang sudah terisi agar data format keep tidak hilang.
            if (empty($keep['nama']) && empty($keep['barang'])) {
                Log::info('Fonnte Webhook Ignored: NO_NOMOR_WA_AND_NO_DATA', [
                    'sender' => $request->input('sender'),
                    'preview' => substr($message, 0, 100),
                ]);
                return response('IGNORED_NO_NOMOR_WA', 200)->header('Content-Type', 'text/plain');
            }
        }

        $rawSender = (string) ($request->input('sender') ?? '');
        $rawMember = (string) ($request->input('member') ?? '');
        $isGroup = filter_var($request->input('isgroup', false), FILTER_VALIDATE_BOOLEAN)
            || (bool) $request->input('isGroup')
            || $rawMember !== ''
            || str_contains($rawSender, '@g.us')
            || str_contains($rawSender, '-');

        $nomorPengirim = $isGroup ? ($rawMember ?: $rawSender) : $rawSender;
        $groupId = $isGroup ? $rawSender : '';
        $jenisChat = $isGroup ? 'GRUP' : 'PRIBADI';
        $messageId = $request->input('inboxid') ?: $request->input('id') ?: '';
        $senderName = $request->input('name') ?: '';

        // Tentukan periode (e.g. November-26)
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $now = now('Asia/Makassar');
        if ($reqTs = $request->input('timestamp')) {
            try {
                if (is_numeric($reqTs)) {
                    $now = Carbon::createFromTimestamp((int) $reqTs, 'Asia/Makassar');
                } else {
                    $now = Carbon::parse($reqTs)->setTimezone('Asia/Makassar');
                }
            } catch (\Throwable) {}
        }
        $periode = ($monthNames[$now->month] ?? 'Bulan').'-'.substr((string) $now->year, -2);
        $resolvedCabangGroup = $this->fonnteService->resolveCabangAndGroup(
            $groupId,
            $request->input('group_name'),
            $keep['remaks'] ?? '',
            $message
        );
        $cabang = $resolvedCabangGroup['cabang'] ?? '';
        $grupName = $resolvedCabangGroup['grup'] !== ''
            ? $resolvedCabangGroup['grup']
            : ($request->input('group_name') ?: ($isGroup ? 'GRUP' : ''));

        // Deteksi transaksi Kredit vs Non Kredit
        $isKredit = (bool) preg_match('/format\s*kredit|kredit|pembiayaan|leasing|angsuran|cicilan/i', $message);
        $userKredit = $isKredit ? 'KREDIT' : 'NON KREDIT';

        // Deteksi brand / item dari nama barang
        $b = strtoupper($keep['barang'] ?? '');
        $item = '';
        if (str_contains($b, 'IPHONE') || str_contains($b, 'APPLE') || str_contains($b, 'IPAD') || str_contains($b, 'MACBOOK')) {
            $item = 'IPHONE';
        } elseif (str_contains($b, 'SAMSUNG')) {
            $item = 'SAMSUNG';
        } elseif (str_contains($b, 'OPPO')) {
            $item = 'OPPO';
        } elseif (str_contains($b, 'VIVO')) {
            $item = 'VIVO';
        } elseif (str_contains($b, 'POCO')) {
            $item = 'POCO';
        } elseif (str_contains($b, 'REDMI') || str_contains($b, 'XIAOMI')) {
            $item = 'XIAOMI';
        } elseif (str_contains($b, 'REALME')) {
            $item = 'REALME';
        } elseif (str_contains($b, 'INFINIX')) {
            $item = 'INFINIX';
        } elseif (str_contains($b, 'TECNO')) {
            $item = 'TECNO';
        } elseif (str_contains($b, 'ITEL')) {
            $item = 'ITEL';
        } elseif (str_contains($b, 'HUAWEI')) {
            $item = 'HUAWEI';
        } elseif (str_contains($b, 'ASUS') || str_contains($b, 'ROG')) {
            $item = 'ASUS';
        }

        // =========================================================================
        // ANTI-DUPLIKASI SUPER KETAT (DUAL-FORWARD PROTECTION: FONNTE + BAILEYS BOT)
        // Mencegah pesan format keep yang sama tersimpan dobel di MySQL.
        // =========================================================================
        $cleanCustNumber = preg_replace('/\D/', '', (string) ($keep['nomor'] ?? ''));
        if (str_starts_with($cleanCustNumber, '08')) {
            $normalizedCust = '628'.substr($cleanCustNumber, 2);
        } elseif (str_starts_with($cleanCustNumber, '8')) {
            $normalizedCust = '62'.$cleanCustNumber;
        } else {
            $normalizedCust = $cleanCustNumber;
        }
        $last8 = strlen($cleanCustNumber) >= 8 ? substr($cleanCustNumber, -8) : $cleanCustNumber;

        $cleanBarang = strtolower(trim(preg_replace('/[^a-z0-9]/', '', (string) ($keep['barang'] ?? ''))));
        $cleanNama = strtolower(trim(preg_replace('/[^a-z0-9]/', '', (string) ($keep['nama'] ?? ''))));

        // 1. Cek langsung by message_id jika ada
        if (! empty($messageId)) {
            $existingById = SosmedKeep::where('message_id', $messageId)->first();
            if ($existingById) {
                Log::info('Format Keep Duplicate Ignored by message_id', ['message_id' => $messageId]);
                return response()->json([
                    'status' => 200,
                    'message' => 'DUPLICATE_MESSAGE_ID_IGNORED',
                    'id' => $existingById->id,
                ]);
            }
        }

        // 2. Cek duplikasi cerdas pada 150 data format keep terbaru
        $recentKeeps = SosmedKeep::orderBy('id', 'desc')->take(150)->get();
        $foundDuplicate = null;

        foreach ($recentKeeps as $cand) {
            // Cek kesamaan message_id
            if (! empty($messageId) && ! empty($cand->message_id) && $cand->message_id === $messageId) {
                $foundDuplicate = $cand;
                break;
            }

            // Cek kesamaan nomor WhatsApp (8 digit terakhir)
            $candCleanWA = preg_replace('/\D/', '', (string) $cand->nomor_wa);
            $candLast8 = strlen($candCleanWA) >= 8 ? substr($candCleanWA, -8) : $candCleanWA;
            $samePhone = (! empty($last8) && ! empty($candLast8) && $last8 === $candLast8);

            // Cek kesamaan barang dan nama
            $candCleanBarang = strtolower(trim(preg_replace('/[^a-z0-9]/', '', (string) $cand->barang_keep)));
            $candCleanNama = strtolower(trim(preg_replace('/[^a-z0-9]/', '', (string) $cand->nama)));

            $sameBarang = (! empty($cleanBarang) && ! empty($candCleanBarang) && (
                $cleanBarang === $candCleanBarang ||
                str_contains($cleanBarang, $candCleanBarang) ||
                str_contains($candCleanBarang, $cleanBarang)
            ));
            $sameNama = (! empty($cleanNama) && ! empty($candCleanNama) && $cleanNama === $candCleanNama);

            // Cek kesamaan grup/cabang
            // Jika dikirim ke grup yang berbeda (misal konsumen beli di Grup A lalu beli aksesoris di Grup B),
            // maka ini adalah transaksi berbeda dan BUKAN duplikat!
            $candGroup = strtolower(trim((string) ($cand->grup_id ?: $cand->cabang ?: $cand->grup)));
            $incomingGroup = strtolower(trim((string) ($groupId ?: $cabang ?: $grupName)));
            $sameGroup = empty($candGroup) || empty($incomingGroup) || ($candGroup === $incomingGroup);

            // Duplikasi Fonnte vs Baileys hanya terjadi jika:
            // 1. Berada di grup/cabang yang sama ($sameGroup)
            // 2. Nomor WA konsumen sama ($samePhone)
            // 3. DAN barang yang dibeli sama ($sameBarang)
            // Jika barangnya berbeda (misal beli HP lalu beli aksesoris) atau beda grup, TIDAK dianggap duplikat!
            if ($sameGroup && $samePhone && $sameBarang) {
                $candTime = $cand->keep_timestamp ?: $cand->created_at;
                $diffSec = abs($candTime ? $now->diffInSeconds($candTime) : 0);
                // Batas toleransi 15 menit (900 detik)
                if ($diffSec < 900 || empty($candTime)) {
                    $foundDuplicate = $cand;
                    break;
                }
            }
        }

        if ($foundDuplicate) {
            // Jika data yang sudah ada belum punya message_id (misal dari Fonnte) dan payload ini membawanya (dari Baileys),
            // update message_id agar reaksi emoji Baileys tetap bisa mengklaim baris ini!
            if (empty($foundDuplicate->message_id) && ! empty($messageId)) {
                $foundDuplicate->update(['message_id' => $messageId]);
            }
            Log::info('Format Keep Duplicate Blocked by Smart Deduplication', [
                'existing_id' => $foundDuplicate->id,
                'customer' => $normalizedCust,
                'barang' => $keep['barang'] ?? '',
                'incoming_message_id' => $messageId,
            ]);
            return response()->json([
                'status' => 200,
                'message' => 'DUPLICATE_CONTENT_IGNORED',
                'id' => $foundDuplicate->id,
            ]);
        }

        $newKeep = SosmedKeep::create([
            'message_id' => $messageId,
            'keep_timestamp' => $now->format('Y-m-d H:i:s'),
            'nomor_sender' => (string) $nomorPengirim,
            'grup_id' => (string) $groupId,
            'sender' => (string) $senderName,
            'grup' => (string) $grupName,
            'jenis_chat' => $jenisChat,
            'nama' => $keep['nama'] ?? '',
            'nomor_wa' => $normalizedCust ?: ($keep['nomor'] ?? ''),
            'barang_keep' => $keep['barang'] ?? '',
            'tanggal_ambil' => $keep['tanggal'] ?? '',
            'catatan' => $keep['catatan'] ?? '',
            'remarks' => $keep['remaks'] ?? '',
            'kode_sosmed' => $keep['remaks'] ?? '',
            'cabang' => $cabang,
            'periode' => $periode,
            'status' => 'PENDING',
            'user_kredit' => $userKredit,
            'item' => $item,
        ]);

        Log::info("Fonnte Webhook Saved Keep ID: {$newKeep->id}", [
            'nama' => $newKeep->nama,
            'nomor_wa' => $newKeep->nomor_wa,
            'barang' => $newKeep->barang_keep,
            'remarks' => $newKeep->remarks,
            'cabang' => $newKeep->cabang,
        ]);

        // Simpan juga ke file CSV keep-data.csv untuk backward compatibility
        try {
            $csvFile = public_path('workspace-sosmed' . DIRECTORY_SEPARATOR . 'keep-data.csv');
            if (File::exists($csvFile)) {
                $fp = fopen($csvFile, 'a');
                if ($fp) {
                    fputcsv($fp, [
                        $now->format('Y-m-d H:i:s'),
                        (string) $nomorPengirim,
                        (string) $groupId,
                        (string) $senderName,
                        (string) $grupName,
                        $jenisChat,
                        $keep['nama'] ?? '',
                        $keep['nomor'] ?? '',
                        $keep['barang'] ?? '',
                        $keep['tanggal'] ?? '',
                        $keep['catatan'] ?? '',
                        $keep['remaks'] ?? '',
                        $keep['remaks'] ?? '',
                        '', // report ar
                        '', // tanggal input ar
                        '', // ar vlookup
                        '', // tanggal vlookup
                        $cabang,
                        '', // evidence
                        '', // nomor fu
                        '', // nama tim fu
                        'PENDING',
                        '', // feedback
                        '', // toko kompetitor
                        '', // user kredit
                        $periode,
                        '', // item
                        '', // nomor fu
                    ]);
                    fclose($fp);
                }
            }
        } catch (\Throwable) {}

        // Kirim konfirmasi balasan WA via Fonnte jika fitur diaktifkan
        $autoReplyEnabled = (string) Setting::get('fonnte_autoreply_enabled', '1') !== '0';
        $senderTarget = (string) ($request->input('sender') ?: $nomorPengirim);

        if ($autoReplyEnabled && $senderTarget !== '') {
            $defaultTpl = "✅ Data KEEP berhasil direkap.\n\nNama : {nama}\nNomor WA : {nomor}\nBarang : {barang}\nTanggal Pengambilan : {tanggal}\nRemaks : {remaks}";
            $template = Setting::get('fonnte_autoreply_message', $defaultTpl);
            $balasan = str_replace(
                ['{nama}', '{nomor}', '{barang}', '{tanggal}', '{remaks}'],
                [$keep['nama'] ?: '-', $keep['nomor'] ?: '-', $keep['barang'] ?: '-', $keep['tanggal'] ?: '-', $keep['remaks'] ?: '-'],
                $template
            );

            $this->fonnteService->sendMessage($senderTarget, $balasan, $isGroup);
        }

        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    /**
     * API Get Keeps untuk Frontend Workspace Sosmed
     */
    public function getKeeps(Request $request): JsonResponse
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('sosmed_keeps')) {
                return response()->json([
                    'success' => true,
                    'total' => 0,
                    'data' => [],
                    'message' => 'Tabel sosmed_keeps belum dibuat.',
                ]);
            }

            if (file_exists(public_path('workspace-sosmed' . DIRECTORY_SEPARATOR . 'keep-data.csv')) && ! SosmedKeep::exists()) {
                try {
                    @set_time_limit(180);
                    \Illuminate\Support\Facades\Artisan::call('keep:import-csv');
                } catch (\Throwable $impErr) {
                    \Illuminate\Support\Facades\Log::warning('Auto import CSV in getKeeps error: ' . $impErr->getMessage());
                }
            }

            $user = $request->user();
            $query = SosmedKeep::query()->visibleTo($user);

            if ($periode = $request->input('periode')) {
                if ($periode !== 'ALL') {
                    $query->where('periode', $periode);
                }
            }

            if ($cabang = $request->input('cabang')) {
                if ($cabang !== 'ALL') {
                    $query->where('cabang', $cabang);
                }
            }

            if ($status = $request->input('status')) {
                if ($status !== 'ALL') {
                    $query->where('status', $status);
                }
            }

            if ($search = $request->input('q')) {
                $digits = preg_replace('/\D/', '', $search);
                $query->where(function ($q) use ($search, $digits) {
                    $q->where('nama', 'like', "%{$search}%")
                        ->orWhere('barang_keep', 'like', "%{$search}%")
                        ->orWhere('report_ar', 'like', "%{$search}%")
                        ->orWhere('nama_tim_follow_up', 'like', "%{$search}%");
                    if ($digits !== '') {
                        $cleanSearchId = ltrim((string) $search, '#');
                        if (ctype_digit($cleanSearchId)) {
                            $q->orWhere('id', (int) $cleanSearchId);
                        }
                        $q->orWhere('nomor_wa', 'like', "%{$digits}%")
                            ->orWhere('nomor_fu', 'like', "%{$digits}%")
                            ->orWhere('nomor_follow_up', 'like', "%{$digits}%");
                    }
                });
            }

            $limit = (int) $request->input('limit', 3000);
            if ($limit <= 0 || $limit > 50000) {
                $limit = 3000;
            }

            $fields = [
                'id', 'keep_timestamp', 'nomor_sender', 'grup_id', 'sender', 'grup', 'jenis_chat',
                'nama', 'nomor_wa', 'barang_keep', 'tanggal_ambil', 'catatan', 'remarks',
                'kode_sosmed', 'kode_sosmed_norm', 'report_ar', 'omzet_ar', 'tanggal_input_ar', 'ar_vlookup', 'tanggal_vlookup',
                'cabang', 'evidence', 'nomor_follow_up', 'nama_tim_follow_up', 'timestamp_fu', 'status',
                'feedback_tim_fu', 'nama_toko_kompetitor', 'user_kredit', 'periode', 'item', 'nomor_fu'
            ];

            static $cachedValidKeepFields = null;
            if ($cachedValidKeepFields === null || app()->runningUnitTests()) {
                try {
                    $existingCols = \Illuminate\Support\Facades\Schema::getColumnListing('sosmed_keeps');
                    $cachedValidKeepFields = ! empty($existingCols) ? array_values(array_intersect($fields, $existingCols)) : ['*'];
                } catch (\Throwable) {
                    $cachedValidKeepFields = ['*'];
                }
            }
            $validFields = $cachedValidKeepFields;

            $keeps = $query->latest('id')->limit($limit)->toBase()->get($validFields);

            if ($user?->isGuest()) {
                $keeps = $keeps->map(function ($k) {
                    $arr = (array) $k;
                    if (isset($arr['nomor_wa'])) {
                        $arr['nomor_wa'] = \App\Support\DataMasker::maskPhone($arr['nomor_wa']);
                    }
                    if (isset($arr['nomor_sender'])) {
                        $arr['nomor_sender'] = \App\Support\DataMasker::maskPhone($arr['nomor_sender']);
                    }
                    if (isset($arr['nomor_follow_up'])) {
                        $arr['nomor_follow_up'] = \App\Support\DataMasker::maskPhone($arr['nomor_follow_up']);
                    }
                    if (isset($arr['nomor_fu'])) {
                        $arr['nomor_fu'] = \App\Support\DataMasker::maskPhone($arr['nomor_fu']);
                    }
                    return (object) $arr;
                });
            }

            $kpiService = app(KeepKpiSummaryService::class);
            if (method_exists($kpiService, 'attachCrossSellingOmzetToKeepCollection')) {
                try {
                    $keeps = $kpiService->attachCrossSellingOmzetToKeepCollection($keeps, $user);
                } catch (\Throwable $omzetErr) {
                    \Illuminate\Support\Facades\Log::warning('attachCrossSellingOmzet in getKeeps error: ' . $omzetErr->getMessage());
                }
            }

            $kpiSummary = (! $request->has('with_kpi') || $request->boolean('with_kpi'))
                ? $kpiService->buildSummary($user, [
                    'scope' => $request->input('scope', 'regular'),
                    'periode' => $request->input('periode'),
                    'cabang' => $request->input('cabang'),
                    'kode_sosmed' => $request->input('kode_sosmed'),
                    'tanggal' => $request->input('tanggal'),
                    'q' => $request->input('q'),
                ])
                : null;

            return response()->json([
                'success' => true,
                'scope_mode' => (! $user || $user->canViewAllOperationalData()) ? 'all' : ($user->normalizedKodeSosmed() ?: 'unassigned'),
                'total' => $keeps->count(),
                'server_time' => now('Asia/Makassar')->toIso8601String(),
                'data' => $keeps,
                'kpi_summary' => $kpiSummary,
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('getKeeps error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'total' => 0,
                'data' => [],
            ], 500);
        }
    }

    /**
     * Endpoint terpusat KPI & Closing Rate Format Keep (WIN / valid Report AR, 2 desimal).
     */
    public function getKeepsKpiSummary(Request $request, KeepKpiSummaryService $kpiService): JsonResponse
    {
        $summary = $kpiService->buildSummary($request->user(), [
            'scope' => $request->input('scope', 'regular'),
            'periode' => $request->input('periode', 'ALL'),
            'cabang' => $request->input('cabang', 'ALL'),
            'kode_sosmed' => $request->input('kode_sosmed', 'ALL'),
            'tanggal' => $request->input('tanggal', ''),
            'report_ar' => $request->input('report_ar', ''),
            'q' => $request->input('q', ''),
        ]);

        return response()->json($summary)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Endpoint agregasi progres Format Keep & Total Omset Cross-Selling Month-by-Month dari SQL.
     */
    public function getKeepsMonthlyProgress(Request $request, KeepKpiSummaryService $kpiService): JsonResponse
    {
        $progress = $kpiService->buildMonthlyProgress($request->user(), [
            'scope' => $request->input('scope', 'all'),
            'kode_sosmed' => $request->input('kode_sosmed', 'ALL'),
        ]);

        return response()->json($progress)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * API Polling Ringan untuk Deteksi Keep Baru secara Realtime (Auto-Update & Push Notification)
     */
    public function getLatestKeeps(Request $request): JsonResponse
    {
        $user = $request->user();
        $afterId = (int) $request->input('after_id', 0);
        $maxId = (int) SosmedKeep::query()->visibleTo($user)->max('id');
        $updatedSince = $request->input('updated_since');

        $fields = [
            'id', 'keep_timestamp', 'nomor_sender', 'grup_id', 'sender', 'grup', 'jenis_chat',
            'nama', 'nomor_wa', 'barang_keep', 'tanggal_ambil', 'catatan', 'remarks',
            'kode_sosmed', 'kode_sosmed_norm', 'report_ar', 'omzet_ar', 'tanggal_input_ar', 'ar_vlookup', 'tanggal_vlookup',
            'cabang', 'evidence', 'nomor_follow_up', 'nama_tim_follow_up', 'timestamp_fu', 'status',
            'feedback_tim_fu', 'nama_toko_kompetitor', 'user_kredit', 'periode', 'item', 'nomor_fu',
            'updated_at'
        ];

        $existingCols = \Illuminate\Support\Facades\Schema::getColumnListing('sosmed_keeps');
        $validFields = ! empty($existingCols) ? array_values(array_intersect($fields, $existingCols)) : ['*'];

        $newKeeps = collect();
        if ($afterId > 0 && $maxId > $afterId) {
            $newKeeps = SosmedKeep::query()
                ->visibleTo($user)
                ->where('id', '>', $afterId)
                ->latest('id')
                ->limit(30)
                ->toBase()
                ->get($validFields);
        }

        $updatedKeeps = collect();
        if (! empty($updatedSince)) {
            try {
                $sinceDt = \Carbon\Carbon::parse($updatedSince);
                $updatedKeeps = SosmedKeep::query()
                    ->visibleTo($user)
                    ->where('updated_at', '>=', $sinceDt)
                    ->where(function ($q) use ($afterId) {
                        if ($afterId > 0) {
                            $q->where('id', '<=', $afterId);
                        }
                    })
                    ->latest('updated_at')
                    ->limit(30)
                    ->toBase()
                    ->get($validFields);
            } catch (\Throwable) {
                // Ignore parse errors
            }
        }

        if ($request->user()?->isGuest()) {
            $maskFn = function ($k) {
                $arr = (array) $k;
                if (isset($arr['nomor_wa'])) {
                    $arr['nomor_wa'] = \App\Support\DataMasker::maskPhone($arr['nomor_wa']);
                }
                if (isset($arr['nomor_sender'])) {
                    $arr['nomor_sender'] = \App\Support\DataMasker::maskPhone($arr['nomor_sender']);
                }
                if (isset($arr['nomor_follow_up'])) {
                    $arr['nomor_follow_up'] = \App\Support\DataMasker::maskPhone($arr['nomor_follow_up']);
                }
                if (isset($arr['nomor_fu'])) {
                    $arr['nomor_fu'] = \App\Support\DataMasker::maskPhone($arr['nomor_fu']);
                }
                return (object) $arr;
            };
            $newKeeps = $newKeeps->map($maskFn);
            $updatedKeeps = $updatedKeeps->map($maskFn);
        }

        $kpiService = app(KeepKpiSummaryService::class);
        if (method_exists($kpiService, 'attachCrossSellingOmzetToKeepCollection')) {
            try {
                $newKeeps = $kpiService->attachCrossSellingOmzetToKeepCollection($newKeeps, $request->user());
                $updatedKeeps = $kpiService->attachCrossSellingOmzetToKeepCollection($updatedKeeps, $request->user());
            } catch (\Throwable $omzetErr) {
                \Illuminate\Support\Facades\Log::warning('attachCrossSellingOmzet in getLatestKeeps error: ' . $omzetErr->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'count' => $newKeeps->count(),
            'latest_id' => $maxId,
            'server_time' => now('Asia/Makassar')->toIso8601String(),
            'data' => $newKeeps,
            'updated' => $updatedKeeps,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Update Status Keep (WIN / CLOSING / LOSS / ON PROGRESS)
     */
    private function updateStatusKeep(?string $targetPhone, ?string $newStatus, ?string $feedback = null, $id = null): array
    {
        if ((! $targetPhone && ! $id) || ! $newStatus) {
            return ['success' => false, 'message' => 'Parameter nomorWA/ID atau status kosong'];
        }

        $keep = null;
        if ($id) {
            $keep = SosmedKeep::find($id);
        } elseif ($targetPhone) {
            $cleanPhone = preg_replace('/\D/', '', (string) $targetPhone);
            if ($cleanPhone !== '') {
                $last9 = substr($cleanPhone, -9);
                $keep = SosmedKeep::where(function ($q) use ($cleanPhone, $last9) {
                    $q->where('nomor_wa', $cleanPhone)
                        ->orWhere('nomor_wa', 'like', "%{$last9}");
                })->latest('id')->first();
            }
        }

        if (! $keep) {
            return ['success' => false, 'message' => 'Data keep tidak ditemukan di database.'];
        }

        $keep->status = trim($newStatus);
        if ($feedback !== null && $feedback !== '') {
            $keep->feedback_tim_fu = trim($feedback);
        }
        $keep->save();

        return [
            'success' => true,
            'rowUpdated' => $keep->id,
            'status' => $keep->status,
            'message' => "Status keep ID {$keep->id} berhasil diperbarui menjadi {$keep->status}",
        ];
    }

    /**
     * Update Report AR
     */
    private function updateReportAR(?string $targetPhone, ?string $arDoc, $id = null): array
    {
        if (! $targetPhone && ! $id) {
            return ['success' => false, 'message' => 'Parameter nomorWA atau ID kosong'];
        }

        $cleanARDoc = trim((string) $arDoc);
        $keep = null;
        if ($id) {
            $keep = SosmedKeep::find($id);
        } elseif ($targetPhone) {
            $cleanPhone = preg_replace('/\D/', '', (string) $targetPhone);
            if ($cleanPhone !== '') {
                $last9 = substr($cleanPhone, -9);
                $keep = SosmedKeep::where(function ($q) use ($cleanPhone, $last9) {
                    $q->where('nomor_wa', $cleanPhone)
                        ->orWhere('nomor_wa', 'like', "%{$last9}");
                })->latest('id')->first();
            }
        }

        if (! $keep) {
            return ['success' => false, 'message' => 'Data keep tidak ditemukan di database.'];
        }

        $keep->report_ar = $cleanARDoc;
        $keep->tanggal_input_ar = $cleanARDoc !== '' ? now() : null;
        if (SosmedKeep::hasValidReportAr($cleanARDoc)) {
            $keep->status = SosmedKeep::resolveAutoStatusFromReportAr($keep->status, $cleanARDoc, true);
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'omzet_ar')) {
            $kpiService = app(KeepKpiSummaryService::class);
            $arDigits = $kpiService->normalizeArDocDigits($cleanARDoc);
            if ($arDigits !== '') {
                $omzetMap = $kpiService->resolveCrossSellingOmzetMap([$arDigits]);
                $keep->omzet_ar = $omzetMap[$arDigits] ?? null;
            } else {
                $keep->omzet_ar = null;
            }
        }
        $keep->save();

        return [
            'success' => true,
            'rowUpdated' => $keep->id,
            'reportAR' => $keep->report_ar,
            'omzetAR' => $keep->omzet_ar ?? null,
            'status' => $keep->status,
            'message' => "Report AR keep ID {$keep->id} berhasil diupdate: {$keep->report_ar}",
        ];
    }

    /**
     * Normalisasi nomor WhatsApp ke digit kanonik 628xxx (atau digit mentah jika non-standar / LID).
     */
    private function normalizeFollowUpPhone(?string $raw): string
    {
        $digits = preg_replace('/\D/', '', (string) $raw) ?? '';
        if ($digits === '') {
            return trim((string) $raw);
        }

        if (str_starts_with($digits, '08') && strlen($digits) >= 9 && strlen($digits) <= 14) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8') && strlen($digits) >= 8 && strlen($digits) <= 13) {
            return '62'.$digits;
        }

        return $digits;
    }

    /**
     * Deteksi apakah angka adalah WhatsApp LID internal (>13 digit non-nomor HP RI) bukan nomor telepon asli.
     */
    private function isWhatsAppLidNumber(string $digits): bool
    {
        if ($digits === '') {
            return false;
        }

        if (str_starts_with($digits, '628')) {
            return strlen($digits) > 14;
        }

        return strlen($digits) > 13 || (! str_starts_with($digits, '62') && ! str_starts_with($digits, '08') && ! str_starts_with($digits, '8'));
    }

    /**
     * Cari karyawan berdasarkan nomor telepon ternormalisasi (bebas format 08 / +62 / spasi / tanda hubung).
     */
    private function findEmployeeByPhone(string $cleanPhone): ?\App\Models\Employee
    {
        $normPhone = $this->normalizeFollowUpPhone($cleanPhone);
        if ($this->isWhatsAppLidNumber($normPhone) || strlen($normPhone) < 9) {
            return null;
        }

        $suffix9 = substr($normPhone, -9);

        return \App\Models\Employee::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->get()
            ->first(function (\App\Models\Employee $emp) use ($normPhone, $suffix9): bool {
                $empPhone = $this->normalizeFollowUpPhone($emp->phone);

                return $empPhone !== '' && ($empPhone === $normPhone || substr($empPhone, -9) === $suffix9);
            });
    }

    /**
     * Cocokkan karyawan berdasarkan nama secara ketat (mencegah false-match substring pendek seperti "a" atau "ri").
     */
    private function findEmployeeByExactOrWordName(string $salesName): ?\App\Models\Employee
    {
        $needle = trim(mb_strtolower($salesName));
        if (mb_strlen($needle) < 4) {
            return null;
        }

        $employees = \App\Models\Employee::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->get();

        // 1. Persamaan persis (case-insensitive)
        $exact = $employees->first(fn ($e): bool => mb_strtolower(trim((string) $e->name)) === $needle);
        if ($exact) {
            return $exact;
        }

        // 2. Kecocokan batas kata utuh (mis. nama WA "Siti" -> "SC.PTKC.01 - SITI") hanya jika unik (1 hasil)
        $wordMatches = $employees->filter(function ($e) use ($needle): bool {
            $haystack = mb_strtolower(trim((string) $e->name));

            return (bool) preg_match('/(?:^|\b|\s|-)'.preg_quote($needle, '/').'(?:\b|\s|$)/u', $haystack);
        })->values();

        return $wordMatches->count() === 1 ? $wordMatches->first() : null;
    }

    /**
     * Resolusi identitas resmi (nomor 628xxx & nama PIC) dari sinyal reaksi WhatsApp.
     *
     * @return array{phone: string, is_lid: bool, name: ?string}
     */
    private function resolveReactorIdentity(?string $nomorFU, ?string $salesName): array
    {
        $rawDigits = preg_replace('/\D/', '', (string) $nomorFU) ?? '';
        $storedNomorFU = $rawDigits !== '' ? $rawDigits : trim((string) $nomorFU);
        $cleanNomorFU = $this->normalizeFollowUpPhone($nomorFU);
        $isLid = $this->isWhatsAppLidNumber($cleanNomorFU);
        $trimmedSalesName = trim((string) $salesName);

        // Jika masih berupa LID, coba pecahkan dari Employee / histori Keep dengan pencocokan nama yang ketat
        if ($isLid && $trimmedSalesName !== '') {
            $emp = $this->findEmployeeByExactOrWordName($trimmedSalesName);
            if ($emp && ! empty($emp->phone)) {
                $resolvedPhone = $this->normalizeFollowUpPhone($emp->phone);
                if (! $this->isWhatsAppLidNumber($resolvedPhone) && strlen($resolvedPhone) >= 9) {
                    $cleanNomorFU = $resolvedPhone;
                    $storedNomorFU = $resolvedPhone;
                    $isLid = false;
                }
            }

            if ($isLid && mb_strlen($trimmedSalesName) >= 4) {
                $pastMatches = SosmedKeep::whereRaw('LOWER(TRIM(nama_tim_follow_up)) = ?', [mb_strtolower($trimmedSalesName)])
                    ->where(function ($q) {
                        $q->where('nomor_fu', 'like', '628%')
                            ->orWhere('nomor_fu', 'like', '08%')
                            ->orWhere('nomor_follow_up', 'like', '628%');
                    })
                    ->latest('id')
                    ->limit(5)
                    ->get();

                $distinctPhones = $pastMatches
                    ->map(fn ($p): string => $this->normalizeFollowUpPhone($p->nomor_fu ?: $p->nomor_follow_up))
                    ->filter(fn ($p): bool => $p !== '' && ! $this->isWhatsAppLidNumber($p))
                    ->unique()
                    ->values();

                if ($distinctPhones->count() === 1) {
                    $cleanNomorFU = $distinctPhones->first();
                    $storedNomorFU = $cleanNomorFU;
                    $isLid = false;
                }
            }
        }

        // Prioritas penamaan resmi saat nomor HP valid (non-LID):
        // 1) Master Karyawan (Employee) berdasarkan nomor HP ternormalisasi
        // 2) Histori SosmedKeep resmi berdasarkan nomor HP ternormalisasi (bukan LID)
        // 3) Fallback ke WA pushName ($trimmedSalesName) bila belum terdaftar di Employee/histori
        $resolvedName = null;
        if (! $isLid && strlen($cleanNomorFU) >= 9) {
            $emp = $this->findEmployeeByPhone($cleanNomorFU);
            if ($emp && trim((string) $emp->name) !== '') {
                $resolvedName = trim((string) $emp->name);
            }

            if ($resolvedName === null) {
                $last9FU = substr($cleanNomorFU, -9);
                $existingKeepFU = SosmedKeep::where(function ($q) use ($cleanNomorFU, $last9FU) {
                    $q->where('nomor_follow_up', $cleanNomorFU)
                        ->orWhere('nomor_fu', $cleanNomorFU);
                    if ($last9FU !== '') {
                        $q->orWhere('nomor_follow_up', 'like', "%{$last9FU}")
                            ->orWhere('nomor_fu', 'like', "%{$last9FU}");
                    }
                })
                    ->whereNotNull('nama_tim_follow_up')
                    ->where('nama_tim_follow_up', '!=', '')
                    ->latest('id')
                    ->first();

                if ($existingKeepFU && trim((string) $existingKeepFU->nama_tim_follow_up) !== '') {
                    $resolvedName = trim((string) $existingKeepFU->nama_tim_follow_up);
                }
            }
        }

        if ($resolvedName === null && $trimmedSalesName !== '') {
            $resolvedName = $trimmedSalesName;
        }

        return [
            'phone' => $storedNomorFU,
            'is_lid' => $isLid,
            'name' => $resolvedName,
        ];
    }

    /**
     * Temukan baris SosmedKeep yang tepat tanpa tertukar dengan transaksi customer yang berbeda message_id.
     */
    private function findTargetKeepForReaction(?string $customerPhone, ?string $messageId = null, mixed $id = null): ?SosmedKeep
    {
        if ($id) {
            return SosmedKeep::find($id);
        }

        if ($messageId) {
            $byMsgId = SosmedKeep::where('message_id', $messageId)->first();
            if ($byMsgId) {
                return $byMsgId;
            }
        }

        if ($customerPhone) {
            $cleanCustPhone = preg_replace('/\D/', '', (string) $customerPhone) ?? '';
            if (strlen($cleanCustPhone) >= 8) {
                $last9 = substr($cleanCustPhone, -9);
                $phoneFilter = function ($q) use ($cleanCustPhone, $last9): void {
                    $q->where('nomor_wa', $cleanCustPhone)
                        ->orWhere('nomor_wa', 'like', "%{$last9}");
                };

                // Prioritas 1: baris dengan nomor_wa cocok yang BELUM terikat ke message_id lain (mis. dari Sheet Sync / input manual)
                $unlinkedMatch = SosmedKeep::where($phoneFilter)
                    ->where(function ($q): void {
                        $q->whereNull('message_id')->orWhere('message_id', '');
                    })
                    ->latest('id')
                    ->first();
                if ($unlinkedMatch) {
                    return $unlinkedMatch;
                }

                // Prioritas 2: jika tidak ada messageId spesifik dari pengirim webhook, pakai yang terbaru
                if (! $messageId) {
                    return SosmedKeep::where($phoneFilter)->latest('id')->first();
                }

                // Prioritas 3: fallback terakhir dalam 48 jam hanya untuk baris PENDING yang belum diklaim (antisipasi ID Fonnte vs Baileys berbeda)
                return SosmedKeep::where($phoneFilter)
                    ->where(function ($q): void {
                        $q->whereNull('nomor_fu')->orWhere('nomor_fu', '');
                    })
                    ->where('created_at', '>=', now()->subHours(48))
                    ->latest('id')
                    ->first();
            }
        }

        return null;
    }

    /**
     * Update Reaction FU Bot Baileys / VPS (Auto-Claim Presisi dengan Antrean FIFO)
     */
    private function updateNomorFUByCustomerPhone(
        ?string $customerPhone,
        ?string $nomorFU,
        ?string $messageId = null,
        ?string $salesName = null,
        mixed $id = null,
        string $emoji = '',
        mixed $reactionTimestampMs = null
    ): array {
        if (! $customerPhone && ! $messageId && ! $id) {
            return ['success' => false, 'message' => 'Parameter pencarian (Nomor Customer, Message ID, atau ID Keep) kosong'];
        }

        if (! $nomorFU) {
            return ['success' => false, 'message' => 'Nomor WhatsApp staf follow up (nomor_fu) kosong'];
        }

        $identity = $this->resolveReactorIdentity($nomorFU, $salesName);
        $cleanNomorFU = $identity['phone'];
        $resolvedName = $identity['name'];
        $incomingNormalizedFU = $this->normalizeFollowUpPhone($cleanNomorFU);

        $keep = $this->findTargetKeepForReaction($customerPhone, $messageId, $id);

        if (! $keep) {
            $target = $messageId ? "Message ID {$messageId}" : ($customerPhone ?? "ID {$id}");
            return ['success' => false, 'message' => "Data transaksi format keep ({$target}) tidak ditemukan di database."];
        }

        $hasQueueColumn = \Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'reaction_queue');
        $incomingTsMs = $this->parseReactionTimestampMs($reactionTimestampMs);

        return \Illuminate\Support\Facades\DB::transaction(function () use (
            $keep,
            $messageId,
            $cleanNomorFU,
            $resolvedName,
            $incomingNormalizedFU,
            $emoji,
            $incomingTsMs,
            $hasQueueColumn
        ): array {
            $locked = SosmedKeep::whereKey($keep->id)->lockForUpdate()->first() ?? $keep;

            if (empty($locked->message_id) && ! empty($messageId)) {
                $locked->message_id = $messageId;
            }

            $existingNormalizedFU = $this->normalizeFollowUpPhone($locked->nomor_fu ?: $locked->nomor_follow_up);
            $isProtected = $this->isKeepProtectedFromReactionOverwrite($locked);
            $queue = $this->buildNormalizedReactionQueue($locked, $incomingTsMs);

            $existingIdx = $this->findReactorIndexInQueue($queue, $incomingNormalizedFU, $resolvedName);
            if ($existingIdx !== null) {
                if ($emoji !== '') {
                    $queue[$existingIdx]['emoji'] = $emoji;
                }
                if ($resolvedName) {
                    $queue[$existingIdx]['name'] = $resolvedName;
                }
                if (! empty($cleanNomorFU) && (! $this->isWhatsAppLidNumber($incomingNormalizedFU) || empty($queue[$existingIdx]['phone']))) {
                    $queue[$existingIdx]['phone'] = $cleanNomorFU;
                    $queue[$existingIdx]['norm'] = $incomingNormalizedFU;
                }
            } else {
                $queue[] = [
                    'phone' => $cleanNomorFU,
                    'norm' => $incomingNormalizedFU,
                    'name' => $resolvedName,
                    'emoji' => $emoji,
                    'reacted_at_ms' => $incomingTsMs,
                ];
            }

            // Urutkan antrean menaik berdasarkan waktu reaksi (timestamp WA) sehingga pemegang tercepat selalu di indeks 0
            usort($queue, static function (array $a, array $b): int {
                return ((int) ($a['reacted_at_ms'] ?? 0)) <=> ((int) ($b['reacted_at_ms'] ?? 0));
            });

            if ($hasQueueColumn) {
                $locked->reaction_queue = array_values($queue);
            }

            // Jika sudah ada Report AR / WIN / LOSE / DIHAPUS GRUP dan sudah punya PIC, jangan ubah pemegang utama
            if ($isProtected && $existingNormalizedFU !== '') {
                $locked->save();
                if ($existingNormalizedFU === $incomingNormalizedFU) {
                    return [
                        'success' => true,
                        'claimed' => true,
                        'row' => $locked->id,
                        'customer' => $locked->nomor_wa,
                        'pic' => $locked->nomor_fu ?: $cleanNomorFU,
                        'pic_name' => $locked->nama_tim_follow_up,
                        'status' => $locked->status,
                        'message' => "Format keep sudah diklaim oleh " . ($locked->nama_tim_follow_up ?: $cleanNomorFU),
                    ];
                }

                $holder = $locked->nama_tim_follow_up ?: ($locked->nomor_fu ?: $existingNormalizedFU);
                $pos = ($this->findReactorIndexInQueue($queue, $incomingNormalizedFU, $resolvedName) ?? 0) + 1;

                return [
                    'success' => false,
                    'already_claimed' => true,
                    'queued' => $hasQueueColumn,
                    'queue_position' => $pos,
                    'claimed_by' => $locked->nomor_fu ?: $existingNormalizedFU,
                    'claimed_by_name' => $locked->nama_tim_follow_up,
                    'message' => "Format keep ini sudah diklaim lebih dulu oleh {$holder}.",
                    'row' => $locked->id,
                    'customer' => $locked->nomor_wa,
                ];
            }

            $winner = $queue[0] ?? null;
            if (! $winner || $winner['norm'] !== $incomingNormalizedFU) {
                $locked->save();
                $holder = $locked->nama_tim_follow_up ?: ($winner['name'] ?? ($locked->nomor_fu ?: $existingNormalizedFU));
                $pos = ($this->findReactorIndexInQueue($queue, $incomingNormalizedFU, $resolvedName) ?? 1) + 1;

                return [
                    'success' => false,
                    'already_claimed' => true,
                    'queued' => true,
                    'queue_position' => $pos,
                    'claimed_by' => $locked->nomor_fu ?: ($winner['phone'] ?? $existingNormalizedFU),
                    'claimed_by_name' => $locked->nama_tim_follow_up ?: ($winner['name'] ?? null),
                    'message' => "Format keep ini sudah diklaim lebih dulu oleh {$holder} (Masuk antrean #{$pos}).",
                    'row' => $locked->id,
                    'customer' => $locked->nomor_wa,
                ];
            }

            // Pemenang urutan #1 mengisi (atau mempertahankan) klaim aktif
            $hasTsFuCol = \Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'timestamp_fu');
            $holderChanged = $existingNormalizedFU !== $winner['norm'];
            $locked->nomor_fu = $winner['phone'];
            $locked->nomor_follow_up = $winner['phone'];
            if (! empty($winner['name'])) {
                $locked->nama_tim_follow_up = $winner['name'];
            }
            if ($hasTsFuCol && ($holderChanged || empty($locked->timestamp_fu))) {
                $locked->timestamp_fu = ! empty($winner['reacted_at_ms'])
                    ? Carbon::createFromTimestampMs((int) $winner['reacted_at_ms'], 'Asia/Makassar')
                    : now('Asia/Makassar');
            }

            $currStatus = strtoupper(trim((string) $locked->status));
            if (empty($currStatus) || in_array($currStatus, ['PENDING', 'BELUM DIINPUT', 'NEW'], true)) {
                $locked->status = 'ON PROGRESS';
            }
            $locked->save();

            $picDisplayName = $locked->nama_tim_follow_up ?: $winner['phone'];

            return [
                'success' => true,
                'claimed' => true,
                'message' => "Format keep berhasil diklaim oleh {$picDisplayName} (Baris ID {$locked->id})",
                'row' => $locked->id,
                'customer' => $locked->nomor_wa,
                'pic' => $winner['phone'],
                'pic_name' => $locked->nama_tim_follow_up,
                'status' => $locked->status,
            ];
        });
    }

    /**
     * Clear Reaction FU Bot Baileys / VPS (Batal Jempol & Promosi Antrean ke-2)
     */
    private function clearNomorFUByCustomerPhone(?string $customerPhone, ?string $nomorFU = null, ?string $messageId = null, mixed $id = null, ?string $salesName = null): array
    {
        if (! $customerPhone && ! $messageId && ! $id) {
            return ['success' => false, 'message' => 'Parameter pencarian (Nomor Customer, Message ID, atau ID Keep) kosong'];
        }

        $keep = $this->findTargetKeepForReaction($customerPhone, $messageId, $id);

        if (! $keep) {
            return ['success' => false, 'message' => 'Data format keep tidak ditemukan untuk dikosongkan.'];
        }

        $identity = $nomorFU ? $this->resolveReactorIdentity($nomorFU, $salesName) : null;
        $hasQueueColumn = \Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'reaction_queue');

        return \Illuminate\Support\Facades\DB::transaction(function () use (
            $keep,
            $nomorFU,
            $identity,
            $hasQueueColumn
        ): array {
            $locked = SosmedKeep::whereKey($keep->id)->lockForUpdate()->first() ?? $keep;

            $existingNormalizedFU = $this->normalizeFollowUpPhone($locked->nomor_fu ?: $locked->nomor_follow_up);
            $incomingNormalizedFU = $identity ? $this->normalizeFollowUpPhone($identity['phone']) : '';
            $incomingName = $identity['name'] ?? null;

            $isSameHolder = $existingNormalizedFU !== '' && $incomingNormalizedFU !== '' && (
                $existingNormalizedFU === $incomingNormalizedFU
                || (
                    ! empty($locked->nama_tim_follow_up)
                    && ! empty($incomingName)
                    && $this->isWhatsAppLidNumber($existingNormalizedFU)
                    && mb_strtolower(trim((string) $locked->nama_tim_follow_up)) === mb_strtolower(trim((string) $incomingName))
                )
            );

            $queue = $this->buildNormalizedReactionQueue($locked);
            $removedFromQueue = false;

            if ($incomingNormalizedFU !== '') {
                $idx = $this->findReactorIndexInQueue($queue, $incomingNormalizedFU, $incomingName);
                if ($idx !== null) {
                    array_splice($queue, $idx, 1);
                    $queue = array_values($queue);
                    $removedFromQueue = true;
                }
            } elseif ($existingNormalizedFU !== '') {
                // Jika pembatalan tanpa nomorFU eksplisit, hapus pemegang utama dari urutan 0
                $idx = $this->findReactorIndexInQueue($queue, $existingNormalizedFU, $locked->nama_tim_follow_up);
                if ($idx !== null) {
                    array_splice($queue, $idx, 1);
                    $queue = array_values($queue);
                    $removedFromQueue = true;
                }
            }

            if ($hasQueueColumn) {
                $locked->reaction_queue = $queue;
            }

            if ($this->isKeepProtectedFromReactionOverwrite($locked)) {
                $locked->save();

                return [
                    'success' => false,
                    'unclaimed' => false,
                    'protected' => true,
                    'row' => $locked->id,
                    'customer' => $locked->nomor_wa,
                    'message' => "PIC pada baris ID {$locked->id} tidak diubah karena status sudah {$locked->status} / ber-Report AR.",
                ];
            }

            // Jika pelaku yang mencabut reaksi bukan pemegang klaim utama (melainkan pengantre ke-2/3), cukup hapus dari antrean bila terdaftar
            if ($nomorFU && $existingNormalizedFU !== '' && ! $isSameHolder) {
                if (! $removedFromQueue) {
                    return [
                        'success' => false,
                        'message' => 'Anda tidak dapat membatalkan klaim follow-up milik sales lain.',
                    ];
                }

                $locked->save();
                $holder = $locked->nama_tim_follow_up ?: ($locked->nomor_fu ?: $existingNormalizedFU);
                $actorLabel = $incomingName ?: ($identity['phone'] ?? $nomorFU);

                return [
                    'success' => true,
                    'unclaimed' => false,
                    'removed_from_queue' => true,
                    'row' => $locked->id,
                    'customer' => $locked->nomor_wa,
                    'message' => "{$actorLabel} dihapus dari antrean; klaim tetap dipegang oleh {$holder}.",
                ];
            }

            $prevPIC = $locked->nama_tim_follow_up ?: ($locked->nomor_follow_up ?: $locked->nomor_fu);
            $nextCandidate = $queue[0] ?? null;

            if ($nextCandidate && ! empty($nextCandidate['phone'])) {
                $resolvedNext = $this->resolveReactorIdentity($nextCandidate['phone'], $nextCandidate['name'] ?? null);
                $nextPhone = $resolvedNext['phone'];
                $nextName = $resolvedNext['name'] ?: ($nextCandidate['name'] ?? null);

                $locked->nomor_fu = $nextPhone;
                $locked->nomor_follow_up = $nextPhone;
                $locked->nama_tim_follow_up = $nextName;
                if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'timestamp_fu')) {
                    $locked->timestamp_fu = ! empty($nextCandidate['reacted_at_ms'])
                        ? Carbon::createFromTimestampMs((int) $nextCandidate['reacted_at_ms'], 'Asia/Makassar')
                        : now('Asia/Makassar');
                }

                $currStatus = strtoupper(trim((string) $locked->status));
                if (empty($currStatus) || in_array($currStatus, ['PENDING', 'BELUM DIINPUT', 'NEW'], true)) {
                    $locked->status = 'ON PROGRESS';
                }

                // Perbarui data kandidat #1 yang sudah dipromosikan di antrean
                $queue[0]['phone'] = $nextPhone;
                $queue[0]['norm'] = $this->normalizeFollowUpPhone($nextPhone);
                $queue[0]['name'] = $nextName;
                if ($hasQueueColumn) {
                    $locked->reaction_queue = $queue;
                }
                $locked->save();

                $nextDisplay = $nextName ?: $nextPhone;

                return [
                    'success' => true,
                    'unclaimed' => true,
                    'promoted' => true,
                    'pic' => $nextPhone,
                    'pic_name' => $nextName,
                    'status' => $locked->status,
                    'message' => "Klaim {$prevPIC} dibatalkan; otomatis dialihkan ke {$nextDisplay} (Antrean #2) pada baris ID {$locked->id}.",
                    'row' => $locked->id,
                    'customer' => $locked->nomor_wa,
                ];
            }

            $locked->nomor_fu = null;
            $locked->nomor_follow_up = null;
            $locked->nama_tim_follow_up = null;
            if (\Illuminate\Support\Facades\Schema::hasColumn('sosmed_keeps', 'timestamp_fu')) {
                $locked->timestamp_fu = null;
            }

            if (strtoupper(trim((string) $locked->status)) === 'ON PROGRESS') {
                $locked->status = 'PENDING';
            }
            $locked->save();

            return [
                'success' => true,
                'unclaimed' => true,
                'promoted' => false,
                'message' => "Klaim follow up oleh {$prevPIC} pada baris ID {$locked->id} berhasil dibatalkan.",
                'row' => $locked->id,
                'customer' => $locked->nomor_wa,
            ];
        });
    }

    /**
     * Cek apakah baris Format Keep sudah terkunci (WIN/LOSE/DIHAPUS GRUP atau punya Report AR valid).
     */
    private function isKeepProtectedFromReactionOverwrite(SosmedKeep $keep): bool
    {
        if (SosmedKeep::hasValidReportAr($keep->report_ar)) {
            return true;
        }

        $status = strtoupper(trim((string) $keep->status));

        return in_array($status, array_merge(['WIN', 'LOSE', 'TAKE OUT'], SosmedKeep::DELETED_STATUSES), true);
    }

    /**
     * Normalisasi timestamp reaksi (epoch milidetik) dari sinyal WhatsApp / Baileys.
     */
    private function parseReactionTimestampMs(mixed $rawTs): int
    {
        $nowMs = now()->getTimestampMs();
        if (is_numeric($rawTs)) {
            $num = (int) $rawTs;
            if ($num > 1_000_000_000_000) {
                return $num;
            }
            if ($num > 1_000_000_000) {
                return $num * 1000;
            }
        }

        return $nowMs;
    }

    /**
     * Muat antrean reaksi dari SosmedKeep sekaligus seeding pemegang lama bila kolom reaction_queue belum terisi.
     *
     * @return array<int, array{phone: string, norm: string, name: ?string, emoji: string, reacted_at_ms: int}>
     */
    private function buildNormalizedReactionQueue(SosmedKeep $keep, ?int $incomingTsMs = null): array
    {
        $rawQueue = is_array($keep->reaction_queue) ? $keep->reaction_queue : [];
        $normalized = [];

        foreach ($rawQueue as $item) {
            if (! is_array($item)) {
                continue;
            }
            $phone = trim((string) ($item['phone'] ?? ''));
            $norm = $this->normalizeFollowUpPhone($item['norm'] ?? $phone);
            if ($phone === '' && $norm === '') {
                continue;
            }
            $normalized[] = [
                'phone' => $phone !== '' ? $phone : $norm,
                'norm' => $norm,
                'name' => ! empty($item['name']) ? (string) $item['name'] : null,
                'emoji' => (string) ($item['emoji'] ?? ''),
                'reacted_at_ms' => (int) ($item['reacted_at_ms'] ?? now()->getTimestampMs()),
            ];
        }

        $holderPhone = trim((string) ($keep->nomor_fu ?: $keep->nomor_follow_up));
        $holderNorm = $this->normalizeFollowUpPhone($holderPhone);
        if ($holderNorm !== '' && $this->findReactorIndexInQueue($normalized, $holderNorm, $keep->nama_tim_follow_up) === null) {
            $baseTs = $keep->updated_at ? $keep->updated_at->getTimestampMs() : now()->getTimestampMs();
            $seedTs = $incomingTsMs !== null ? min($baseTs, $incomingTsMs - 1) : $baseTs;
            array_unshift($normalized, [
                'phone' => $holderPhone !== '' ? $holderPhone : $holderNorm,
                'norm' => $holderNorm,
                'name' => $keep->nama_tim_follow_up ? trim((string) $keep->nama_tim_follow_up) : null,
                'emoji' => '',
                'reacted_at_ms' => $seedTs,
            ]);
        }

        return $normalized;
    }

    /**
     * Cari indeks pelaku reaksi di dalam antrean berdasarkan nomor ternormalisasi (atau fallback nama LID).
     *
     * @param  array<int, array<string, mixed>>  $queue
     */
    private function findReactorIndexInQueue(array $queue, string $targetNorm, ?string $targetName = null): ?int
    {
        foreach ($queue as $idx => $entry) {
            $entryNorm = (string) ($entry['norm'] ?? '');
            if ($targetNorm !== '' && $entryNorm === $targetNorm) {
                return $idx;
            }

            if (
                $targetName !== null
                && trim($targetName) !== ''
                && ! empty($entry['name'])
                && ($this->isWhatsAppLidNumber($entryNorm) || $this->isWhatsAppLidNumber($targetNorm))
                && mb_strtolower(trim((string) $entry['name'])) === mb_strtolower(trim($targetName))
            ) {
                return $idx;
            }
        }

        return null;
    }

    /**
     * Hapus Baris Keep (Kompatibel dengan aksi Hapus di Google Spreadsheet)
     */
    private function deleteKeep(?string $customerPhone, mixed $id = null): array
    {
        $query = SosmedKeep::query();

        if ($id) {
            $keep = $query->find($id);
        } elseif ($customerPhone) {
            $cleanPhone = preg_replace('/\D/', '', (string) $customerPhone);
            $last9 = substr($cleanPhone, -9);
            $keep = $query->where(function ($q) use ($cleanPhone, $last9) {
                $q->where('nomor_wa', $cleanPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            })->latest('id')->first();
        } else {
            return ['success' => false, 'message' => 'Parameter ID atau nomorWA kosong'];
        }

        if (! $keep) {
            return ['success' => false, 'message' => 'Data keep tidak ditemukan'];
        }

        $rowId = $keep->id;
        $keep->delete();

        return [
            'success' => true,
            'message' => "Data keep ID {$rowId} berhasil dihapus dari database SQL.",
            'deletedId' => $rowId,
        ];
    }

    /**
     * Tandai baris Format Keep yang ditarik/dihapus dari grup WhatsApp agar mendapat label hapus & dikecualikan dari KPI.
     */
    private function markKeepDeletedInGroup(?string $messageId, ?string $customerPhone = null, ?string $groupId = null): array
    {
        $cleanMessageId = trim((string) $messageId);
        $cleanPhone = preg_replace('/\D/', '', (string) $customerPhone);
        $cleanGroupId = trim((string) $groupId);

        $keep = null;
        if ($cleanMessageId !== '') {
            $keep = SosmedKeep::where('message_id', $cleanMessageId)->first();
        }

        if (! $keep && $cleanPhone !== '') {
            $last9 = substr($cleanPhone, -9);
            $fallbackQuery = SosmedKeep::where(function ($q) {
                $q->whereNull('message_id')->orWhere('message_id', '');
            })->where(function ($q) use ($cleanPhone, $last9) {
                $q->where('nomor_wa', $cleanPhone)
                    ->orWhere('nomor_wa', 'like', "%{$last9}");
            });

            if ($cleanGroupId !== '') {
                $fallbackQuery->where('grup_id', $cleanGroupId);
            }

            $keep = $fallbackQuery->latest('id')->first();
        }

        if (! $keep) {
            return [
                'success' => false,
                'found' => false,
                'message' => 'Data format keep tidak ditemukan (bukan pesan keep atau sudah tidak ada).',
            ];
        }

        $currentStatus = strtoupper(trim((string) $keep->status));
        if (in_array($currentStatus, ['DIHAPUS GRUP', 'HAPUS GRUP', 'DELETED_IN_GROUP', 'HAPUS'], true)) {
            return [
                'success' => true,
                'already_marked' => true,
                'row' => $keep->id,
                'customer' => $keep->nomor_wa,
                'status' => $keep->status,
                'message' => "Format keep ID {$keep->id} sudah berlabel dihapus dari grup.",
            ];
        }

        $keep->status = 'DIHAPUS GRUP';
        $keep->save();

        return [
            'success' => true,
            'marked_deleted_in_group' => true,
            'row' => $keep->id,
            'customer' => $keep->nomor_wa,
            'status' => $keep->status,
            'message' => "Format keep ID {$keep->id} ditandai dihapus dari grup WhatsApp (dikecualikan dari KPI).",
        ];
    }

    /**
     * Parser Pesan Keep dari Format WhatsApp
     */
    public function parseKeep(string $text): array
    {
        return $this->fonnteService->parseKeep($text);
    }

    /**
     * Kirim Balasan WhatsApp via Fonnte API
     */
    private function kirimWA(string $target, string $pesan, bool $isGroup = false): void
    {
        $this->fonnteService->sendMessage($target, $pesan, $isGroup);
    }
}
