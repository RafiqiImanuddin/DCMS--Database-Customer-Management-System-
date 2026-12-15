<?php

namespace App\Http\Controllers;

use App\Models\CrmFollowUp;
use App\Models\User;
use App\Services\CrmFollowUpService;
use App\Services\FastXlsxWriter;
use App\Support\DataMasker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CrmFollowUpController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user?->canAccessFeature('crm'), 403, 'Akses terbatas: Fitur CRM Follow-Up tidak diaktifkan untuk akun Anda.');

        $baseQuery = CrmFollowUp::query()->visibleTo($user);
        $this->applyNonStatusFilters($baseQuery, $request);

        $hasReadCols = Schema::hasColumn('crm_follow_ups', 'broadcast_delivery_status');
        $kpiCols = $hasReadCols
            ? ['status', 'last_reply_at', 'last_reply_snippet', 'broadcast_delivery_status', 'broadcast_read_at']
            : ['status', 'last_reply_at', 'last_reply_snippet'];

        $allForKpi = (clone $baseQuery)->get($kpiCols);
        $totalCount = $allForKpi->count();
        $newCount = $allForKpi->filter(fn ($r): bool => strtoupper((string) $r->status) === 'NEW')->count();
        $respondedCount = $allForKpi->filter(fn ($r): bool => strtoupper((string) $r->status) === 'RESPONDED')->count();
        $isReplied = static fn ($r): bool => strtoupper((string) $r->status) === 'RESPONDED'
            || $r->last_reply_at !== null
            || trim((string) $r->last_reply_snippet) !== '';
        $isRead = static fn ($r): bool => $isReplied($r)
            || ($hasReadCols && (strtolower((string) ($r->broadcast_delivery_status ?? '')) === 'read' || $r->broadcast_read_at !== null));

        $respondedTotalCount = $allForKpi->filter($isReplied)->count();
        $readTotalCount = $allForKpi->filter($isRead)->count();
        $readOnlyCount = $allForKpi->filter(fn ($r): bool => strtoupper((string) $r->status) === 'NEW' && ! $isReplied($r) && $isRead($r))->count();

        $progressCount = $allForKpi->filter(fn ($r): bool => str_starts_with(strtoupper((string) $r->status), 'ON PROGRESS'))->count();
        $winCount = $allForKpi->filter(fn ($r): bool => strtoupper((string) $r->status) === 'WIN')->count();
        $loseCount = $allForKpi->filter(fn ($r): bool => strtoupper((string) $r->status) === 'LOSE')->count();
        $readRate = $totalCount > 0 ? round(($readTotalCount / $totalCount) * 100, 1) : 0;
        $responseRate = $totalCount > 0 ? round(($respondedTotalCount / $totalCount) * 100, 1) : 0;
        $closingRate = $totalCount > 0 ? round(($winCount / $totalCount) * 100, 1) : 0;
        $winFromRespondedRate = $respondedTotalCount > 0 ? round(($winCount / $respondedTotalCount) * 100, 1) : 0;

        $tableQuery = clone $baseQuery;
        if ($status = trim((string) $request->query('status', ''))) {
            $this->applyStatusFilter($tableQuery, $status);
        }

        $items = $tableQuery
            ->with(['user:id,name'])
            ->orderByRaw("CASE WHEN status = 'RESPONDED' THEN 1 WHEN status = 'NEW' THEN 2 WHEN status LIKE 'ON PROGRESS%' THEN 3 WHEN status = 'WIN' THEN 4 ELSE 5 END")
            ->orderByDesc('last_reply_at')
            ->orderByDesc('broadcasted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // Filter dropdown options scoped to what user can access
        $scopedMeta = CrmFollowUp::query()->visibleTo($user);
        $campaigns = (clone $scopedMeta)->whereNotNull('campaign_title')->where('campaign_title', '!=', '')
            ->distinct()->orderBy('campaign_title')->pluck('campaign_title');
        $kodeSosmedOptions = (clone $scopedMeta)->whereNotNull('kode_sosmed_norm')->where('kode_sosmed_norm', '!=', '')
            ->distinct()->pluck('kode_sosmed_norm')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $senderOptions = (clone $scopedMeta)->whereNotNull('sender_display')->where('sender_display', '!=', '')
            ->distinct()->orderBy('sender_display')->pluck('sender_display');

        $defaultSosmedRange = collect(range(1, 30))->map(fn (int $n): string => "SOSMED {$n}");

        $adminKodeList = User::query()
            ->whereNotNull('kode_sosmed_norm')
            ->where('kode_sosmed_norm', '!=', '')
            ->distinct()
            ->pluck('kode_sosmed_norm')
            ->merge($kodeSosmedOptions)
            ->merge($defaultSosmedRange)
            ->map(fn ($v): string => trim((string) $v))
            ->filter(fn (string $v): bool => $v !== '')
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return view('crm.index', [
            'items' => $items,
            'kpis' => [
                'total' => $totalCount,
                'new' => $newCount,
                'read_only' => $readOnlyCount,
                'read_total' => $readTotalCount,
                'read_rate' => $readRate,
                'responded' => $respondedCount,
                'responded_total' => $respondedTotalCount,
                'response_rate' => $responseRate,
                'progress' => $progressCount,
                'win' => $winCount,
                'lose' => $loseCount,
                'closing_rate' => $closingRate,
                'win_from_responded_rate' => $winFromRespondedRate,
            ],
            'campaigns' => $campaigns,
            'kodeSosmedOptions' => $kodeSosmedOptions,
            'senderOptions' => $senderOptions,
            'adminKodeList' => $adminKodeList,
            'isManagerScope' => $user->canViewAllCrm(),
            'userKodeSosmed' => User::normalizeKodeSosmed($user->kode_sosmed_norm ?: $user->kode_sosmed),
        ]);
    }

    public function sync(Request $request, CrmFollowUpService $service): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->canAccessFeature('crm'), 403, 'Akses terbatas.');

        $stats = $service->syncBackfillFromSentReports($user);
        $msg = $stats['imported'] > 0
            ? "Berhasil menyinkronkan {$stats['imported']} data broadcast terkirim ke pipeline CRM."
            : 'Semua riwayat broadcast terkirim Anda sudah tersinkron di CRM.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                ...$stats,
            ]);
        }

        return redirect()->route('crm.index')->with('success', $msg);
    }

    public function update(Request $request, CrmFollowUp $crm): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->canAccessFeature('crm'), 403, 'Akses terbatas.');
        abort_unless($crm->isAccessibleBy($user), 403, 'Anda tidak memiliki akses ke tiket CRM ini.');

        $validated = $request->validate([
            'status' => ['sometimes', 'required', 'string', 'in:' . implode(',', CrmFollowUp::STATUSES)],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'pic_phone' => ['nullable', 'string', 'max:40'],
            'feedback' => ['nullable', 'string', 'max:3000'],
            'report_ar' => ['nullable', 'string', 'max:60'],
            'lose_reason' => ['nullable', 'string', 'max:60'],
            'kode_sosmed' => ['nullable', 'string', 'max:80'],
            'next_follow_up_at' => ['nullable', 'date'],
        ]);

        if (array_key_exists('kode_sosmed', $validated) && $user->canViewAllCrm()) {
            $rawKode = trim((string) ($validated['kode_sosmed'] ?? ''));
            $normKode = User::normalizeKodeSosmed($rawKode);
            $crm->kode_sosmed = $rawKode !== '' ? $rawKode : null;
            $crm->kode_sosmed_norm = $normKode !== '' ? $normKode : null;
            unset($validated['kode_sosmed']);
        } else {
            unset($validated['kode_sosmed']);
        }

        $crm->fill($validated);
        $crm->last_follow_up_at = now();
        $crm->save();

        return response()->json([
            'success' => true,
            'message' => 'Progress CRM berhasil disimpan.',
            'item' => [
                'id' => $crm->id,
                'status' => $crm->status,
                'pic_name' => $crm->pic_name,
                'pic_phone' => $crm->pic_phone,
                'feedback' => $crm->feedback,
                'report_ar' => $crm->report_ar,
                'lose_reason' => $crm->lose_reason,
                'kode_sosmed' => $crm->kode_sosmed_norm ?: $crm->kode_sosmed,
            ],
        ]);
    }

    public function bulkAssign(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->canViewAllCrm(), 403, 'Hanya Manager/Superadmin yang dapat mendistribusikan kode admin sosmed.');

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'kode_sosmed' => ['required', 'string', 'max:80'],
        ]);

        $rawKode = trim((string) $validated['kode_sosmed']);
        $normKode = User::normalizeKodeSosmed($rawKode);

        $updated = CrmFollowUp::whereIn('id', $validated['ids'])->update([
            'kode_sosmed' => $rawKode,
            'kode_sosmed_norm' => $normKode !== '' ? $normKode : $rawKode,
            'updated_at' => now(),
        ]);

        return redirect()->back()->with('success', "Berhasil menetapkan {$updated} data CRM ke {$rawKode}.");
    }

    public function destroy(Request $request, CrmFollowUp $crm): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->canAccessFeature('crm'), 403, 'Akses terbatas.');
        abort_unless($crm->isAccessibleBy($user), 403, 'Akses ditolak.');

        $crm->delete();

        return redirect()->back()->with('success', 'Data CRM follow-up berhasil dihapus.');
    }

    public function export(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->canAccessFeature('crm'), 403, 'Akses terbatas.');

        $query = CrmFollowUp::query()->visibleTo($user);
        $this->applyNonStatusFilters($query, $request);

        if ($status = trim((string) $request->query('status', ''))) {
            $this->applyStatusFilter($query, $status);
        }

        $query->orderByDesc('broadcasted_at')->orderByDesc('id');

        $headers = [
            'Kode Pelanggan',
            'Nama Pelanggan',
            'No WhatsApp',
            'Cabang',
            'Produk / Item',
            'Campaign Broadcast',
            'Pengirim Broadcast',
            'Kode Admin Sosmed',
            'Waktu Broadcast',
            'Status Follow-Up',
            'PIC Follow-Up',
            'No HP PIC',
            'Report No. AR',
            'Alasan Lose',
            'Feedback Follow-Up',
            'Waktu Balasan Terakhir',
        ];

        $generator = function () use ($query) {
            foreach ($query->cursor() as $row) {
                $isReadOnly = strtoupper((string) $row->status) === 'NEW'
                    && $row->last_reply_at === null
                    && trim((string) $row->last_reply_snippet) === ''
                    && (strtolower((string) ($row->broadcast_delivery_status ?? '')) === 'read' || $row->broadcast_read_at !== null);

                yield [
                    $row->customer_code ?: '-',
                    $row->customer_name,
                    $row->phone_number,
                    $row->cabang ?: '-',
                    $row->item_name ?: '-',
                    $row->campaign_title ?: '-',
                    $row->sender_display ?: '-',
                    $row->kode_sosmed_norm ?: ($row->kode_sosmed ?: '-'),
                    $row->broadcasted_at?->timezone('Asia/Makassar')->format('d-m-Y H:i') ?? '-',
                    $isReadOnly ? 'Hanya Dibaca' : $row->status,
                    $row->pic_name ?: '-',
                    $row->pic_phone ?: '-',
                    $row->report_ar ?: '-',
                    $row->lose_reason ?: '-',
                    $row->feedback ?: '-',
                    $row->last_reply_at?->timezone('Asia/Makassar')->format('d-m-Y H:i') ?? '-',
                ];
            }
        };

        $filename = 'crm-follow-up-' . now()->format('Y-m-d') . '.xlsx';

        return FastXlsxWriter::download($filename, $headers, $generator());
    }

    private function applyStatusFilter(Builder $query, string $status): void
    {
        $upperStatus = strtoupper(trim($status));
        $hasReadCols = Schema::hasColumn('crm_follow_ups', 'broadcast_delivery_status');

        if ($upperStatus === 'REPLIED') {
            $query->where(function (Builder $q): void {
                $q->whereRaw('UPPER(status) = ?', ['RESPONDED'])
                    ->orWhereNotNull('last_reply_at')
                    ->orWhere(function (Builder $sub): void {
                        $sub->whereNotNull('last_reply_snippet')->where('last_reply_snippet', '!=', '');
                    });
            });

            return;
        }

        if ($upperStatus === 'READ_ONLY') {
            $query->whereRaw('UPPER(status) = ?', ['NEW'])
                ->whereNull('last_reply_at')
                ->where(function (Builder $sub): void {
                    $sub->whereNull('last_reply_snippet')->orWhere('last_reply_snippet', '=', '');
                });
            if ($hasReadCols) {
                $query->where(function (Builder $sub): void {
                    $sub->where('broadcast_delivery_status', 'read')
                        ->orWhereNotNull('broadcast_read_at');
                });
            } else {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        if ($upperStatus === 'READ_ALL') {
            $query->where(function (Builder $q) use ($hasReadCols): void {
                $q->whereRaw('UPPER(status) = ?', ['RESPONDED'])
                    ->orWhereNotNull('last_reply_at')
                    ->orWhere(function (Builder $sub): void {
                        $sub->whereNotNull('last_reply_snippet')->where('last_reply_snippet', '!=', '');
                    });
                if ($hasReadCols) {
                    $q->orWhere('broadcast_delivery_status', 'read')
                        ->orWhereNotNull('broadcast_read_at');
                }
            });

            return;
        }

        if ($upperStatus === 'ON PROGRESS') {
            $query->where('status', 'like', 'ON PROGRESS%');

            return;
        }

        $query->whereRaw('UPPER(status) = ?', [$upperStatus]);
    }

    private function applyNonStatusFilters(Builder $query, Request $request): void
    {
        if ($search = trim((string) $request->query('search', ''))) {
            $digits = preg_replace('/\D/', '', $search) ?? '';
            $query->where(function (Builder $q) use ($search, $digits): void {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhere('campaign_title', 'like', "%{$search}%")
                    ->orWhere('sender_display', 'like', "%{$search}%")
                    ->orWhere('feedback', 'like', "%{$search}%")
                    ->orWhere('report_ar', 'like', "%{$search}%")
                    ->orWhere('pic_name', 'like', "%{$search}%");
                if ($digits !== '') {
                    $q->orWhere('phone_number', 'like', "%{$digits}%");
                } else {
                    $q->orWhere('phone_number', 'like', "%{$search}%");
                }
            });
        }

        if ($campaign = trim((string) $request->query('campaign', ''))) {
            $query->where('campaign_title', $campaign);
        }

        if ($kodeSosmed = trim((string) $request->query('kode_sosmed', ''))) {
            $norm = User::normalizeKodeSosmed($kodeSosmed);
            if ($norm !== '') {
                $query->where('kode_sosmed_norm', $norm);
            }
        }

        if ($sender = trim((string) $request->query('sender', ''))) {
            $query->where('sender_display', $sender);
        }
    }
}
