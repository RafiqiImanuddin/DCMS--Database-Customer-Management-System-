<?php

namespace App\Http\Controllers;

use App\Models\BroadcastBatch;
use App\Models\BroadcastMedia;
use App\Models\BroadcastReport;
use App\Models\BroadcastTemplate;
use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Models\Setting;
use App\Services\BroadcastService;
use App\Services\FastXlsxWriter;
use App\Services\GadgetmartTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BroadcastReportController extends Controller
{
    public function index(Request $request, BroadcastService $broadcastService): View
    {
        abort_unless($request->user()?->canAccessFeature('broadcasts'), 403, 'Akses terbatas: Fitur Laporan Broadcast tidak diaktifkan untuk akun Anda.');
        $userId = $request->user()->id;
        $canViewAllBroadcasts = (bool) $request->user()->isManager();
        $tab = $request->query('tab', 'batches');

        // Query Batches
        $batchesQuery = BroadcastBatch::query()->with('user:id,name,kode_sosmed_norm');
        if (!$canViewAllBroadcasts) {
            $batchesQuery->where('user_id', $userId);
        }

        if ($search = trim((string) $request->input('search'))) {
            $batchesQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        if (($status = $request->string('status')->toString()) && in_array($status, ['completed', 'failed', 'processing', 'paused', 'partially_failed'], true)) {
            $batchesQuery->where('status', $status);
        }

        $batches = $batchesQuery->latest('sent_at')->paginate(15)->withQueryString();

        // Individual messages (for "Semua Pesan" tab)
        $reportsQuery = BroadcastReport::query()
            ->with(['prediction', 'user', 'batch']);
        if (!$canViewAllBroadcasts) {
            $reportsQuery->where('user_id', $userId);
        }

        if (($repStatus = $request->string('status')->toString()) && in_array($repStatus, ['sent', 'failed', 'logged', 'queued'], true)) {
            $reportsQuery->where('status', $repStatus);
        }

        if ($search) {
            $reportsQuery->where(function ($q) use ($search) {
                $q->where('customer_vendor_code', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $reports = $reportsQuery->latest()->paginate(20)->withQueryString();

        // KPI Summary
        $batchesCountQuery = BroadcastBatch::query();
        if (!$canViewAllBroadcasts) {
            $batchesCountQuery->where('user_id', $userId);
        }
        $totalBatches = (clone $batchesCountQuery)->count();
        $totalRecipients = (int) (clone $batchesCountQuery)->sum('total_recipients');
        $totalSent = (int) (clone $batchesCountQuery)->sum('total_sent');
        $avgDeliveryRate = $totalRecipients > 0 ? round(($totalSent / $totalRecipients) * 100, 1) : 0;

        $templates = BroadcastTemplate::orderBy('id')->get();

        $safetySettings = [
            'delay_min' => (int) Setting::get('broadcast_delay_min', '5'),
            'delay_max' => (int) Setting::get('broadcast_delay_max', '15'),
            'batch_size' => (int) Setting::get('broadcast_batch_size', '20'),
            'batch_cooldown' => (int) Setting::get('broadcast_batch_cooldown', '30'),
            'spintax_enabled' => Setting::get('broadcast_spintax_enabled', '1') === '1',
            'daily_limit' => (int) Setting::get('broadcast_daily_limit', '20'),
        ];

        $cycleInfo = $broadcastService->getCycleInfo($request->user());
        $deviceMap = \Illuminate\Support\Facades\Schema::hasTable('broadcast_devices')
            ? \App\Models\BroadcastDevice::all()->keyBy('id')->all()
            : [];

        $totalResponded = 0;
        $totalWin = 0;
        $totalCrmTracked = 0;
        $totalDelivered = 0;
        $totalRead = 0;
        $batchConversionMetrics = [];
        $hasReportReadCols = \Illuminate\Support\Facades\Schema::hasColumn('broadcast_reports', 'delivery_status');

        if ($hasReportReadCols) {
            $reportScope = BroadcastReport::query()->where('status', 'sent');
            if (! $canViewAllBroadcasts) {
                $reportScope->where('user_id', $userId);
            }

            $deliveryAgg = (clone $reportScope)
                ->selectRaw("
                    SUM(CASE WHEN delivery_status IN ('delivered', 'read') OR delivered_at IS NOT NULL OR read_at IS NOT NULL THEN 1 ELSE 0 END) as delivered_count,
                    SUM(CASE WHEN delivery_status = 'read' OR read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count
                ")
                ->first();

            $totalDelivered = (int) ($deliveryAgg->delivered_count ?? 0);
            $totalRead = (int) ($deliveryAgg->read_count ?? 0);

            $visibleBatchIds = $batches->pluck('id')->filter()->values()->all();
            if (! empty($visibleBatchIds)) {
                $perBatchDelivery = BroadcastReport::query()
                    ->whereIn('broadcast_batch_id', $visibleBatchIds)
                    ->where('status', 'sent')
                    ->selectRaw("
                        broadcast_batch_id,
                        SUM(CASE WHEN delivery_status IN ('delivered', 'read') OR delivered_at IS NOT NULL OR read_at IS NOT NULL THEN 1 ELSE 0 END) as delivered_count,
                        SUM(CASE WHEN delivery_status = 'read' OR read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count
                    ")
                    ->groupBy('broadcast_batch_id')
                    ->get();

                foreach ($perBatchDelivery as $dRow) {
                    $batchConversionMetrics[(int) $dRow->broadcast_batch_id] = [
                        'crm_total' => 0,
                        'delivered' => (int) $dRow->delivered_count,
                        'read' => (int) $dRow->read_count,
                        'responded' => 0,
                        'win' => 0,
                    ];
                }
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('crm_follow_ups')) {
            $crmBase = \App\Models\CrmFollowUp::query();
            if (! $canViewAllBroadcasts) {
                $crmBase->visibleTo($request->user());
            }

            $crmAgg = (clone $crmBase)
                ->selectRaw("
                    COUNT(*) as total_crm,
                    SUM(CASE WHEN UPPER(status) = 'RESPONDED' OR last_reply_at IS NOT NULL OR (last_reply_snippet IS NOT NULL AND last_reply_snippet != '') THEN 1 ELSE 0 END) as responded_count,
                    SUM(CASE WHEN UPPER(status) = 'WIN' THEN 1 ELSE 0 END) as win_count
                ")
                ->first();

            $totalCrmTracked = (int) ($crmAgg->total_crm ?? 0);
            $totalResponded = (int) ($crmAgg->responded_count ?? 0);
            $totalWin = (int) ($crmAgg->win_count ?? 0);

            $visibleBatchIds = $batches->pluck('id')->filter()->values()->all();
            if (! empty($visibleBatchIds)) {
                $perBatchRows = \App\Models\CrmFollowUp::query()
                    ->whereIn('broadcast_batch_id', $visibleBatchIds)
                    ->selectRaw("
                        broadcast_batch_id,
                        COUNT(*) as crm_total,
                        SUM(CASE WHEN UPPER(status) = 'RESPONDED' OR last_reply_at IS NOT NULL OR (last_reply_snippet IS NOT NULL AND last_reply_snippet != '') THEN 1 ELSE 0 END) as responded_count,
                        SUM(CASE WHEN UPPER(status) = 'WIN' THEN 1 ELSE 0 END) as win_count
                    ")
                    ->groupBy('broadcast_batch_id')
                    ->get();

                foreach ($perBatchRows as $row) {
                    $bId = (int) $row->broadcast_batch_id;
                    $existing = $batchConversionMetrics[$bId] ?? ['crm_total' => 0, 'delivered' => 0, 'read' => 0, 'responded' => 0, 'win' => 0];
                    $existing['crm_total'] = (int) $row->crm_total;
                    $existing['responded'] = (int) $row->responded_count;
                    $existing['win'] = (int) $row->win_count;
                    if ($existing['read'] < $existing['responded']) {
                        $existing['read'] = $existing['responded'];
                    }
                    $batchConversionMetrics[$bId] = $existing;
                }
            }
        }

        if ($totalRead < $totalResponded) {
            $totalRead = $totalResponded;
        }

        $conversionDenominator = $totalSent > 0 ? $totalSent : $totalCrmTracked;
        $readTotalDenom = $totalRecipients > 0 ? $totalRecipients : $conversionDenominator;
        $readFromTotalRate = $readTotalDenom > 0 ? round(($totalRead / $readTotalDenom) * 100, 1) : 0;
        $readFromSentRate = $conversionDenominator > 0 ? round(($totalRead / $conversionDenominator) * 100, 1) : 0;
        $responseRate = $conversionDenominator > 0 ? round(($totalResponded / $conversionDenominator) * 100, 1) : 0;
        $conversionRate = $conversionDenominator > 0 ? round(($totalWin / $conversionDenominator) * 100, 1) : 0;

        return view('broadcasts.index', [
            'tab' => $tab,
            'batches' => $batches,
            'reports' => $reports,
            'templates' => $templates,
            'totalBatches' => $totalBatches,
            'totalRecipients' => $totalRecipients,
            'totalSent' => $totalSent,
            'totalDelivered' => $totalDelivered,
            'totalRead' => $totalRead,
            'avgDeliveryRate' => $avgDeliveryRate,
            'readFromTotalRate' => $readFromTotalRate,
            'readFromSentRate' => $readFromSentRate,
            'totalResponded' => $totalResponded,
            'totalWin' => $totalWin,
            'responseRate' => $responseRate,
            'conversionRate' => $conversionRate,
            'batchConversionMetrics' => $batchConversionMetrics,
            'safetySettings' => $safetySettings,
            'cycleInfo' => $cycleInfo,
            'todaySentCount' => $cycleInfo['sent_count'],
            'broadcastDeviceMap' => $deviceMap,
        ]);
    }

    public function showBatch(Request $request, $batch = null): View|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        if ($batch === null || $batch === '') {
            if ($request->wantsJson() || $request->ajax() || $request->query('format') === 'json') {
                return response()->json(['success' => false, 'message' => 'Data campaign tidak ditemukan.'], 404);
            }

            return redirect()->to(\App\Support\RouteCipher::url('broadcasts.index'))
                ->with('info', 'Silakan pilih campaign batch dari daftar Manage Broadcast.');
        }

        $batchModel = $batch instanceof BroadcastBatch ? $batch : BroadcastBatch::find($batch);

        if (!$batchModel) {
            if ($request->wantsJson() || $request->ajax() || $request->query('format') === 'json') {
                return response()->json(['success' => false, 'message' => 'Data campaign tidak ditemukan.'], 404);
            }
            abort(404, 'Data campaign tidak ditemukan.');
        }

        if (!$request->user()->isManager() && (int) $batchModel->user_id !== (int) $request->user()->id) {
            if ($request->wantsJson() || $request->ajax() || $request->query('format') === 'json') {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki hak akses ke data campaign ini.'], 403);
            }
            abort(403);
        }

        $reportsQuery = $batchModel->reports()->with(['prediction', 'user']);
        if (($status = $request->string('status')->toString()) && in_array($status, ['sent', 'failed', 'logged', 'queued'], true)) {
            $reportsQuery->where('status', $status);
        }

        $deviceMap = \Illuminate\Support\Facades\Schema::hasTable('broadcast_devices')
            ? \App\Models\BroadcastDevice::all()->keyBy('id')->all()
            : [];

        $batchResponded = 0;
        $batchWin = 0;
        $batchDelivered = 0;
        $batchRead = 0;
        $batchResponseRate = 0.0;
        $batchConversionRate = 0.0;

        if (\Illuminate\Support\Facades\Schema::hasColumn('broadcast_reports', 'delivery_status')) {
            $batchDeliveryAgg = $batchModel->reports()
                ->where('status', 'sent')
                ->selectRaw("
                    SUM(CASE WHEN delivery_status IN ('delivered', 'read') OR delivered_at IS NOT NULL OR read_at IS NOT NULL THEN 1 ELSE 0 END) as delivered_count,
                    SUM(CASE WHEN delivery_status = 'read' OR read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count
                ")
                ->first();
            $batchDelivered = (int) ($batchDeliveryAgg->delivered_count ?? 0);
            $batchRead = (int) ($batchDeliveryAgg->read_count ?? 0);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('crm_follow_ups')) {
            $batchAgg = \App\Models\CrmFollowUp::query()
                ->where('broadcast_batch_id', $batchModel->id)
                ->selectRaw("
                    COUNT(*) as crm_total,
                    SUM(CASE WHEN UPPER(status) = 'RESPONDED' OR last_reply_at IS NOT NULL OR (last_reply_snippet IS NOT NULL AND last_reply_snippet != '') THEN 1 ELSE 0 END) as responded_count,
                    SUM(CASE WHEN UPPER(status) = 'WIN' THEN 1 ELSE 0 END) as win_count
                ")
                ->first();
            $batchResponded = (int) ($batchAgg->responded_count ?? 0);
            $batchWin = (int) ($batchAgg->win_count ?? 0);
            $denom = (int) $batchModel->total_sent > 0 ? (int) $batchModel->total_sent : (int) ($batchAgg->crm_total ?? 0);
            $batchResponseRate = $denom > 0 ? round(($batchResponded / $denom) * 100, 1) : 0.0;
            $batchConversionRate = $denom > 0 ? round(($batchWin / $denom) * 100, 1) : 0.0;
        }

        if ($batchRead < $batchResponded) {
            $batchRead = $batchResponded;
        }

        $totalTargetDenom = (int) $batchModel->total_recipients > 0 ? (int) $batchModel->total_recipients : (int) $batchModel->total_sent;
        $sentDenom = (int) $batchModel->total_sent > 0 ? (int) $batchModel->total_sent : $totalTargetDenom;
        $batchReadFromTotalRate = $totalTargetDenom > 0 ? round(($batchRead / $totalTargetDenom) * 100, 1) : 0.0;
        $batchReadFromSentRate = $sentDenom > 0 ? round(($batchRead / $sentDenom) * 100, 1) : 0.0;

        if ($request->wantsJson() || $request->ajax() || $request->query('format') === 'json') {
            $reports = $reportsQuery->latest()->get();
            return response()->json([
                'success' => true,
                'batch' => [
                    'id' => $batchModel->id,
                    'title' => $batchModel->title,
                    'status' => $batchModel->status,
                    'message' => $batchModel->message,
                    'image_url' => $batchModel->image_url,
                    'total_recipients' => (int) $batchModel->total_recipients,
                    'total_sent' => (int) $batchModel->total_sent,
                    'total_failed' => (int) $batchModel->total_failed,
                    'delivered_count' => $batchDelivered,
                    'read_count' => $batchRead,
                    'delivery_rate' => (float) $batchModel->delivery_rate,
                    'read_from_total_rate' => $batchReadFromTotalRate,
                    'read_from_sent_rate' => $batchReadFromSentRate,
                    'responded_count' => $batchResponded,
                    'response_rate' => $batchResponseRate,
                    'win_count' => $batchWin,
                    'conversion_rate' => $batchConversionRate,
                    'sent_at' => $batchModel->sent_at?->format('D, d M Y H:i') . ' WIB',
                    'sent_at_date' => $batchModel->sent_at?->format('d M Y, H:i') ?: '-',
                    'created_at' => $batchModel->created_at?->format('d M Y H:i'),
                ],
                'download_url' => route('broadcasts.batches.download', $batchModel),
                'full_url' => route('broadcasts.batches.show', $batchModel),
                'reports' => $reports->map(function ($r) use ($deviceMap) {
                    $sender = $r->resolveSenderInfo($deviceMap);
                    $dStatus = $r->status === 'failed'
                        ? 'failed'
                        : strtolower((string) ($r->delivery_status ?? 'sent'));
                    $dLabel = match ($dStatus) {
                        'read' => 'Dibaca (✓✓)',
                        'delivered' => 'Tersampaikan (✓✓)',
                        'failed' => 'Gagal',
                        default => $r->status === 'sent' ? 'Terkirim (✓)' : ucfirst($r->status),
                    };

                    return [
                        'id' => $r->id,
                        'customer_vendor_code' => $r->customer_vendor_code ?: '-',
                        'customer_name' => $r->prediction?->customer_vendor_name ?: ($r->customer_vendor_code ?: '-'),
                        'phone_number' => \App\Support\DataMasker::maskPhone($r->phone_number) ?: ($r->phone_number ?: '-'),
                        'sender_label' => $sender['label'],
                        'sender_phone' => $sender['phone'],
                        'sender_display' => $sender['display'],
                        'status' => $r->status,
                        'delivery_status' => $dStatus,
                        'status_label' => $dLabel,
                        'read_at' => $r->read_at?->timezone('Asia/Makassar')->format('d M Y H:i'),
                        'provider_response' => $r->provider_response,
                        'sent_at' => $r->sent_at?->format('d M Y H:i') ?: '-',
                        'message' => $r->message,
                    ];
                }),
            ]);
        }

        $reports = $reportsQuery->latest()->paginate(25)->withQueryString();

        return view('broadcasts.show', [
            'batch' => $batchModel,
            'reports' => $reports,
            'broadcastDeviceMap' => $deviceMap,
            'batchMetrics' => [
                'delivered' => $batchDelivered,
                'read' => $batchRead,
                'read_from_total_rate' => $batchReadFromTotalRate,
                'read_from_sent_rate' => $batchReadFromSentRate,
                'responded' => $batchResponded,
                'response_rate' => $batchResponseRate,
                'win' => $batchWin,
                'conversion_rate' => $batchConversionRate,
            ],
        ]);
    }

    public function downloadBatch(Request $request, $batch): BinaryFileResponse
    {
        $batchModel = $batch instanceof BroadcastBatch ? $batch : BroadcastBatch::findOrFail($batch);

        if (!$request->user()->isManager() && (int) $batchModel->user_id !== (int) $request->user()->id) {
            abort(404);
        }

        $deviceMap = \Illuminate\Support\Facades\Schema::hasTable('broadcast_devices')
            ? \App\Models\BroadcastDevice::all()->keyBy('id')->all()
            : [];

        $query = $batchModel->reports()->with(['user', 'batch'])->latest();
        $filename = 'laporan-batch-'.Str::slug($batchModel->title).'-'.now()->format('Y-m-d').'.xlsx';
        $headers = ['Kode Pelanggan', 'No HP Penerima', 'Pengirim', 'Channel', 'Status', 'Pesan', 'Lampiran Gambar', 'Waktu'];

        $rowsGenerator = function () use ($query, $deviceMap) {
            foreach ($query->cursor() as $report) {
                $sender = $report->resolveSenderInfo($deviceMap);
                yield [
                    $report->customer_vendor_code,
                    $report->phone_number,
                    $sender['display'],
                    $report->channel,
                    $report->status,
                    $report->message,
                    $report->image_url ?? '-',
                    $report->sent_at?->format('d-m-Y H:i:s') ?? '-',
                ];
            }
        };

        return FastXlsxWriter::download($filename, $headers, $rowsGenerator());
    }

    public function destroyBatch(Request $request, $batch): RedirectResponse
    {
        $batchModel = $batch instanceof BroadcastBatch ? $batch : BroadcastBatch::findOrFail($batch);

        if (!$request->user()->isManager() && (int) $batchModel->user_id !== (int) $request->user()->id) {
            abort(404);
        }

        $title = $batchModel->title;
        $batchModel->reports()->delete();
        $batchModel->delete();

        return redirect()->route('broadcasts.index')->with(
            'success',
            'Batch broadcast "'.$title.'" beserta seluruh laporannya berhasil dihapus.'
        );
    }

    public function store(Request $request, RepeatOrderPrediction $prediction, BroadcastService $service): RedirectResponse
    {
        abort_unless($prediction->isAccessibleBy($request->user()), 403, 'Akses ditolak: Customer ini bukan milik kode admin sosmed Anda.');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2500'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'gateway_target' => $this->gatewayTargetRules(),
        ]);

        $gatewayTarget = $validated['gateway_target'] ?? 'broadcast';
        $this->ensureGatewayTargetAuthorized($request, $gatewayTarget);

        $cycleInfo = $service->getCycleInfo($request->user(), $gatewayTarget);
        if ($cycleInfo['remaining_quota'] < 1) {
            $resetNotice = $cycleInfo['reset_at']
                ? ' Kuota akan direset otomatis pada '.$cycleInfo['reset_time_formatted'].' (sisa '.$cycleInfo['remaining_text'].').'
                : ' Kuota broadcast 1x24 jam telah habis.';
            $scopeText = ($cycleInfo['device_count'] ?? 1) > 1
                ? " ({$cycleInfo['daily_limit']} pesan untuk {$cycleInfo['device_count']} nomor aktif @ {$cycleInfo['per_device_limit']}/nomor)"
                : " ({$cycleInfo['daily_limit']} pesan / 1x24 jam)";

            return redirect()->back()->with(
                'error',
                'Batas kuota broadcast'.$scopeText.' telah tercapai.'.$resetNotice
            );
        }

        $imageUrl = $this->resolveImageUrl($request, $validated['image_url'] ?? null);
        $title = trim((string) ($request->input('title') ?: '')) ?: ('Broadcast - '.($prediction->customer_vendor_name ?: $prediction->customer_vendor_code ?: now()->format('d M Y H:i')));

        $batch = BroadcastBatch::create([
            'user_id' => $request->user()->id,
            'title' => $title,
            'message' => $validated['message'],
            'image_url' => $imageUrl,
            'total_recipients' => 1,
            'total_sent' => 0,
            'total_failed' => 0,
            'delivery_rate' => 0,
            'status' => 'processing',
            'sent_at' => now(),
        ]);

        $report = $service->send($prediction, $validated['message'], $request->user()->id, $imageUrl, $batch->id, $gatewayTarget);
        $isSent = $report->status === 'sent';

        $batch->update([
            'total_sent' => $isSent ? 1 : 0,
            'total_failed' => $isSent ? 0 : 1,
            'delivery_rate' => $isSent ? 100 : 0,
            'status' => $isSent ? 'completed' : 'failed',
        ]);

        LeadCustomer::where('repeat_order_prediction_id', $prediction->id)->delete();

        return redirect()->route('broadcasts.index')->with(
            'success',
            'Pesan broadcast "'.$title.'" ditambahkan dengan status '.$report->status.'.',
        );
    }

    public function bulkStore(Request $request, BroadcastService $service): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'prediction_ids' => ['required', 'array', 'min:1'],
            'prediction_ids.*' => ['integer', 'distinct', 'exists:repeat_order_predictions,id'],
            'message' => ['required', 'string', 'max:2500'],
            'message_variants' => ['nullable', 'array', 'max:5'],
            'message_variants.*' => ['nullable', 'string', 'max:2500'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
            'image_url' => ['nullable', 'string', 'max:1000'],
            'gateway_target' => $this->gatewayTargetRules(),
        ]);
        $gatewayTarget = $validated['gateway_target'] ?? 'broadcast';
        $this->ensureGatewayTargetAuthorized($request, $gatewayTarget);

        $imageUrl = $this->resolveImageUrl($request, $validated['image_url'] ?? null);
        $title = trim((string) ($request->input('title') ?: '')) ?: ('Broadcast - '.now()->format('d M Y H:i'));

        $predictions = RepeatOrderPrediction::whereIn('id', $validated['prediction_ids'])->get();

        $cycleInfo = $service->getCycleInfo($request->user(), $gatewayTarget);
        $targetCount = count($predictions);

        if ($cycleInfo['remaining_quota'] < 1) {
            $resetNotice = $cycleInfo['reset_at']
                ? ' Kuota akan direset otomatis pada '.$cycleInfo['reset_time_formatted'].' (sisa '.$cycleInfo['remaining_text'].').'
                : ' Kuota 1x24 jam telah habis.';
            $scopeText = ($cycleInfo['device_count'] ?? 1) > 1
                ? " ({$cycleInfo['daily_limit']} pesan untuk {$cycleInfo['device_count']} nomor aktif @ {$cycleInfo['per_device_limit']}/nomor)"
                : " ({$cycleInfo['daily_limit']} pesan / 1x24 jam)";

            return redirect()->back()->with(
                'error',
                'Batas kuota broadcast'.$scopeText.' telah tercapai.'.$resetNotice
            );
        }

        if ($targetCount > $cycleInfo['remaining_quota']) {
            $resetNotice = $cycleInfo['reset_at']
                ? ' Kuota akan direset pada '.$cycleInfo['reset_time_formatted'].'.'
                : '';

            return redirect()->back()->with(
                'error',
                "Target penerima ({$targetCount} kontak) melebihi sisa kuota broadcast ({$cycleInfo['remaining_quota']} dari total {$cycleInfo['daily_limit']} per 24 jam, maks {$cycleInfo['per_device_limit']}/nomor). Silakan sesuaikan jumlah target atau tambah/aktifkan nomor WA pengirim lain.{$resetNotice}"
            );
        }

        $variants = $this->extractCleanMessageVariants($validated['message_variants'] ?? []);

        $batch = BroadcastBatch::create([
            'user_id' => $request->user()->id,
            'title' => $title,
            'message' => $validated['message'],
            'message_variants' => $variants ?: null,
            'image_url' => $imageUrl,
            'total_recipients' => count($predictions),
            'total_sent' => 0,
            'total_failed' => 0,
            'delivery_rate' => 0,
            'status' => 'processing',
            'sent_at' => now(),
        ]);

        @set_time_limit(0);

        $delayMin = (int) Setting::get('broadcast_delay_min', '5');
        $delayMax = (int) Setting::get('broadcast_delay_max', '15');
        $batchSize = (int) Setting::get('broadcast_batch_size', '20');
        $batchCooldown = (int) Setting::get('broadcast_batch_cooldown', '30');

        if ($delayMin < 1) $delayMin = 1;
        if ($delayMax < $delayMin) $delayMax = $delayMin;

        $sentCount = 0;
        $failedCount = 0;
        $processedInBatch = 0;
        $totalItems = count($predictions);

        foreach ($predictions as $index => $prediction) {
            $variant = $batch->pickMessageVariant((int) $index);
            $report = $service->send($prediction, $variant['message'], $request->user()->id, $imageUrl, $batch->id, $gatewayTarget, (int) $index);
            if ($report->status === 'sent') {
                $sentCount++;
            } else {
                $failedCount++;
            }

            $processedInBatch++;

            // Proteksi Anti-Banned & Anti-Suspend: Jeda acak antar pesan dan jeda batch
            if ($index < $totalItems - 1) {
                if ($batchSize > 0 && $processedInBatch >= $batchSize && $batchCooldown > 0) {
                    $processedInBatch = 0;
                    if (! app()->runningUnitTests()) {
                        sleep($batchCooldown);
                    }
                } else {
                    $jitter = rand($delayMin, $delayMax);
                    if (! app()->runningUnitTests()) {
                        sleep($jitter);
                    }
                }
            }
        }

        $total = count($predictions);
        $deliveryRate = $total > 0 ? round(($sentCount / $total) * 100, 1) : 0;
        $batchStatus = ($failedCount === 0) ? 'completed' : (($sentCount === 0) ? 'failed' : 'completed');

        $batch->update([
            'total_sent' => $sentCount,
            'total_failed' => $failedCount,
            'delivery_rate' => $deliveryRate,
            'status' => $batchStatus,
        ]);

        LeadCustomer::whereIn('repeat_order_prediction_id', $validated['prediction_ids'])->delete();

        $redirectRoute = $request->input('redirect_to', 'predictions.index');
        $validRoutes = ['leads.index', 'predictions.index', 'broadcasts.index'];
        if (! in_array($redirectRoute, $validRoutes, true)) {
            $redirectRoute = 'predictions.index';
        }

        $successMessage = $redirectRoute === 'leads.index'
            ? count($predictions).' pelanggan berhasil dibroadcast, dihapus dari list Leads, dan tersimpan di Laporan Broadcast.'
            : count($predictions).' pelanggan ditambahkan ke antrean/laporan broadcast.'.($imageUrl ? ' (dengan lampiran gambar)' : '');

        return redirect()->route($redirectRoute)->with('success', $successMessage);
    }

    /**
     * Inisialisasi Batch Broadcast untuk Progress Bar Real-Time
     */
    public function initBatch(Request $request, BroadcastService $service): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'prediction_ids' => ['required', 'array', 'min:1'],
            'prediction_ids.*' => ['integer', 'distinct', 'exists:repeat_order_predictions,id'],
            'message' => ['required', 'string', 'max:2500'],
            'message_variants' => ['nullable', 'array', 'max:5'],
            'message_variants.*' => ['nullable', 'string', 'max:2500'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
            'image_url' => ['nullable', 'string', 'max:1000'],
            'gateway_target' => $this->gatewayTargetRules(),
            'redirect_to' => ['nullable', 'string', 'max:60'],
        ]);

        $requestedIds = array_values(array_map('intval', $validated['prediction_ids']));
        $predictionsById = RepeatOrderPrediction::query()
            ->visibleTo($request->user())
            ->whereIn('id', $requestedIds)
            ->get()
            ->keyBy('id');
        $predictions = collect($requestedIds)
            ->map(fn (int $id) => $predictionsById->get($id))
            ->filter()
            ->values();
        $targetCount = $predictions->count();

        if ($targetCount === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data kontak penerima yang dipilih.',
            ], 422);
        }

        $gatewayTarget = $validated['gateway_target'] ?? 'broadcast';
        $this->ensureGatewayTargetAuthorized($request, $gatewayTarget);

        if ($quotaError = $this->validateDailyQuota($service, $targetCount, $request->user(), $gatewayTarget)) {
            return $quotaError;
        }

        $imageUrl = $this->resolveImageUrl($request, $validated['image_url'] ?? null);
        $title = trim((string) ($request->input('title') ?: '')) ?: ('Broadcast - '.now()->format('d M Y H:i'));
        $redirectTo = $validated['redirect_to'] ?? null;

        $variants = $this->extractCleanMessageVariants($validated['message_variants'] ?? []);

        $batch = BroadcastBatch::create([
            'user_id' => $request->user()->id,
            'title' => $title,
            'message' => $validated['message'],
            'message_variants' => $variants ?: null,
            'image_url' => $imageUrl,
            'target_prediction_ids' => $predictions->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            'gateway_target' => $gatewayTarget,
            'redirect_to' => $redirectTo,
            'total_recipients' => $targetCount,
            'total_sent' => 0,
            'total_failed' => 0,
            'delivery_rate' => 0,
            'status' => 'processing',
            'sent_at' => now(),
        ]);

        return response()->json(array_merge([
            'success' => true,
            'batch_id' => $batch->id,
            'batch_title' => $batch->title,
            'gateway_target' => $gatewayTarget,
            'redirect_to' => $redirectTo,
            'variants_count' => 1 + count($variants),
            'total' => $targetCount,
            'image_url' => $imageUrl,
        ], $this->buildBatchLoopPayload($predictions)));
    }

    /**
     * Ambil Sisa Target & Status Batch yang Belum Selesai / Dijeda untuk Dilanjutkan.
     */
    public function resumeBatchData(Request $request, BroadcastBatch $batch, BroadcastService $service): JsonResponse
    {
        if ($forbidden = $this->authorizeBatchAccess($request, $batch)) {
            return $forbidden;
        }

        if (! $batch->isResumable()) {
            return response()->json([
                'success' => false,
                'message' => 'Batch ini sudah selesai diproses dan tidak memiliki sisa penerima.',
            ], 422);
        }

        $processedIds = $batch->reports()
            ->whereNotNull('repeat_order_prediction_id')
            ->pluck('repeat_order_prediction_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $remainingIds = $batch->getRemainingPredictionIds();

        // Fallback untuk batch lama sebelum kolom target_prediction_ids tersedia
        if (empty($remainingIds)) {
            if ($request->filled('prediction_ids')) {
                $validated = $request->validate([
                    'prediction_ids' => ['required', 'array', 'min:1'],
                    'prediction_ids.*' => ['integer', 'distinct', 'exists:repeat_order_predictions,id'],
                ]);
                $selectedIds = array_values(array_diff(array_map('intval', $validated['prediction_ids']), $processedIds));
                if (empty($selectedIds)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Semua kontak yang dipilih sudah pernah diproses pada batch ini.',
                    ], 422);
                }
                $combinedIds = array_values(array_unique(array_merge($processedIds, $selectedIds)));
                $newTotal = max((int) $batch->total_recipients, count($processedIds) + count($selectedIds));
                $batch->update([
                    'target_prediction_ids' => $combinedIds,
                    'total_recipients' => $newTotal,
                    'redirect_to' => $batch->redirect_to ?: 'leads.index',
                ]);
                $remainingIds = $selectedIds;
            } else {
                $candidates = LeadCustomer::query()
                    ->with('prediction')
                    ->whereNotNull('repeat_order_prediction_id')
                    ->when(! empty($processedIds), fn ($q) => $q->whereNotIn('repeat_order_prediction_id', $processedIds))
                    ->latest('assigned_at')
                    ->limit(150)
                    ->get()
                    ->filter(fn ($lead): bool => $lead->prediction !== null && trim((string) $lead->no_hp_customer) !== '')
                    ->map(fn ($lead): array => [
                        'id' => (int) $lead->repeat_order_prediction_id,
                        'customer_name' => $lead->customer_vendor_name ?: ($lead->customer_vendor_code ?: 'Pelanggan'),
                        'customer_code' => $lead->customer_vendor_code ?: '-',
                        'phone' => $lead->no_hp_customer ?: '-',
                        'item' => $lead->dscription ?: ($lead->item_code ?: 'produk'),
                    ])
                    ->values()
                    ->all();

                return response()->json([
                    'success' => true,
                    'needs_target_selection' => true,
                    'batch_id' => $batch->id,
                    'batch_title' => $batch->title,
                    'remaining_needed' => $batch->remainingTargetCount(),
                    'total_recipients' => (int) $batch->total_recipients,
                    'already_sent' => (int) $batch->total_sent,
                    'already_failed' => (int) $batch->total_failed,
                    'candidates' => $candidates,
                    'leads_url' => route('leads.index'),
                    'predictions_url' => route('predictions.index'),
                ]);
            }
        }

        $predictionsById = RepeatOrderPrediction::whereIn('id', $remainingIds)->get()->keyBy('id');
        $predictions = collect($remainingIds)
            ->map(fn (int $id) => $predictionsById->get($id))
            ->filter()
            ->values();

        if ($predictions->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Data kontak target yang tersisa sudah tidak ditemukan di database.',
            ], 422);
        }

        if ($quotaError = $this->validateDailyQuota($service, $predictions->count(), $request->user(), $batch->gateway_target ?: 'broadcast')) {
            return $quotaError;
        }

        $batch->update(['status' => 'processing']);

        return response()->json(array_merge([
            'success' => true,
            'batch_id' => $batch->id,
            'batch_title' => $batch->title,
            'gateway_target' => $batch->gateway_target ?: 'broadcast',
            'redirect_to' => $batch->redirect_to ?: 'leads.index',
            'variants_count' => count($batch->getMessageVariantsWithLabels()),
            'total_recipients' => (int) $batch->total_recipients,
            'already_sent' => (int) $batch->total_sent,
            'already_failed' => (int) $batch->total_failed,
            'remaining_count' => $predictions->count(),
            'image_url' => $batch->image_url,
        ], $this->buildBatchLoopPayload($predictions)));
    }

    /**
     * Jeda Batch Broadcast dan Simpan Sisa Target agar Bisa Dilanjutkan Lain Waktu.
     */
    public function pauseBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:broadcast_batches,id'],
            'redirect_to' => ['nullable', 'string', 'max:60'],
        ]);

        $batch = BroadcastBatch::findOrFail($validated['batch_id']);
        if ($forbidden = $this->authorizeBatchAccess($request, $batch)) {
            return $forbidden;
        }

        $updates = ['status' => 'paused'];
        if (empty($batch->redirect_to) && !empty($validated['redirect_to'])) {
            $updates['redirect_to'] = $validated['redirect_to'];
        }
        $batch->update($updates);
        $batch->refresh();

        $redirectTo = $batch->redirect_to ?: ($validated['redirect_to'] ?? '');
        if ($redirectTo === 'leads.index') {
            $this->cleanupSentLeadsForBatch($batch, sentOnly: true);
        }

        return response()->json([
            'success' => true,
            'message' => 'Broadcast dijeda. Sisa penerima tersimpan dan dapat dilanjutkan kapan saja.',
            'remaining_count' => count($batch->getRemainingPredictionIds()),
            'batch' => $this->formatBatchSummary($batch),
            'detail_url' => route('broadcasts.batches.show', $batch),
        ]);
    }

    /**
     * Kirim Satu Pesan Broadcast Per Item (Real-Time Loop)
     */
    public function sendItem(Request $request, BroadcastService $service): JsonResponse
    {
        $validated = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:broadcast_batches,id'],
            'prediction_id' => ['required', 'integer', 'exists:repeat_order_predictions,id'],
            'gateway_target' => $this->gatewayTargetRules(),
        ]);

        $batch = BroadcastBatch::findOrFail($validated['batch_id']);
        if ($forbidden = $this->authorizeBatchAccess($request, $batch)) {
            return $forbidden;
        }

        $gatewayTarget = $validated['gateway_target'] ?? ($batch->gateway_target ?: 'broadcast');
        $this->ensureGatewayTargetAuthorized($request, $gatewayTarget);

        try {
            $prediction = RepeatOrderPrediction::findOrFail($validated['prediction_id']);
            $sequenceIndex = (int) $batch->total_sent + (int) $batch->total_failed;
            $variant = $batch->pickMessageVariant($sequenceIndex);
            $variantsTotal = count($batch->getMessageVariantsWithLabels());

            $report = $service->send(
                $prediction,
                $variant['message'],
                $request->user()->id,
                $batch->image_url,
                $batch->id,
                $gatewayTarget,
                $sequenceIndex
            );

            $senderLabel = null;
            if (is_string($report->provider_response) && preg_match('/^\[Pengirim: ([^\]]+)\]/', $report->provider_response, $senderMatch)) {
                $senderLabel = $senderMatch[1];
            }

            if ($report->status === 'sent') {
                $batch->increment('total_sent');
            } else {
                $batch->increment('total_failed');
            }

            $batch->refresh();
            $deliveryRate = $batch->total_recipients > 0
                ? round(($batch->total_sent / $batch->total_recipients) * 100, 1)
                : 0;
            $batch->update(['delivery_rate' => $deliveryRate]);

            return response()->json([
                'success' => true,
                'status' => $report->status,
                'variant_label' => $variantsTotal > 1 ? $variant['label'] : null,
                'sender_label' => $senderLabel,
                'customer_name' => $prediction->customer_vendor_name ?: ($prediction->customer_vendor_code ?: 'Pelanggan'),
                'phone' => $prediction->no_hp_customer ?: '-',
                'provider_response' => $report->provider_response,
                'batch_sent' => $batch->total_sent,
                'batch_failed' => $batch->total_failed,
                'delivery_rate' => $deliveryRate,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'status' => 'failed',
                'provider_response' => 'Backend Error: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Selesaikan Batch Broadcast dan Bersihkan Lead yang Sudah Dikirim
     */
    public function finishBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:broadcast_batches,id'],
            'prediction_ids' => ['nullable', 'array'],
            'prediction_ids.*' => ['integer'],
            'redirect_to' => ['nullable', 'string'],
            'stopped' => ['nullable', 'boolean'],
        ]);

        $batch = BroadcastBatch::findOrFail($validated['batch_id']);
        if ($forbidden = $this->authorizeBatchAccess($request, $batch)) {
            return $forbidden;
        }

        $batchStatus = ($batch->total_failed === 0) ? 'completed' : (($batch->total_sent === 0) ? 'failed' : 'completed');
        $batch->update([
            'status' => $batchStatus,
        ]);

        $redirectTo = $validated['redirect_to'] ?? ($batch->redirect_to ?? '');
        if ($redirectTo === 'leads.index') {
            $stopped = (bool) ($validated['stopped'] ?? false);
            $this->cleanupSentLeadsForBatch($batch, sentOnly: $stopped, fallbackIds: $validated['prediction_ids'] ?? []);
        }

        return response()->json([
            'success' => true,
            'message' => 'Broadcast selesai!',
            'batch' => $this->formatBatchSummary($batch),
            'detail_url' => route('broadcasts.batches.show', $batch),
        ]);
    }

    private function authorizeBatchAccess(Request $request, BroadcastBatch $batch): ?JsonResponse
    {
        if (!$request->user()->isManager() && (int) $batch->user_id !== (int) $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki hak akses ke batch ini.'], 403);
        }

        return null;
    }

    /**
     * Filter out empty extra copy variants (Konten B/C).
     *
     * @param  array<int, ?string>  $rawVariants
     * @return list<string>
     */
    private function extractCleanMessageVariants(array $rawVariants): array
    {
        return array_values(array_filter(
            array_map(fn ($v): string => trim((string) $v), $rawVariants),
            fn (string $v): bool => $v !== ''
        ));
    }

    private function validateDailyQuota(
        BroadcastService $service,
        int $targetCount,
        ?\App\Models\User $user = null,
        ?string $gatewayTarget = null
    ): ?JsonResponse {
        $cycleInfo = $service->getCycleInfo($user, $gatewayTarget);
        if ($cycleInfo['remaining_quota'] < 1) {
            $resetNotice = $cycleInfo['reset_at']
                ? ' Kuota akan direset otomatis pada '.$cycleInfo['reset_time_formatted'].' (sisa '.$cycleInfo['remaining_text'].').'
                : ' Kuota 1x24 jam telah habis.';
            $scopeText = ($cycleInfo['device_count'] ?? 1) > 1
                ? " ({$cycleInfo['daily_limit']} pesan untuk {$cycleInfo['device_count']} nomor aktif @ {$cycleInfo['per_device_limit']}/nomor)"
                : " ({$cycleInfo['daily_limit']} pesan / 1x24 jam)";

            return response()->json([
                'success' => false,
                'message' => 'Batas kuota broadcast'.$scopeText.' telah tercapai.'.$resetNotice,
            ], 422);
        }

        if ($targetCount > $cycleInfo['remaining_quota']) {
            $resetNotice = $cycleInfo['reset_at']
                ? ' Kuota akan direset pada '.$cycleInfo['reset_time_formatted'].'.'
                : '';

            $capacityNote = ($cycleInfo['device_count'] ?? 1) > 1
                ? "akumulasi {$cycleInfo['device_count']} nomor aktif ({$cycleInfo['remaining_quota']} dari total {$cycleInfo['daily_limit']} pesan, maks {$cycleInfo['per_device_limit']}/nomor)"
                : "nomor ini ({$cycleInfo['remaining_quota']} dari batas {$cycleInfo['daily_limit']} per 24 jam)";

            return response()->json([
                'success' => false,
                'message' => "Target penerima ({$targetCount} kontak) melebihi sisa kuota {$capacityNote}.{$resetNotice}",
            ], 422);
        }

        return null;
    }

    /**
     * Build shared loop timing & target metadata for initial and resumed batch runs.
     *
     * @param  \Illuminate\Support\Collection<int, RepeatOrderPrediction>  $predictions
     * @return array<string, mixed>
     */
    private function buildBatchLoopPayload(\Illuminate\Support\Collection $predictions): array
    {
        $delayMin = max(1, (int) Setting::get('broadcast_delay_min', '5'));
        $delayMax = max($delayMin, (int) Setting::get('broadcast_delay_max', '15'));
        $batchSize = (int) Setting::get('broadcast_batch_size', '20');
        $batchCooldown = (int) Setting::get('broadcast_batch_cooldown', '30');

        $targets = $predictions->map(function ($p): array {
            return [
                'id' => $p->id,
                'customer_name' => $p->customer_vendor_name ?: ($p->customer_vendor_code ?: 'Pelanggan'),
                'customer_code' => $p->customer_vendor_code ?: '-',
                'phone' => $p->no_hp_customer ?: '-',
                'item' => $p->dscription ?: ($p->item_code ?: 'produk'),
            ];
        })->values()->all();

        return [
            'delay_min' => $delayMin,
            'delay_max' => $delayMax,
            'batch_size' => $batchSize,
            'batch_cooldown' => $batchCooldown,
            'targets' => $targets,
        ];
    }

    /**
     * Format consistent batch summary payload for modal status and completion banners.
     *
     * @return array<string, mixed>
     */
    private function formatBatchSummary(BroadcastBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'title' => $batch->title,
            'status' => $batch->status,
            'total_recipients' => $batch->total_recipients,
            'total_sent' => $batch->total_sent,
            'total_failed' => $batch->total_failed,
            'delivery_rate' => $batch->delivery_rate,
        ];
    }

    /**
     * Remove LeadCustomer entries after send/pause while keeping unsent leads when paused or stopped early.
     *
     * @param  array<int, int|string>  $fallbackIds
     */
    private function cleanupSentLeadsForBatch(BroadcastBatch $batch, bool $sentOnly, array $fallbackIds = []): void
    {
        $query = $batch->reports()->whereNotNull('repeat_order_prediction_id');
        if ($sentOnly) {
            $query->where('status', 'sent');
        }

        $ids = $query->pluck('repeat_order_prediction_id')->map(fn ($id): int => (int) $id)->unique()->all();
        if (!$sentOnly && !empty($fallbackIds)) {
            $ids = array_values(array_unique(array_merge($ids, array_map('intval', $fallbackIds))));
        }

        if (!empty($ids)) {
            LeadCustomer::whereIn('repeat_order_prediction_id', $ids)->delete();
        }
    }

    public function download(Request $request): BinaryFileResponse
    {
        $deviceMap = \Illuminate\Support\Facades\Schema::hasTable('broadcast_devices')
            ? \App\Models\BroadcastDevice::all()->keyBy('id')->all()
            : [];

        $query = BroadcastReport::query()->with(['user', 'batch'])->where('user_id', $request->user()->id);
        if (($status = $request->string('status')->toString()) && in_array($status, ['sent', 'failed', 'logged', 'queued'], true)) {
            $query->where('status', $status);
        }

        $filename = 'laporan-broadcast-'.now()->format('Y-m-d').'.xlsx';

        $headers = ['Kode Pelanggan', 'No HP Penerima', 'Pengirim', 'Channel', 'Status', 'Pesan', 'Lampiran Gambar', 'Waktu'];

        $rowsGenerator = function () use ($query, $deviceMap) {
            foreach ($query->latest()->cursor() as $report) {
                $sender = $report->resolveSenderInfo($deviceMap);
                yield [
                    $report->customer_vendor_code,
                    $report->phone_number,
                    $sender['display'],
                    $report->channel,
                    $report->status,
                    $report->message,
                    $report->image_url ?? '-',
                    $report->sent_at?->format('d-m-Y H:i:s') ?? '-',
                ];
            }
        };

        return FastXlsxWriter::download($filename, $headers, $rowsGenerator());
    }

    public function destroy(Request $request, BroadcastReport $report): RedirectResponse
    {
        if ((int) $report->user_id !== (int) $request->user()->id && ! $request->user()->isManager()) {
            abort(404);
        }

        $report->delete();

        return redirect()->route('broadcasts.index')->with('success', 'Laporan broadcast berhasil dihapus.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'delay_min' => ['required', 'integer', 'min:1', 'max:120'],
            'delay_max' => ['required', 'integer', 'min:1', 'max:300'],
            'batch_size' => ['required', 'integer', 'min:5', 'max:500'],
            'batch_cooldown' => ['required', 'integer', 'min:0', 'max:600'],
            'spintax_enabled' => ['nullable'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:5000'],
        ]);

        $min = (int) $validated['delay_min'];
        $max = (int) $validated['delay_max'];
        if ($min > $max) {
            $max = $min;
        }

        Setting::set('broadcast_delay_min', (string) $min);
        Setting::set('broadcast_delay_max', (string) $max);
        Setting::set('broadcast_batch_size', (string) $validated['batch_size']);
        Setting::set('broadcast_batch_cooldown', (string) $validated['batch_cooldown']);
        Setting::set('broadcast_spintax_enabled', $request->has('spintax_enabled') ? '1' : '0');
        Setting::set('broadcast_daily_limit', (string) $validated['daily_limit']);

        return redirect()->back()->with('success', 'Pengaturan Delay & Anti-Banned WhatsApp Broadcast berhasil disimpan!');
    }

    public function resetCycle(BroadcastService $service): RedirectResponse
    {
        $service->resetCycle();

        return redirect()->route('broadcasts.index')->with(
            'success',
            'Siklus kuota broadcast 1x24 jam berhasil di-reset ulang. Kuota diatur ulang ke 0 dan siap digunakan.'
        );
    }

    public function templateFeedProducts(Request $request, GadgetmartTemplateService $feed): JsonResponse
    {
        $brand = strtolower(trim((string) $request->query('brand', '')));
        $refresh = $request->boolean('refresh');
        $result = $feed->fetchBrandProducts($brand, $refresh);

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Gagal memuat template produk.',
                'products' => [],
            ], 422);
        }

        $manifest = is_array($result['manifest'] ?? null) ? $result['manifest'] : $feed->defaultManifest();
        $posterAssets = array_merge([
            'bg_new' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg-new.jpg'], false),
            'bg_purple' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg-purple.jpg'], false),
            'bg_red' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg-red.jpg'], false),
            'bg_stars' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg-stars.jpg'], false),
            'bg_flower' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg-flower.jpg'], false),
            'logo' => route('broadcasts.template_feed.photo', ['path' => '/promo-logo.png'], false),
            'stok' => route('broadcasts.template_feed.photo', ['path' => '/promo-stok.png'], false),
            'header' => route('broadcasts.template_feed.photo', ['path' => '/promo-header.png'], false),
        ], is_array($manifest['poster_assets'] ?? null) ? $manifest['poster_assets'] : []);

        return response()->json([
            'success' => true,
            'brand' => $brand,
            'source_label' => $result['source_label'],
            'schema_mode' => $result['schema_mode'] ?? 'caption_parsed',
            'schema_warning' => $result['schema_warning'] ?? null,
            'promo_bg_url' => route('broadcasts.template_feed.photo', ['path' => '/promo-bg.png'], false),
            'poster_assets' => $posterAssets,
            'manifest' => [
                'brands' => $manifest['brands'] ?? GadgetmartTemplateService::BRANDS,
                'poster_themes' => $manifest['poster_themes'] ?? [],
                'footer_disclaimer' => $manifest['footer_disclaimer'] ?? null,
                'card_header_color' => $manifest['card_header_color'] ?? '#fde047',
                'fingerprint' => $manifest['fingerprint'] ?? 'default',
                'synced_at' => $manifest['synced_at'] ?? null,
            ],
            'products' => $result['products'],
        ]);
    }

    public function templateFeedPhoto(Request $request, GadgetmartTemplateService $feed): Response
    {
        $photoPath = (string) $request->query('path', '');
        $binary = $feed->fetchPhotoBinary($photoPath);
        if (! $binary) {
            abort(404, 'Gambar produk template tidak ditemukan.');
        }

        return response($binary['content'], 200, [
            'Content-Type' => $binary['mime_type'],
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }

    private function resolveImageUrl(Request $request, ?string $fallbackUrl): ?string
    {
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file = $request->file('image');
            $originalName = $file->getClientOriginalName() ?: 'broadcast-image.jpg';
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'jpg');
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                $ext = 'jpg';
            }
            $safeName = (pathinfo($originalName, PATHINFO_FILENAME) ?: 'broadcast-image').'.'.$ext;

            $media = BroadcastMedia::create([
                'user_id' => $request->user()->id,
                'filename' => $safeName,
                'mime_type' => $file->getMimeType() ?: 'image/jpeg',
                'file_size' => $file->getSize(),
                'data' => base64_encode($file->getContent()),
            ]);

            return route('broadcasts.media.show', [
                'media' => $media->id,
                'filename' => $safeName,
            ], true);
        }

        if ($fallbackUrl && (str_contains($fallbackUrl, '/broadcasts/template-feed/photo') || str_starts_with($fallbackUrl, '/api/photo-file') || str_starts_with($fallbackUrl, '/api/promo-image'))) {
            $binary = app(GadgetmartTemplateService::class)->fetchPhotoBinary($fallbackUrl);
            if ($binary) {
                $media = BroadcastMedia::create([
                    'user_id' => $request->user()->id,
                    'filename' => $binary['filename'],
                    'mime_type' => $binary['mime_type'],
                    'file_size' => strlen($binary['content']),
                    'data' => base64_encode($binary['content']),
                ]);

                return route('broadcasts.media.show', [
                    'media' => $media->id,
                    'filename' => $binary['filename'],
                ], true);
            }

            return null;
        }

        return $fallbackUrl ?: null;
    }

    /**
     * Aturan validasi untuk target gateway atau perangkat multi-sesi broadcast.
     *
     * @return array<int, string>
     */
    private function gatewayTargetRules(): array
    {
        return ['nullable', 'string', 'max:30', 'regex:/^(broadcast|default|rotate|device:\d+)$/'];
    }

    /**
     * Pastikan perangkat broadcast pilihan user berhak dipakai oleh user yang sedang login.
     */
    private function ensureGatewayTargetAuthorized(Request $request, string $gatewayTarget): void
    {
        $user = $request->user();
        $isManagerScope = $user && $user->canViewAllOperationalData();

        if (in_array($gatewayTarget, ['default', 'broadcast'], true)) {
            abort_unless(
                $isManagerScope,
                403,
                'Akses ditolak: Nomor Gateway Utama / Global hanya dapat digunakan oleh Manager & Superadmin. Silakan hubungkan nomor WhatsApp Anda sendiri di Pengaturan WhatsApp.'
            );

            return;
        }

        if ($gatewayTarget === 'rotate') {
            if (! $isManagerScope) {
                $hasOwnedPool = app(BroadcastService::class)->resolveRotationPool($user)->isNotEmpty();
                abort_unless(
                    $hasOwnedPool,
                    403,
                    'Akses ditolak: Anda belum memiliki nomor WhatsApp Broadcast aktif untuk rotasi.'
                );
            }

            return;
        }

        if (! str_starts_with($gatewayTarget, 'device:')) {
            abort(403, 'Akses ditolak: Target pengirim broadcast tidak valid.');
        }

        $deviceId = (int) substr($gatewayTarget, 7);
        $device = \App\Models\BroadcastDevice::find($deviceId);
        abort_unless($device && $device->isUsableForBroadcastBy($user), 403, 'Akses ditolak: Nomor pengirim broadcast ini dimiliki admin atau manager lain.');
    }
}
