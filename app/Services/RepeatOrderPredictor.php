<?php

namespace App\Services;

use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RepeatOrderPredictor
{
    public function rebuild(): void
    {
        ini_set('memory_limit', '512M');
        set_time_limit(0);

        RepeatOrderPrediction::query()->delete();

        $keepSosmedMap = $this->loadKeepSosmedMap();
        $hasSosmedCols = Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm');

        $currentKey = null;
        $group = null;
        $predictionBatch = [];
        $todayTimestamp = strtotime(Carbon::today()->toDateString());
        $now = now();

        DB::table('cross_sellings')
            ->select([
                'cross_selling_import_id',
                'customer_vendor_code',
                'customer_vendor_name',
                'name',
                'no_hp_customer',
                'cabang',
                'item_code',
                'dscription',
                'slp_name',
                'remarks',
                'posting_date',
                'quantity',
                'harga_jual',
                'period_label',
            ])
            ->whereNotNull('customer_vendor_code')
            ->whereNotNull('posting_date')
            ->where('quantity', '>', 0)
            ->whereNotNull('no_hp_customer')
            ->whereRaw("TRIM(no_hp_customer) <> ''")
            ->orderBy('customer_vendor_code')
            ->orderBy('item_code')
            ->orderBy('posting_date')
            ->cursor()
            ->each(function (object $row) use (&$currentKey, &$group, &$predictionBatch, $todayTimestamp, $now, $keepSosmedMap, $hasSosmedCols) {
                $key = $row->customer_vendor_code.'|'.($row->item_code ?? '');

                if ($currentKey !== null && $currentKey !== $key) {
                    if ($prediction = $this->buildPrediction($group, $todayTimestamp, $now, $keepSosmedMap, $hasSosmedCols)) {
                        $predictionBatch[] = $prediction;
                    }
                    if (count($predictionBatch) >= 500) {
                        $this->insertPredictionBatch($predictionBatch);
                        $predictionBatch = [];
                    }
                    $group = null;
                }

                $currentKey = $key;
                $date = substr((string) $row->posting_date, 0, 10);
                $resolvedName = $this->resolveCustomerName($row->name ?? null, $row->customer_vendor_name ?? null);
                $rowSosmed = $this->extractExplicitSosmedCode($row->slp_name ?? null, $row->remarks ?? null);

                if ($group === null) {
                    $group = [
                        'cross_selling_import_id' => $row->cross_selling_import_id,
                        'customer_vendor_code' => $row->customer_vendor_code,
                        'customer_vendor_name' => $resolvedName ?: 'No Name',
                        'no_hp_customer' => $row->no_hp_customer,
                        'cabang' => $row->cabang,
                        'kode_sosmed' => $rowSosmed['raw'],
                        'kode_sosmed_norm' => $rowSosmed['norm'],
                        'item_code' => $row->item_code,
                        'dscription' => $row->dscription,
                        'first_order_date' => $date,
                        'last_order_date' => $date,
                        'dates' => [$date => true],
                        'total_quantity' => 0.0,
                        'total_value' => 0.0,
                        'period_label' => $row->period_label,
                    ];
                } else {
                    if ($resolvedName !== '') {
                        $group['customer_vendor_name'] = $resolvedName;
                    }
                    $group['no_hp_customer'] = $row->no_hp_customer ?: $group['no_hp_customer'];
                    $group['cabang'] = $row->cabang ?: $group['cabang'];
                    if ($rowSosmed['norm'] !== '') {
                        $group['kode_sosmed'] = $rowSosmed['raw'];
                        $group['kode_sosmed_norm'] = $rowSosmed['norm'];
                    }
                    $group['dscription'] = $row->dscription ?: $group['dscription'];
                    $group['cross_selling_import_id'] = $row->cross_selling_import_id ?: $group['cross_selling_import_id'];
                    $group['period_label'] = $row->period_label ?: $group['period_label'];
                    $group['last_order_date'] = $date;
                    $group['dates'][$date] = true;
                }

                $group['total_quantity'] += (float) $row->quantity;
                $group['total_value'] += (float) $row->harga_jual;
            });

        if ($group !== null) {
            if ($prediction = $this->buildPrediction($group, $todayTimestamp, $now, $keepSosmedMap, $hasSosmedCols)) {
                $predictionBatch[] = $prediction;
            }
        }
        if ($predictionBatch) {
            $this->insertPredictionBatch($predictionBatch);
        }

        $this->relinkExistingLeads();
    }

    /**
     * Atribusikan kode_sosmed pada data repeat_order_predictions yang masih kosong dari histori CrossSelling & SosmedKeep.
     */
    public function backfillSosmedCodes(): int
    {
        if (! Schema::hasTable('repeat_order_predictions') || ! Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm')) {
            return 0;
        }

        $keepSosmedMap = $this->loadKeepSosmedMap();
        $crossSosmedByCustomer = [];

        if (Schema::hasTable('cross_sellings')) {
            DB::table('cross_sellings')
                ->select(['customer_vendor_code', 'slp_name', 'remarks', 'posting_date'])
                ->whereNotNull('customer_vendor_code')
                ->orderBy('posting_date')
                ->orderBy('id')
                ->cursor()
                ->each(function (object $row) use (&$crossSosmedByCustomer): void {
                    $sosmed = $this->extractExplicitSosmedCode($row->slp_name ?? null, $row->remarks ?? null);
                    if ($sosmed['norm'] !== '') {
                        $crossSosmedByCustomer[(string) $row->customer_vendor_code] = $sosmed;
                    }
                });
        }

        $updated = 0;
        RepeatOrderPrediction::query()
            ->whereNull('kode_sosmed_norm')
            ->select(['id', 'customer_vendor_code', 'no_hp_customer'])
            ->chunkById(500, function ($rows) use ($crossSosmedByCustomer, $keepSosmedMap, &$updated): void {
                foreach ($rows as $row) {
                    $resolved = $crossSosmedByCustomer[(string) $row->customer_vendor_code] ?? null;
                    if (! $resolved) {
                        $digits = preg_replace('/\D/', '', (string) $row->no_hp_customer) ?? '';
                        if (strlen($digits) >= 9) {
                            $resolved = $keepSosmedMap[substr($digits, -9)] ?? null;
                        }
                    }

                    if ($resolved && $resolved['norm'] !== '') {
                        DB::table('repeat_order_predictions')
                            ->where('id', $row->id)
                            ->update([
                                'kode_sosmed' => $resolved['raw'],
                                'kode_sosmed_norm' => $resolved['norm'],
                            ]);
                        $updated++;
                    }
                }
            });

        return $updated;
    }

    private function resolveCustomerName(?string $name, ?string $vendorName): string
    {
        $cleanName = trim((string) $name);
        if ($cleanName !== '' && $cleanName !== '-') {
            return $cleanName;
        }

        $cleanVendor = trim((string) $vendorName);
        if ($cleanVendor === '' || $cleanVendor === '-') {
            return '';
        }

        $upperVendor = strtoupper($cleanVendor);
        $genericMarkers = [
            'CASH OR USER',
            'DEBIT ',
            'QRIS ',
            'KREDIVO',
            'AKULAKU',
            'SHOPEE',
            'TOKOPEDIA',
            'CREDIT ',
            'TRANSFER ',
            'OFFLINE) MPL',
            'ONLINE) MPL',
        ];

        foreach ($genericMarkers as $marker) {
            if (str_contains($upperVendor, $marker)) {
                return '';
            }
        }

        return $cleanVendor;
    }

    private function buildPrediction(
        array $group,
        int $todayTimestamp,
        mixed $now,
        array $keepSosmedMap = [],
        bool $hasSosmedCols = false
    ): ?array {
        if (empty($group['no_hp_customer']) || trim((string) $group['no_hp_customer']) === '') {
            return null;
        }
        $dates = array_keys($group['dates']);
        sort($dates);
        $gaps = [];

        $countDates = count($dates);
        for ($index = 1; $index < $countDates; $index++) {
            $t1 = strtotime($dates[$index - 1]);
            $t2 = strtotime($dates[$index]);
            if ($t1 !== false && $t2 !== false) {
                $gaps[] = (float) round(abs($t2 - $t1) / 86400);
            }
        }

        $medianGap = $this->median($gaps);
        $mad = $medianGap === null ? null : $this->median(array_map(
            fn (float $gap) => abs($gap - $medianGap),
            $gaps,
        ));

        $predictedDateStr = null;
        $daysUntil = null;
        if ($medianGap !== null) {
            $lastTs = strtotime($group['last_order_date']);
            if ($lastTs !== false) {
                $addDays = (int) round($medianGap);
                $predictedTs = strtotime("+{$addDays} days", $lastTs);
                if ($predictedTs !== false) {
                    $predictedDateStr = date('Y-m-d', $predictedTs);
                    $daysUntil = (int) round(($predictedTs - $todayTimestamp) / 86400);
                }
            }
        }

        $uniqueCount = $countDates;
        $confidence = match (true) {
            $uniqueCount >= 5 => 90,
            $uniqueCount >= 4 => 85,
            $uniqueCount === 3 => 75,
            $uniqueCount === 2 => 55,
            default => 20,
        };
        if ($medianGap !== null && $mad !== null && $medianGap > 0) {
            $coefficient = $mad / $medianGap;
            $confidence -= (int) round(min(30, $coefficient * 30));
        }
        $confidence = max(10, min(95, $confidence));

        $classification = 'baru';
        if ($daysUntil !== null) {
            $classification = $daysUntil <= 30
                ? 'tinggi'
                : ($daysUntil <= 60 ? 'sedang' : 'rendah');
        }

        $record = [
            'cross_selling_import_id' => $group['cross_selling_import_id'],
            'customer_vendor_code' => $group['customer_vendor_code'],
            'customer_vendor_name' => trim((string) $group['customer_vendor_name']) ?: 'No Name',
            'no_hp_customer' => $group['no_hp_customer'],
            'cabang' => $group['cabang'],
            'item_code' => $group['item_code'],
            'dscription' => $group['dscription'],
            'first_order_date' => $group['first_order_date'],
            'last_order_date' => $group['last_order_date'],
            'transaction_count' => $uniqueCount,
            'total_quantity' => $group['total_quantity'],
            'total_value' => $group['total_value'],
            'average_gap_days' => $medianGap ?? 0,
            'predicted_repeat_date' => $predictedDateStr,
            'confidence' => $confidence,
            'classification' => $classification,
            'period_label' => $group['period_label'],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($hasSosmedCols) {
            $rawSosmed = (string) ($group['kode_sosmed'] ?? '');
            $normSosmed = (string) ($group['kode_sosmed_norm'] ?? '');
            if ($normSosmed === '') {
                $digits = preg_replace('/\D/', '', (string) $group['no_hp_customer']) ?? '';
                if (strlen($digits) >= 9 && isset($keepSosmedMap[substr($digits, -9)])) {
                    $rawSosmed = $keepSosmedMap[substr($digits, -9)]['raw'];
                    $normSosmed = $keepSosmedMap[substr($digits, -9)]['norm'];
                }
            }
            $record['kode_sosmed'] = $rawSosmed !== '' ? $rawSosmed : null;
            $record['kode_sosmed_norm'] = $normSosmed !== '' ? $normSosmed : null;
        }

        return $record;
    }

    /**
     * Muat peta kode admin sosmed terbaru dari sosmed_keeps berdasarkan 9 digit terakhir nomor WA.
     *
     * @return array<string, array{raw: string, norm: string}>
     */
    private function loadKeepSosmedMap(): array
    {
        $map = [];
        if (! Schema::hasTable('sosmed_keeps')) {
            return $map;
        }

        DB::table('sosmed_keeps')
            ->select(['nomor_wa', 'kode_sosmed', 'remarks'])
            ->whereNotNull('nomor_wa')
            ->where('nomor_wa', '!=', '')
            ->orderBy('id')
            ->cursor()
            ->each(function (object $row) use (&$map): void {
                $digits = preg_replace('/\D/', '', (string) $row->nomor_wa) ?? '';
                if (strlen($digits) < 9) {
                    return;
                }
                $sosmed = $this->extractExplicitSosmedCode($row->kode_sosmed ?? null, $row->remarks ?? null);
                if ($sosmed['norm'] !== '') {
                    $map[substr($digits, -9)] = $sosmed;
                }
            });

        return $map;
    }

    /**
     * Ekstrak kode sosmed eksplisit dari slp_name / remarks (abaikan nama SPG non-sosmed).
     *
     * @return array{raw: string, norm: string}
     */
    private function extractExplicitSosmedCode(?string ...$candidates): array
    {
        foreach ($candidates as $cand) {
            $val = trim((string) $cand);
            if ($val === '' || ! preg_match('/(?:SOSMED\s*[-_.]*\s*0*\d+|\.SOS\.0*\d+)/i', $val)) {
                continue;
            }
            $norm = User::normalizeKodeSosmed($val);
            if ($norm !== '') {
                return ['raw' => $val, 'norm' => $norm];
            }
        }

        return ['raw' => '', 'norm' => ''];
    }

    private function relinkExistingLeads(): void
    {
        try {
            $leads = LeadCustomer::query()->get(['id', 'customer_vendor_code', 'item_code', 'no_hp_customer']);
            foreach ($leads as $lead) {
                $matchId = RepeatOrderPrediction::query()
                    ->where('customer_vendor_code', $lead->customer_vendor_code)
                    ->when($lead->item_code, fn ($q) => $q->where('item_code', $lead->item_code))
                    ->value('id');

                if ($matchId) {
                    LeadCustomer::where('id', $lead->id)->update(['repeat_order_prediction_id' => $matchId]);
                }
            }
        } catch (\Throwable) {
            // Ignore if table does not exist during partial migrations
        }
    }

    private function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values, SORT_NUMERIC);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? (float) $values[$middle]
            : ((float) $values[$middle - 1] + (float) $values[$middle]) / 2;
    }

    private function insertPredictionBatch(array $predictions): void
    {
        RepeatOrderPrediction::insert($predictions);
    }
}
