<?php

namespace App\Http\Controllers;

use App\Models\BroadcastReport;
use App\Models\BroadcastTemplate;
use App\Models\CrossSelling;
use App\Models\RepeatOrderPrediction;
use App\Models\User;
use App\Services\FastXlsxWriter;
use App\Services\WatzapService;
use App\Support\BrandCategory;
use App\Support\PhoneNumberSql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RepeatOrderPredictionController extends Controller
{
    public function __invoke(Request $request, WatzapService $watzap): View
    {
        $user = $request->user();
        abort_unless($user?->canAccessFeature('predictions'), 403, 'Akses terbatas: Fitur Master Customer tidak diaktifkan untuk akun Anda.');
        $query = $this->buildFilteredQuery($request);
        $chartQuery = $this->buildFilteredQuery($request, false);

        $today = now()->toDateString();
        $in30Days = now()->addDays(30)->toDateString();
        $thisMonthStart = now()->startOfMonth()->toDateString();
        $thisMonthEnd = now()->endOfMonth()->toDateString();

        $validWaSql = PhoneNumberSql::validWhatsApp('no_hp_customer');
        $invalidWaSql = PhoneNumberSql::invalidWhatsApp('no_hp_customer');

        $isManagerScope = $user->canViewAllOperationalData();
        $userKodeNorm = $user->normalizedKodeSosmed();
        $scopeKey = ($isManagerScope || $userKodeNorm === '') ? 'all' : ('kode_' . md5($userKodeNorm));

        // 1. Executive Summary Statistics (Scoped per Manager vs Admin Kode Sosmed, cached 10 menit)
        $summary = cache()->remember('repeat_order_executive_summary_stats_v3_' . $scopeKey, now()->addMinutes(10), function () use ($today, $in30Days, $thisMonthStart, $thisMonthEnd, $validWaSql, $user, $isManagerScope, $userKodeNorm) {
            $agg = RepeatOrderPrediction::query()
                ->visibleTo($user)
                ->selectRaw("
                    COUNT(*) as total_repeat_orders,
                    COUNT(DISTINCT customer_vendor_code) as total_repeat_customers,
                    COALESCE(AVG(average_gap_days), 0) as avg_gap_days,
                    COALESCE(SUM(total_value), 0) as total_estimated_value,
                    SUM(CASE WHEN predicted_repeat_date IS NOT NULL AND predicted_repeat_date < ? THEN 1 ELSE 0 END) as overdue_count,
                    SUM(CASE WHEN predicted_repeat_date IS NOT NULL AND predicted_repeat_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as due_this_month_count,
                    SUM(CASE WHEN predicted_repeat_date IS NOT NULL AND predicted_repeat_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as due_next_30_days_count,
                    SUM(CASE WHEN classification = ? THEN 1 ELSE 0 END) as high_potential_count,
                    SUM(CASE WHEN no_hp_customer IS NOT NULL AND TRIM(no_hp_customer) <> '' AND {$validWaSql} THEN 1 ELSE 0 END) as valid_phone_count,
                    SUM(CASE WHEN transaction_count = 2 THEN 1 ELSE 0 END) as freq_2,
                    SUM(CASE WHEN transaction_count BETWEEN 3 AND 5 THEN 1 ELSE 0 END) as freq_3_to_5,
                    SUM(CASE WHEN transaction_count > 5 THEN 1 ELSE 0 END) as freq_above_5,
                    SUM(CASE WHEN average_gap_days < 30 THEN 1 ELSE 0 END) as gap_under_30,
                    SUM(CASE WHEN average_gap_days BETWEEN 30 AND 60 THEN 1 ELSE 0 END) as gap_30_to_60,
                    SUM(CASE WHEN average_gap_days > 60 AND average_gap_days <= 90 THEN 1 ELSE 0 END) as gap_60_to_90,
                    SUM(CASE WHEN average_gap_days > 90 THEN 1 ELSE 0 END) as gap_above_90,
                    SUM(CASE WHEN UPPER(item_code) LIKE ? THEN 1 ELSE 0 END) as acc_count,
                    SUM(CASE WHEN UPPER(item_code) NOT LIKE ? AND (UPPER(item_code) LIKE ? OR UPPER(item_code) LIKE ?) THEN 1 ELSE 0 END) as smartphone_count
                ", [
                    $today,
                    $thisMonthStart,
                    $thisMonthEnd,
                    $today,
                    $in30Days,
                    'tinggi',
                    '%ACC%',
                    '%ACC%',
                    'GAD.%',
                    'HP%',
                ])
                ->first();

            $totalRepeatCustomers = (int) ($agg->total_repeat_customers ?? 0);
            $totalRepeatOrders = (int) ($agg->total_repeat_orders ?? 0);
            $totalAllCustomers = ($isManagerScope || $userKodeNorm === '')
                ? CrossSelling::distinct('customer_vendor_code')->count('customer_vendor_code')
                : $totalRepeatCustomers;
            $repeatOrderRate = $totalAllCustomers > 0 ? round(($totalRepeatCustomers / $totalAllCustomers) * 100, 1) : 0;
            $avgGapDays = round((float) ($agg->avg_gap_days ?? 0), 1);

            return [
                'totalRepeatCustomers' => $totalRepeatCustomers,
                'totalRepeatOrders' => $totalRepeatOrders,
                'totalAllCustomers' => $totalAllCustomers,
                'repeatOrderRate' => $repeatOrderRate,
                'avgGapDays' => $avgGapDays,
                'overdueCount' => (int) ($agg->overdue_count ?? 0),
                'dueThisMonthCount' => (int) ($agg->due_this_month_count ?? 0),
                'dueNext30DaysCount' => (int) ($agg->due_next_30_days_count ?? 0),
                'highPotentialCount' => (int) ($agg->high_potential_count ?? 0),
                'validPhoneCount' => (int) ($agg->valid_phone_count ?? 0),
                'totalEstimatedValue' => (float) ($agg->total_estimated_value ?? 0),
                'freq2' => (int) ($agg->freq_2 ?? 0),
                'freq3to5' => (int) ($agg->freq_3_to_5 ?? 0),
                'freqAbove5' => (int) ($agg->freq_above_5 ?? 0),
                'gapUnder30' => (int) ($agg->gap_under_30 ?? 0),
                'gap30to60' => (int) ($agg->gap_30_to_60 ?? 0),
                'gap60to90' => (int) ($agg->gap_60_to_90 ?? 0),
                'gapAbove90' => (int) ($agg->gap_above_90 ?? 0),
                'accCount' => (int) ($agg->acc_count ?? 0),
                'smartphoneCount' => (int) ($agg->smartphone_count ?? 0),
            ];
        });

        extract($summary);
        $otherCategoryCount = max(0, $totalRepeatOrders - $accCount - $smartphoneCount);

        // 5. Filter Options & Charts (Digabung menjadi 1 query)
        $brandOptions = collect(BrandCategory::BRAND_OPTIONS);
        $selectedBrand = $request->string('brand')->trim()->toString();
        if (! $brandOptions->contains($selectedBrand)) {
            $selectedBrand = '';
        }

        $selectedPhoneStatus = $request->string('phone_status')->toString();
        if (! in_array($selectedPhoneStatus, ['valid', 'invalid', 'missing'], true)) {
            $selectedPhoneStatus = '';
        }

        $phoneAgg = (clone $chartQuery)
            ->selectRaw("
                SUM(CASE WHEN no_hp_customer IS NOT NULL AND TRIM(no_hp_customer) <> '' AND {$validWaSql} THEN 1 ELSE 0 END) as valid_count,
                SUM(CASE WHEN no_hp_customer IS NOT NULL AND TRIM(no_hp_customer) <> '' AND {$invalidWaSql} THEN 1 ELSE 0 END) as invalid_count,
                SUM(CASE WHEN no_hp_customer IS NULL OR TRIM(no_hp_customer) = '' THEN 1 ELSE 0 END) as missing_count
            ")
            ->first();
        $phoneChart = [
            'valid' => (int) ($phoneAgg->valid_count ?? 0),
            'invalid' => (int) ($phoneAgg->invalid_count ?? 0),
            'missing' => (int) ($phoneAgg->missing_count ?? 0),
        ];

        // 6. Broadcast Templates & Cached Filter Options
        $templates = BroadcastTemplate::orderBy('id')->get();

        $branches = collect(cache()->remember('repeat_order_branches_v3_' . $scopeKey, now()->addMinutes(10), function () use ($user) {
            return RepeatOrderPrediction::query()
                ->visibleTo($user)
                ->whereNotNull('cabang')
                ->whereRaw("TRIM(cabang) <> ''")
                ->distinct()
                ->orderBy('cabang')
                ->pluck('cabang')
                ->map(fn ($v) => is_scalar($v) ? trim((string) $v) : '')
                ->filter(fn (string $v) => $v !== '')
                ->unique()
                ->values()
                ->all();
        }));

        $periods = collect(cache()->remember('repeat_order_periods_v3_' . $scopeKey, now()->addMinutes(10), function () use ($user) {
            return RepeatOrderPrediction::query()
                ->visibleTo($user)
                ->whereNotNull('period_label')
                ->distinct()
                ->orderByDesc('period_label')
                ->pluck('period_label')
                ->map(fn ($v) => is_scalar($v) ? trim((string) $v) : '')
                ->filter(fn (string $v) => $v !== '')
                ->unique()
                ->values()
                ->all();
        }));

        $kodeSosmedOptions = collect();
        $adminKodeList = collect();
        if ($isManagerScope && Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm')) {
            $kodeSosmedOptions = RepeatOrderPrediction::query()
                ->whereNotNull('kode_sosmed_norm')
                ->where('kode_sosmed_norm', '!=', '')
                ->distinct()
                ->pluck('kode_sosmed_norm')
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            $defaultRange = collect(range(1, 30))->map(fn (int $n): string => "SOSMED {$n}");
            $adminKodeList = User::query()
                ->whereNotNull('kode_sosmed_norm')
                ->where('kode_sosmed_norm', '!=', '')
                ->distinct()
                ->pluck('kode_sosmed_norm')
                ->merge($kodeSosmedOptions)
                ->merge($defaultRange)
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        $selectedCabang = $request->string('cabang')->trim()->toString();
        if ($selectedCabang !== '' && ! $branches->contains($selectedCabang)) {
            $selectedCabang = '';
        }

        $perPage = (int) $request->integer('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100, 200], true)) {
            $perPage = 20;
        }

        $orderClause = DB::connection()->getDriverName() === 'pgsql'
            ? 'predicted_repeat_date ASC NULLS LAST'
            : 'CASE WHEN predicted_repeat_date IS NULL THEN 1 ELSE 0 END, predicted_repeat_date ASC';

        $hasBroadcastReportsTable = Schema::hasTable('broadcast_reports');
        $selectedBroadcastStatus = $request->string('broadcast_status')->trim()->toString();
        if (! in_array($selectedBroadcastStatus, ['never', 'sent'], true)) {
            $selectedBroadcastStatus = '';
        }

        $predictionsQuery = $query->with('crossSellingImport');
        $predictions = $predictionsQuery->orderByRaw($orderClause)->orderByDesc('transaction_count')->paginate($perPage)->withQueryString();
        if ($hasBroadcastReportsTable) {
            $this->attachBroadcastStats($predictions->getCollection());
        }

        return view('predictions.index', [
            'predictions' => $predictions,
            'periods' => $periods,
            'branches' => $branches,
            'selectedCabang' => $selectedCabang,
            'perPage' => $perPage,
            'brandOptions' => $brandOptions,
            'selectedBrand' => $selectedBrand,
            'selectedPhoneStatus' => $selectedPhoneStatus,
            'selectedBroadcastStatus' => $selectedBroadcastStatus,
            'phoneChart' => $phoneChart,
            'potentialChart' => $chartQuery
                ->selectRaw('classification, COUNT(*) as total')
                ->groupBy('classification')
                ->pluck('total', 'classification'),
            'primaryGateway' => [
                'enabled' => $watzap->isBaileysEnabled(),
                'phone' => cache()->get('baileys_bot_phone'),
            ],
            'broadcastGateway' => [
                'enabled' => $watzap->isBaileysBroadcastEnabled(),
                'phone' => cache()->get('baileys_broadcast_phone'),
            ],
            'broadcastDevices' => $watzap->getBroadcastDevices($user),

            // Executive Repeat Order Analytics
            'totalRepeatCustomers' => $totalRepeatCustomers,
            'totalRepeatOrders' => $totalRepeatOrders,
            'totalAllCustomers' => $totalAllCustomers,
            'repeatOrderRate' => $repeatOrderRate,
            'avgGapDays' => $avgGapDays,
            'overdueCount' => $overdueCount,
            'dueThisMonthCount' => $dueThisMonthCount,
            'dueNext30DaysCount' => $dueNext30DaysCount,
            'highPotentialCount' => $highPotentialCount,
            'validPhoneCount' => $validPhoneCount,
            'totalEstimatedValue' => $totalEstimatedValue,

            // Segmentation
            'freq2' => $freq2,
            'freq3to5' => $freq3to5,
            'freqAbove5' => $freqAbove5,
            'gapUnder30' => $gapUnder30,
            'gap30to60' => $gap30to60,
            'gap60to90' => $gap60to90,
            'gapAbove90' => $gapAbove90,
            'smartphoneCount' => $smartphoneCount,
            'accCount' => $accCount,
            'otherCategoryCount' => $otherCategoryCount,

            // Templates & Date
            'templates' => $templates,
            'today' => $today,

            // Multi-session Sosmed Scoping
            'isManagerScope' => $isManagerScope,
            'userKodeSosmed' => $userKodeNorm,
            'kodeSosmedOptions' => $kodeSosmedOptions,
            'adminKodeList' => $adminKodeList,
        ]);
    }

    public function download(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()?->canAccessFeature('predictions_download'), 403, 'Akses terbatas: Fitur Download Data Customer tidak diaktifkan untuk akun Anda.');
        $query = $this->buildFilteredQuery($request);

        $perBatch = 25000;
        $batch = max(1, (int) $request->integer('batch', 1));
        $offset = ($batch - 1) * $perBatch;

        $totalFiltered = (clone $query)->count();
        $orderClause = DB::connection()->getDriverName() === 'pgsql'
            ? 'predicted_repeat_date ASC NULLS LAST'
            : 'CASE WHEN predicted_repeat_date IS NULL THEN 1 ELSE 0 END, predicted_repeat_date ASC';

        $exportQuery = $query->with('crossSellingImport');
        $hasBroadcastReports = Schema::hasTable('broadcast_reports');
        $exportQuery->orderByRaw($orderClause)->orderByDesc('transaction_count')->skip($offset)->take($perBatch);

        $selectedCabang = $request->string('cabang')->trim()->toString();
        $filename = 'master-customer-repeat-order';
        if ($selectedCabang !== '') {
            $filename .= '-cabang-'.Str::slug($selectedCabang);
        }
        if ($totalFiltered > $perBatch) {
            $filename .= '-batch-'.$batch;
        }
        $filename .= '-'.now()->format('Y-m-d').'.xlsx';

        $headers = [
            'Kode Pelanggan',
            'Nama Pelanggan',
            'No HP Konsumen',
            'Cabang',
            'Kode Item',
            'Kategori',
            'Nama Barang',
            'Klasifikasi',
            'Confidence (%)',
            'Interval / Siklus Hari',
            'Total Transaksi',
            'Total Nominal',
            'Prediksi Repeat Date',
            'Periode',
            'Tanggal Dispatch',
            'Sumber File',
            'Status Broadcast',
        ];

        $rowsGenerator = function () use ($exportQuery, $hasBroadcastReports) {
            foreach ($exportQuery->cursor()->chunk(200) as $chunk) {
                if ($hasBroadcastReports) {
                    $this->attachBroadcastStats($chunk->collect());
                }
                foreach ($chunk as $row) {
                    $dispatch = $row->crossSellingImport?->created_at ?? $row->created_at;
                    $sourceFile = $row->crossSellingImport?->original_name ?? ($row->cross_selling_import_id ? 'Batch #' . $row->cross_selling_import_id : '-');
                    $sentCount = (int) ($row->sent_broadcast_reports_count ?? 0);

                    yield [
                        $row->customer_vendor_code,
                        $row->customer_vendor_name,
                        $row->no_hp_customer,
                        $row->cabang ?? '-',
                        $row->item_code,
                        $row->category,
                        $row->dscription,
                        ucfirst($row->classification ?? '-'),
                        $row->confidence ?? 0,
                        $row->average_gap_days ?? $row->interval_days ?? 0,
                        $row->transaction_count ?? 0,
                        $row->total_value ?? $row->total_nominal ?? 0,
                        $row->predicted_repeat_date?->format('d-m-Y') ?? '-',
                        $row->period_label ?? '-',
                        $dispatch?->format('d-m-Y H:i') ?? '-',
                        $sourceFile,
                        $sentCount > 0 ? "Sudah Broadcast ({$sentCount}x)" : 'Belum Broadcast',
                    ];
                }
            }
        };

        return FastXlsxWriter::download($filename, $headers, $rowsGenerator());
    }

    private function buildFilteredQuery(Request $request, bool $applyClassification = true): Builder
    {
        $user = $request->user();
        $query = RepeatOrderPrediction::query()->visibleTo($user);
        $applyMasterCustomerScope = function ($builder) use ($request) {
            $builder->whereNotExists(function ($exists) use ($request) {
                $exists->selectRaw('1')
                    ->from('lead_customers')
                    ->whereColumn('lead_customers.repeat_order_prediction_id', 'repeat_order_predictions.id')
                    ->where('lead_customers.user_id', $request->user()->id);
            });
        };
        $query->where($applyMasterCustomerScope);

        if ($user?->canViewAllOperationalData() && Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm')) {
            $kodeSosmed = trim((string) $request->query('kode_sosmed', ''));
            if ($kodeSosmed === '__UNASSIGNED__') {
                $query->where(function (Builder $q): void {
                    $q->whereNull('kode_sosmed_norm')->orWhere('kode_sosmed_norm', '');
                });
            } elseif ($kodeSosmed !== '') {
                $norm = User::normalizeKodeSosmed($kodeSosmed);
                if ($norm !== '') {
                    $query->where('kode_sosmed_norm', $norm);
                }
            }
        }

        $selectedCabang = $request->string('cabang')->trim()->toString();
        if ($selectedCabang !== '') {
            $query->where('cabang', $selectedCabang);
        }

        $brandOptions = collect(BrandCategory::BRAND_OPTIONS);
        $selectedBrand = $request->string('brand')->trim()->toString();
        if (! $brandOptions->contains($selectedBrand)) {
            $selectedBrand = '';
        }

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder->where('customer_vendor_code', 'like', '%'.$search.'%')
                    ->orWhere('customer_vendor_name', 'like', '%'.$search.'%')
                    ->orWhere('no_hp_customer', 'like', '%'.$search.'%')
                    ->orWhere('item_code', 'like', '%'.$search.'%')
                    ->orWhere('dscription', 'like', '%'.$search.'%')
                    ->orWhere('cabang', 'like', '%'.$search.'%');
            });
        }

        if ($applyClassification && ($classification = $request->string('classification')->toString())) {
            if (in_array($classification, ['tinggi', 'sedang', 'rendah', 'baru'], true)) {
                $query->where('classification', $classification);
            }
        }

        $today = now()->toDateString();
        $in30Days = now()->addDays(30)->toDateString();
        $thisMonthStart = now()->startOfMonth()->toDateString();
        $thisMonthEnd = now()->endOfMonth()->toDateString();

        if ($period = $request->string('period')->toString()) {
            if ($period === 'overdue') {
                $query->whereNotNull('predicted_repeat_date')->where('predicted_repeat_date', '<', $today);
            } elseif ($period === 'this_month') {
                $query->whereNotNull('predicted_repeat_date')->whereBetween('predicted_repeat_date', [$thisMonthStart, $thisMonthEnd]);
            } elseif ($period === 'next_30_days') {
                $query->whereNotNull('predicted_repeat_date')->whereBetween('predicted_repeat_date', [$today, $in30Days]);
            } else {
                $query->where('period_label', $period);
            }
        }

        if ($category = $request->string('category')->toString()) {
            if ($category === 'ACC' || $category === 'LAINNYA') {
                $query->where(function ($q) {
                    $q->whereRaw("UPPER(repeat_order_predictions.item_code) LIKE '%ACC%'")
                        ->orWhereRaw("UPPER(repeat_order_predictions.item_code) NOT LIKE 'GAD.%'");
                });
            } elseif ($category === 'SMARTPHONE') {
                $query->whereRaw("UPPER(repeat_order_predictions.item_code) NOT LIKE '%ACC%'")
                    ->where(function ($q) {
                        $q->whereRaw("UPPER(repeat_order_predictions.item_code) LIKE 'GAD.%'")
                            ->orWhereRaw("UPPER(repeat_order_predictions.item_code) LIKE 'HP%'");
                    });
            }
        }

        $selectedPhoneStatus = $request->string('phone_status')->toString();
        if ($selectedPhoneStatus === 'valid') {
            $query->where($this->validWhatsAppCondition());
        } elseif ($selectedPhoneStatus === 'invalid') {
            $query->where($this->phonePresentCondition())
                ->where(function ($builder) {
                    $builder->whereRaw(PhoneNumberSql::invalidWhatsApp());
                });
        } elseif ($selectedPhoneStatus === 'missing') {
            $query->where($this->missingPhoneCondition());
        }

        if ($selectedBrand !== '') {
            if ($selectedBrand === BrandCategory::DEFAULT_CATEGORY) {
                $knownBrandCodes = collect(BrandCategory::allKnownBrandCodes());
                $placeholders = implode(',', array_fill(0, $knownBrandCodes->count(), '?'));
                $query->where(function ($sub) use ($knownBrandCodes, $placeholders) {
                    $sub->whereRaw("UPPER(repeat_order_predictions.item_code) LIKE '%ACC%'")
                        ->orWhereExists(function ($exists) use ($knownBrandCodes, $placeholders) {
                            $exists->selectRaw('1')
                                ->from('cross_sellings')
                                ->whereColumn('cross_sellings.customer_vendor_code', 'repeat_order_predictions.customer_vendor_code')
                                ->whereColumn('cross_sellings.item_code', 'repeat_order_predictions.item_code')
                                ->whereNotNull('cross_sellings.brand')
                                ->whereRaw("TRIM(cross_sellings.brand) <> ''")
                                ->whereRaw("UPPER(TRIM(cross_sellings.brand)) NOT IN ($placeholders)", $knownBrandCodes->map(fn ($code) => strtoupper($code))->all());
                        });
                });
            } else {
                $matchingBrandCodes = collect(BrandCategory::brandCodesFor($selectedBrand));
                if ($matchingBrandCodes->isEmpty()) {
                    $query->whereRaw('1 = 0');
                } else {
                    $placeholders = implode(',', array_fill(0, $matchingBrandCodes->count(), '?'));
                    $query->whereRaw("UPPER(repeat_order_predictions.item_code) NOT LIKE '%ACC%'")
                        ->whereExists(function ($exists) use ($matchingBrandCodes, $placeholders) {
                            $exists->selectRaw('1')
                                ->from('cross_sellings')
                                ->whereColumn('cross_sellings.customer_vendor_code', 'repeat_order_predictions.customer_vendor_code')
                                ->whereColumn('cross_sellings.item_code', 'repeat_order_predictions.item_code')
                                ->whereRaw("UPPER(TRIM(cross_sellings.brand)) IN ($placeholders)", $matchingBrandCodes->map(fn ($code) => strtoupper($code))->all());
                        });
                }
            }
        }

        $selectedBroadcastStatus = $request->string('broadcast_status')->trim()->toString();
        if ($selectedBroadcastStatus !== '' && Schema::hasTable('broadcast_reports')) {
            $existsFn = function ($sub): void {
                $sub->selectRaw('1')
                    ->from('broadcast_reports')
                    ->where('broadcast_reports.status', 'sent')
                    ->where(function ($match): void {
                        $match->whereColumn('broadcast_reports.repeat_order_prediction_id', 'repeat_order_predictions.id')
                            ->orWhere(function ($byCode): void {
                                $byCode->whereNotNull('broadcast_reports.customer_vendor_code')
                                    ->where('broadcast_reports.customer_vendor_code', '<>', '')
                                    ->whereColumn('broadcast_reports.customer_vendor_code', 'repeat_order_predictions.customer_vendor_code');
                            })
                            ->orWhere(function ($byPhone): void {
                                $byPhone->whereNotNull('broadcast_reports.phone_number')
                                    ->where('broadcast_reports.phone_number', '<>', '')
                                    ->whereColumn('broadcast_reports.phone_number', 'repeat_order_predictions.no_hp_customer');
                            });
                    });
            };

            if ($selectedBroadcastStatus === 'never') {
                $query->whereNotExists($existsFn);
            } elseif ($selectedBroadcastStatus === 'sent') {
                $query->whereExists($existsFn);
            }
        }

        return $query;
    }

    /**
     * Pasangkan jumlah & tanggal broadcast sukses ('sent') ke koleksi prediction berdasarkan ID, kode pelanggan, atau nomor HP.
     */
    private function attachBroadcastStats(\Illuminate\Support\Collection $predictions): void
    {
        if ($predictions->isEmpty()) {
            return;
        }

        $normPhone = static function (?string $raw): string {
            $digits = preg_replace('/\D/', '', (string) $raw) ?? '';
            if ($digits === '') {
                return '';
            }
            if (str_starts_with($digits, '08')) {
                return '628'.substr($digits, 2);
            }
            if (str_starts_with($digits, '8')) {
                return '62'.$digits;
            }

            return $digits;
        };

        $predIds = $predictions->pluck('id')->filter()->values()->all();
        $vendorCodes = $predictions->pluck('customer_vendor_code')
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn (string $v) => $v !== '')
            ->unique()
            ->values()
            ->all();

        $phoneVariants = [];
        foreach ($predictions as $p) {
            $rawP = trim((string) ($p->no_hp_customer ?? ''));
            if ($rawP !== '') {
                $phoneVariants[$rawP] = true;
            }
            $norm = $normPhone($rawP);
            if ($norm !== '') {
                $phoneVariants[$norm] = true;
                if (str_starts_with($norm, '628')) {
                    $phoneVariants['08'.substr($norm, 3)] = true;
                }
            }
        }
        $phoneList = array_keys($phoneVariants);

        $reports = BroadcastReport::query()
            ->where('status', 'sent')
            ->where(function ($q) use ($predIds, $vendorCodes, $phoneList): void {
                $hasClause = false;
                if (! empty($predIds)) {
                    $q->whereIn('repeat_order_prediction_id', $predIds);
                    $hasClause = true;
                }
                if (! empty($vendorCodes)) {
                    $method = $hasClause ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('customer_vendor_code', $vendorCodes);
                    $hasClause = true;
                }
                if (! empty($phoneList)) {
                    $method = $hasClause ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('phone_number', $phoneList);
                }
            })
            ->get(['id', 'repeat_order_prediction_id', 'customer_vendor_code', 'phone_number', 'sent_at', 'created_at']);

        $byPredId = [];
        $byCode = [];
        $byPhone = [];

        foreach ($reports as $rep) {
            if (! empty($rep->repeat_order_prediction_id)) {
                $byPredId[(int) $rep->repeat_order_prediction_id][$rep->id] = $rep;
            }
            $code = strtoupper(trim((string) ($rep->customer_vendor_code ?? '')));
            if ($code !== '') {
                $byCode[$code][$rep->id] = $rep;
            }
            $ph = $normPhone($rep->phone_number);
            if ($ph !== '') {
                $byPhone[$ph][$rep->id] = $rep;
            }
        }

        foreach ($predictions as $prediction) {
            $matched = [];
            foreach ($byPredId[(int) $prediction->id] ?? [] as $rid => $rep) {
                $matched[$rid] = $rep;
            }
            $code = strtoupper(trim((string) ($prediction->customer_vendor_code ?? '')));
            if ($code !== '' && isset($byCode[$code])) {
                foreach ($byCode[$code] as $rid => $rep) {
                    $matched[$rid] = $rep;
                }
            }
            $ph = $normPhone($prediction->no_hp_customer);
            if ($ph !== '' && isset($byPhone[$ph])) {
                foreach ($byPhone[$ph] as $rid => $rep) {
                    $matched[$rid] = $rep;
                }
            }

            $latestAt = null;
            foreach ($matched as $rep) {
                $dt = $rep->sent_at ?? $rep->created_at;
                if ($dt && (! $latestAt || $dt->gt($latestAt))) {
                    $latestAt = $dt;
                }
            }

            $prediction->setAttribute('sent_broadcast_reports_count', count($matched));
            $prediction->setAttribute('sent_broadcast_reports_max_sent_at', $latestAt);
            $prediction->setAttribute('sent_broadcast_reports_max_created_at', $latestAt);
        }
    }

    private function validWhatsAppCondition(): callable
    {
        return function ($builder) {
            $builder->whereNotNull('no_hp_customer')
                ->whereRaw("TRIM(no_hp_customer) <> ''")
                ->whereRaw("no_hp_customer LIKE '62%'")
                ->whereRaw('LENGTH(no_hp_customer) BETWEEN 10 AND 15')
                ->whereRaw(PhoneNumberSql::numericOnly());
        };
    }

    private function missingPhoneCondition(): callable
    {
        return function ($builder) {
            $builder->where(function ($missing) {
                $missing->whereNull('no_hp_customer')
                    ->orWhereRaw("TRIM(no_hp_customer) = ''");
            });
        };
    }

    private function phonePresentCondition(): callable
    {
        return function ($builder) {
            $builder->whereNotNull('no_hp_customer')
                ->whereRaw("TRIM(no_hp_customer) <> ''");
        };
    }

    /**
     * Tetapkan Kode Admin Sosmed secara massal pada baris Master Customer terpilih (Khusus Manager/Superadmin).
     */
    public function assignSosmed(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user || $user->isGuest() || ! $user->isManager(), 403, 'Hanya Manager/Superadmin yang dapat mendistribusikan customer ke Admin Sosmed.');

        $validated = $request->validate([
            'prediction_ids' => ['required', 'array', 'min:1'],
            'prediction_ids.*' => ['required', 'integer', 'distinct'],
            'kode_sosmed' => ['required', 'string', 'max:80'],
        ]);

        $rawKode = trim((string) $validated['kode_sosmed']);
        $normKode = User::normalizeKodeSosmed($rawKode);
        $updated = RepeatOrderPrediction::whereIn('id', $validated['prediction_ids'])->update([
            'kode_sosmed' => $rawKode,
            'kode_sosmed_norm' => $normKode !== '' ? $normKode : $rawKode,
            'updated_at' => now(),
        ]);

        // Clear all scoped executive summary caches on distribution
        cache()->forget('repeat_order_executive_summary_stats_v3_all');
        if ($normKode !== '') {
            cache()->forget('repeat_order_executive_summary_stats_v3_kode_' . md5($normKode));
        }

        return redirect()->back()->with('success', "Berhasil menetapkan {$updated} customer ke {$rawKode}.");
    }

    public function rebuild(Request $request, \App\Services\RepeatOrderPredictor $predictor): \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya Superadmin yang dapat memperbarui prediksi AI.');

        $predictor->rebuild();
        cache()->forget('repeat_order_executive_summary_stats_v2');
        cache()->forget('repeat_order_executive_summary_stats_v3_all');
        cache()->forget('repeat_order_branches_v1');
        cache()->forget('repeat_order_branches_v2');
        cache()->forget('repeat_order_branches_v3_all');
        cache()->forget('repeat_order_periods_v1');
        cache()->forget('repeat_order_periods_v2');
        cache()->forget('repeat_order_periods_v3_all');
        cache()->forget('dashboard_default_payload_v2');
        cache()->forget('dashboard_default_payload_v3');
        $count = RepeatOrderPrediction::count();
        $msg = "Analisis Prediksi Repeat Order AI berhasil diperbarui! Total {$count} data pelanggan.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'count' => $count]);
        }

        return redirect()->route('predictions.index')->with('success', $msg);
    }
}
