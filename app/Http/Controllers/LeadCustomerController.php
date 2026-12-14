<?php

namespace App\Http\Controllers;

use App\Models\BroadcastBatch;
use App\Models\BroadcastTemplate;
use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Services\FastXlsxWriter;
use App\Services\GadgetmartTemplateService;
use App\Services\KeepLoseToLeadService;
use App\Services\WatzapService;
use App\Support\PhoneNumberSql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class LeadCustomerController extends Controller
{
    public function index(Request $request, WatzapService $watzap): View
    {
        abort_unless($request->user()?->canAccessFeature('leads'), 403, 'Akses terbatas: Fitur Leads Customer tidak diaktifkan untuk akun Anda.');
        $query = $this->buildFilteredQuery($request);

        $primaryStatus = $watzap->getBaileysStatus();
        $broadcastStatus = $watzap->getBaileysBroadcastStatus();

        $pausedBatches = BroadcastBatch::query()
            ->when(! $request->user()?->isSuperAdmin(), fn (Builder $q) => $q->where('user_id', $request->user()?->id))
            ->whereIn('status', ['paused', 'processing', 'partially_failed'])
            ->latest('sent_at')
            ->limit(15)
            ->get()
            ->filter(fn (BroadcastBatch $batch): bool => $batch->isResumable())
            ->take(5)
            ->values();

        $templateService = app(GadgetmartTemplateService::class);
        $templateManifest = $templateService->isConfigured()
            ? $templateService->discoverWorkerManifest()
            : $templateService->defaultManifest();

        return view('leads.index', [
            'leads' => $query->latest('assigned_at')->paginate(20)->withQueryString(),
            'templates' => BroadcastTemplate::orderBy('id')->get(),
            'templateFeedBrands' => $templateManifest['brands'] ?? GadgetmartTemplateService::BRANDS,
            'templateFeedManifest' => $templateManifest,
            'templateFeedConfigured' => $templateService->isConfigured(),
            'pausedBatches' => $pausedBatches,
            'primaryGateway' => [
                'enabled' => $watzap->isBaileysEnabled(),
                'online' => ! empty($primaryStatus['online']),
                'phone' => $primaryStatus['phone'] ?? null,
            ],
            'broadcastGateway' => [
                'enabled' => $watzap->isBaileysBroadcastEnabled(),
                'online' => ! empty($broadcastStatus['online']),
                'phone' => $broadcastStatus['phone'] ?? null,
            ],
            'broadcastDevices' => $watzap->getBroadcastDevices($request->user()),
        ]);
    }

    public function download(Request $request): BinaryFileResponse
    {
        abort_if($request->user()?->isGuest() || ! $request->user()?->canAccessFeature('predictions_download'), 403, 'Akses terbatas: Anda tidak memiliki izin untuk mengunduh data leads.');

        $query = $this->buildFilteredQuery($request);

        $perBatch = 25000;
        $batch = max(1, (int) $request->integer('batch', 1));
        $offset = ($batch - 1) * $perBatch;

        $totalFiltered = (clone $query)->count();
        $query->latest('assigned_at')->skip($offset)->take($perBatch);

        $filename = 'leads-customer';
        if ($totalFiltered > $perBatch) {
            $filename .= '-batch-'.$batch;
        }
        $filename .= '-'.now()->format('Y-m-d').'.xlsx';

        $headers = [
            'Kode Pelanggan',
            'Nama Pelanggan',
            'No HP Konsumen',
            'Kode Item',
            'Kategori',
            'Nama Barang',
            'Klasifikasi',
            'Status',
            'Tanggal Masuk Lead',
        ];

        $rowsGenerator = function () use ($query) {
            foreach ($query->cursor() as $lead) {
                yield [
                    $lead->customer_vendor_code,
                    $lead->customer_vendor_name,
                    $lead->no_hp_customer,
                    $lead->item_code,
                    $lead->category,
                    $lead->dscription,
                    ucfirst($lead->classification ?? '-'),
                    $lead->status ?? '-',
                    $lead->assigned_at?->format('d-m-Y H:i') ?? '-',
                ];
            }
        };

        return FastXlsxWriter::download($filename, $headers, $rowsGenerator());
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $query = LeadCustomer::query()
            ->where('user_id', $request->user()->id)
            ->with('prediction');

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder->where('customer_vendor_code', 'like', '%'.$search.'%')
                    ->orWhere('customer_vendor_name', 'like', '%'.$search.'%')
                    ->orWhere('no_hp_customer', 'like', '%'.$search.'%')
                    ->orWhere('item_code', 'like', '%'.$search.'%')
                    ->orWhere('dscription', 'like', '%'.$search.'%');
            });
        }

        if ($classification = $request->string('classification')->toString()) {
            if (in_array($classification, ['tinggi', 'sedang', 'rendah', 'baru'], true)) {
                $query->where('classification', $classification);
            }
        }

        $phoneStatus = $request->string('phone_status')->toString();
        if (! in_array($phoneStatus, ['valid', 'invalid', 'missing'], true)) {
            $phoneStatus = '';
        }

        if ($phoneStatus === 'valid') {
            $query->whereNotNull('no_hp_customer')
                ->whereRaw("TRIM(no_hp_customer) <> ''")
                ->whereRaw("no_hp_customer LIKE '62%'")
                ->whereRaw('LENGTH(no_hp_customer) BETWEEN 10 AND 15')
                ->whereRaw(PhoneNumberSql::numericOnly());
        } elseif ($phoneStatus === 'invalid') {
            $query->whereNotNull('no_hp_customer')
                ->whereRaw("TRIM(no_hp_customer) <> ''")
                ->whereRaw(PhoneNumberSql::invalidWhatsApp());
        } elseif ($phoneStatus === 'missing') {
            $query->where(function ($builder) {
                $builder->whereNull('no_hp_customer')
                    ->orWhereRaw("TRIM(no_hp_customer) = ''");
            });
        }

        return $query;
    }

    public function assign(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->canAccessFeature('predictions_assign'), 403, 'Akses terbatas: Fitur Assign Leads Customer tidak diaktifkan untuk akun Anda.');
        $validated = $request->validate([
            'prediction_ids' => ['required', 'array', 'min:1'],
            'prediction_ids.*' => ['required', 'integer', 'distinct', 'exists:repeat_order_predictions,id'],
        ]);

        $assigned = 0;
        $predictions = RepeatOrderPrediction::query()
            ->visibleTo($request->user())
            ->whereIn('id', $validated['prediction_ids'])
            ->get();

        foreach ($predictions as $prediction) {
            LeadCustomer::query()->updateOrCreate([
                'user_id' => $request->user()->id,
                'repeat_order_prediction_id' => $prediction->id,
            ], [
                'customer_vendor_code' => $prediction->customer_vendor_code,
                'customer_vendor_name' => $prediction->customer_vendor_name,
                'no_hp_customer' => $prediction->no_hp_customer,
                'classification' => $prediction->classification,
                'item_code' => $prediction->item_code,
                'dscription' => $prediction->dscription,
                'status' => 'follow_up',
                'assigned_at' => now(),
            ]);
            $assigned++;
        }

        return redirect()->route('leads.index')->with(
            'success',
            $assigned.' pelanggan berhasil dipindahkan ke Leads Customer.',
        );
    }

    public function destroy(Request $request, LeadCustomer $lead): RedirectResponse
    {
        if ((int) $lead->user_id !== (int) $request->user()->id && ! $request->user()->isSuperAdmin()) {
            abort(403);
        }

        $customerName = $lead->customer_vendor_name ?: ($lead->customer_vendor_code ?: 'Lead');
        $predictionId = $lead->repeat_order_prediction_id;
        $lead->delete();

        if ($predictionId) {
            $this->cleanupOrphanedManualPredictions([(int) $predictionId]);
        }

        return redirect()->route('leads.index')->with(
            'success',
            'Lead "'.$customerName.'" berhasil dihapus dan dikembalikan ke Master Customer.'
        );
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lead_ids' => ['required_without:prediction_ids', 'array'],
            'lead_ids.*' => ['integer', 'exists:lead_customers,id'],
            'prediction_ids' => ['required_without:lead_ids', 'array'],
            'prediction_ids.*' => ['integer'],
        ]);

        $query = LeadCustomer::query();

        if (! $request->user()->isSuperAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        if (! empty($validated['lead_ids'])) {
            $query->whereIn('id', $validated['lead_ids']);
        } elseif (! empty($validated['prediction_ids'])) {
            $query->whereIn('repeat_order_prediction_id', $validated['prediction_ids']);
        }

        $predictionIds = (clone $query)
            ->whereNotNull('repeat_order_prediction_id')
            ->distinct()
            ->pluck('repeat_order_prediction_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $count = $query->delete();
        $this->cleanupOrphanedManualPredictions($predictionIds);

        return redirect()->route('leads.index')->with(
            'success',
            $count.' lead berhasil dihapus dan dikembalikan ke Master Customer.'
        );
    }

    /**
     * Hapus semua data Leads Customer milik pengguna (atau seluruh data sesuai filter aktif saat ini).
     */
    public function destroyAll(Request $request): RedirectResponse
    {
        abort_if(
            ! $request->user() || $request->user()->isGuest() || ! $request->user()->canAccessFeature('leads'),
            403,
            'Akses terbatas: Anda tidak memiliki izin untuk menghapus data Leads Customer.'
        );

        $query = $this->buildFilteredQuery($request);
        $predictionIds = (clone $query)
            ->reorder()
            ->whereNotNull('repeat_order_prediction_id')
            ->distinct()
            ->pluck('repeat_order_prediction_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $count = (clone $query)->delete();
        $this->cleanupOrphanedManualPredictions($predictionIds);

        $hasFilter = $request->filled('search') || $request->filled('classification') || $request->filled('phone_status');
        $message = $count > 0
            ? number_format($count, 0, ',', '.').($hasFilter ? ' lead sesuai filter' : ' seluruh data Leads Customer').' berhasil dihapus.'
            : 'Tidak ada data Leads Customer yang cocok untuk dihapus.';

        return redirect()->route('leads.index')->with($count > 0 ? 'success' : 'error', $message);
    }

    /**
     * Tambahkan data pelanggan baru (satuan, paste massal, atau file Excel/CSV) langsung ke Leads Customer untuk broadcast.
     */
    public function store(Request $request, WatzapService $watzap): RedirectResponse
    {
        abort_if(
            ! $request->user() || $request->user()->isGuest() || ! $request->user()->canAccessFeature('leads'),
            403,
            'Akses terbatas: Anda tidak memiliki izin untuk menambah data Leads Customer.'
        );

        $validated = $request->validate([
            'input_mode' => ['required', 'in:single,bulk,file'],
            'classification' => ['nullable', 'in:tinggi,sedang,rendah,baru'],
            'default_item' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['required_if:input_mode,single', 'nullable', 'string', 'max:50'],
            'item_name' => ['nullable', 'string', 'max:255'],
            'bulk_text' => ['required_if:input_mode,bulk', 'nullable', 'string', 'max:500000'],
            'import_file' => ['required_if:input_mode,file', 'nullable', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $mode = (string) $validated['input_mode'];
        $defaultClassification = (string) ($validated['classification'] ?? 'baru');
        $defaultItem = trim((string) ($validated['default_item'] ?? ''));

        $rawRows = match ($mode) {
            'single' => [[
                'name' => trim((string) ($validated['customer_name'] ?? '')),
                'phone' => trim((string) ($validated['phone'] ?? '')),
                'item' => trim((string) ($validated['item_name'] ?? $defaultItem)),
                'classification' => $defaultClassification,
            ]],
            'bulk' => $this->parseBulkTextRows((string) ($validated['bulk_text'] ?? ''), $defaultItem, $defaultClassification),
            'file' => $this->parseUploadedRows($request->file('import_file'), $defaultItem, $defaultClassification),
        };

        if ($rawRows === []) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Tidak ada baris data kontak yang ditemukan untuk diimpor.');
        }

        $stats = $this->persistLeadRows($rawRows, (int) $request->user()->id, $watzap, $mode);

        if ($stats['created'] === 0 && $stats['updated'] === 0) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Semua nomor yang dimasukkan tidak valid (pastikan format nomor Indonesia 08xx / 628xx dengan minimal 10 digit).');
        }

        $parts = [];
        if ($stats['created'] > 0) {
            $parts[] = "{$stats['created']} data lead baru ditambahkan & siap broadcast";
        }
        if ($stats['updated'] > 0) {
            $parts[] = "{$stats['updated']} nomor yang sudah ada diperbarui";
        }
        if ($stats['invalid'] > 0) {
            $parts[] = "{$stats['invalid']} baris tidak valid dilewati";
        }

        return redirect()->route('leads.index')->with('success', implode(', ', $parts).'.');
    }

    /**
     * Analisa & pratinjau kandidat data Keep berstatus LOSE yang layak ditarik ke Leads Broadcast.
     */
    public function previewLoseKeepLeads(Request $request, KeepLoseToLeadService $service, WatzapService $watzap): JsonResponse
    {
        abort_if(
            ! $request->user() || $request->user()->isGuest() || ! $request->user()->canAccessFeature('leads'),
            403,
            'Akses terbatas: Anda tidak memiliki izin untuk menganalisa data Leads.'
        );

        $filters = [
            'periode' => $request->query('periode', 'ALL'),
            'cabang' => $request->query('cabang', 'ALL'),
            'brand' => $request->query('brand', 'ALL'),
            'reason_segment' => $request->query('reason_segment', 'ALL'),
            'min_age_days' => (int) $request->query('min_age_days', 3),
            'cooldown_days' => (int) $request->query('cooldown_days', 7),
            'classification' => $request->query('classification', 'auto'),
        ];

        $options = $service->getFilterOptions();
        $analysis = $service->analyzeCandidates($filters, $watzap);

        return response()->json([
            'success' => true,
            'options' => $options,
            'stats' => $analysis['stats'],
            'preview' => $analysis['preview'],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Tarik kandidat Keep LOSE yang lolos filter & suppression ke antrean Leads Broadcast.
     */
    public function importLoseKeepLeads(Request $request, KeepLoseToLeadService $service, WatzapService $watzap): JsonResponse
    {
        abort_if(
            ! $request->user() || $request->user()->isGuest() || ! $request->user()->canAccessFeature('leads'),
            403,
            'Akses terbatas: Anda tidak memiliki izin untuk menambah data Leads.'
        );

        $validated = $request->validate([
            'periode' => ['nullable', 'string', 'max:50'],
            'cabang' => ['nullable', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:60'],
            'reason_segment' => ['nullable', 'in:ALL,all,harga,stok,kredit,no_respon,lainnya'],
            'min_age_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'cooldown_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'classification' => ['nullable', 'in:auto,tinggi,sedang,rendah,baru'],
        ]);

        $result = $service->importToLeads($validated, (int) $request->user()->id, $watzap);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Unduh contoh file template Excel untuk import data Leads Broadcast.
     */
    public function downloadImportTemplate(Request $request): BinaryFileResponse
    {
        abort_if(
            ! $request->user() || $request->user()->isGuest() || ! $request->user()->canAccessFeature('leads'),
            403,
            'Akses terbatas: Anda tidak memiliki izin mengunduh template import.'
        );

        return FastXlsxWriter::download(
            'template-input-leads-broadcast.xlsx',
            ['Nama Pelanggan', 'No HP WhatsApp', 'Produk / Item', 'Klasifikasi'],
            [
                ['Budi Santoso', '081234567890', 'iPhone 15 128GB', 'baru'],
                ['Siti Aminah', '6285151207273', 'Samsung Galaxy A55', 'tinggi'],
                ['Andi Wijaya', '08115115775', 'Realme C63', 'sedang'],
            ]
        );
    }

    /**
     * Parse input teks copy-paste multi-baris menjadi daftar baris kontak.
     *
     * @return list<array{name: string, phone: string, item: string, classification: string}>
     */
    private function parseBulkTextRows(string $text, string $defaultItem, string $defaultClassification): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $fields = $this->splitLineByDelimiter($trimmed);
            $parsed = $this->parseDelimitedFields($fields, $defaultItem, $defaultClassification);
            if ($parsed !== null) {
                $rows[] = $parsed;
            }
        }

        return $rows;
    }

    /**
     * Parse file unggahan (.xlsx, .xls, .csv, .txt) menjadi daftar baris kontak.
     *
     * @return list<array{name: string, phone: string, item: string, classification: string}>
     */
    private function parseUploadedRows(?UploadedFile $file, string $defaultItem, string $defaultClassification): array
    {
        if (! $file) {
            return [];
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $sheetRows = [];

        if (in_array($extension, ['csv', 'txt'], true)) {
            $content = file_get_contents($file->getRealPath());
            if ($content === false) {
                return [];
            }
            $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                $sheetRows[] = $this->splitLineByDelimiter($trimmed);
            }
        } else {
            try {
                $reader = IOFactory::createReaderForFile($file->getRealPath());
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($file->getRealPath());
                $sheetRows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
            } catch (Throwable) {
                return [];
            }
        }

        if ($sheetRows === []) {
            return [];
        }

        $firstRow = array_map(fn ($v): string => strtolower(trim((string) $v)), $sheetRows[0]);
        $colMap = $this->detectHeaderColumns($firstRow);
        $hasHeader = $colMap['phone'] !== null;
        $startIndex = $hasHeader ? 1 : 0;
        $rows = [];

        for ($i = $startIndex, $total = count($sheetRows); $i < $total; $i++) {
            $raw = array_map(fn ($v): string => trim((string) $v), $sheetRows[$i]);
            if (implode('', $raw) === '') {
                continue;
            }

            if ($hasHeader) {
                $phone = $raw[$colMap['phone']] ?? '';
                if ($phone === '') {
                    continue;
                }
                $name = $colMap['name'] !== null ? ($raw[$colMap['name']] ?? '') : '';
                $item = $colMap['item'] !== null ? ($raw[$colMap['item']] ?? '') : '';
                $cls = $colMap['classification'] !== null ? strtolower($raw[$colMap['classification']] ?? '') : '';

                $rows[] = [
                    'name' => $name,
                    'phone' => $phone,
                    'item' => $item !== '' ? $item : $defaultItem,
                    'classification' => in_array($cls, ['tinggi', 'sedang', 'rendah', 'baru'], true) ? $cls : $defaultClassification,
                ];
            } else {
                $parsed = $this->parseDelimitedFields($raw, $defaultItem, $defaultClassification);
                if ($parsed !== null) {
                    $rows[] = $parsed;
                }
            }
        }

        return $rows;
    }

    /**
     * Pecah satu baris teks menggunakan delimiter tab, pipe, titik koma, atau koma.
     *
     * @return list<string>
     */
    private function splitLineByDelimiter(string $line): array
    {
        foreach (["\t", '|', ';', ','] as $delimiter) {
            if (str_contains($line, $delimiter)) {
                return array_map(fn (string $part): string => trim($part, " \t\"'"), explode($delimiter, $line));
            }
        }

        return [trim($line, " \t\"'")];
    }

    /**
     * Inferensi otomatis posisi kolom nomor HP, nama, dan produk pada baris tanpa header.
     *
     * @param  list<string>  $fields
     * @return array{name: string, phone: string, item: string, classification: string}|null
     */
    private function parseDelimitedFields(array $fields, string $defaultItem, string $defaultClassification): ?array
    {
        $cleanFields = array_values(array_filter($fields, fn (string $v): bool => $v !== ''));
        if ($cleanFields === []) {
            return null;
        }

        $phoneIndex = null;
        foreach ($cleanFields as $idx => $value) {
            $digits = preg_replace('/[^0-9]/', '', $value) ?? '';
            $stripped = preg_replace('/[\s\-\+\(\)\.]/', '', $value) ?? '';
            if (strlen($digits) >= 9 && strlen($digits) <= 16 && preg_match('/^[0-9]+$/', $stripped)) {
                $phoneIndex = $idx;
                break;
            }
        }

        if ($phoneIndex === null) {
            $phoneIndex = 0;
        }

        $phone = $cleanFields[$phoneIndex] ?? '';
        $others = [];
        foreach ($cleanFields as $idx => $value) {
            if ($idx !== $phoneIndex) {
                $others[] = $value;
            }
        }

        $name = $others[0] ?? '';
        $item = $others[1] ?? $defaultItem;
        $cls = strtolower($others[2] ?? '');

        return [
            'name' => $name,
            'phone' => $phone,
            'item' => $item !== '' ? $item : $defaultItem,
            'classification' => in_array($cls, ['tinggi', 'sedang', 'rendah', 'baru'], true) ? $cls : $defaultClassification,
        ];
    }

    /**
     * Deteksi indeks kolom berdasarkan nama header umum pada Excel/CSV.
     *
     * @param  list<string>  $headers
     * @return array{name: int|null, phone: int|null, item: int|null, classification: int|null}
     */
    private function detectHeaderColumns(array $headers): array
    {
        $map = ['name' => null, 'phone' => null, 'item' => null, 'classification' => null];

        foreach ($headers as $idx => $header) {
            if ($header === '') {
                continue;
            }
            if ($map['phone'] === null && preg_match('/\b(hp|wa|whatsapp|phone|telp|telepon|nomor|no_hp|no hp)\b/', $header)) {
                $map['phone'] = $idx;
            } elseif ($map['name'] === null && preg_match('/\b(nama|name|pelanggan|customer|konsumen)\b/', $header)) {
                $map['name'] = $idx;
            } elseif ($map['item'] === null && preg_match('/\b(item|produk|product|barang|unit|promo)\b/', $header)) {
                $map['item'] = $idx;
            } elseif ($map['classification'] === null && preg_match('/\b(klasifikasi|classification|kategori|prioritas)\b/', $header)) {
                $map['classification'] = $idx;
            }
        }

        return $map;
    }

    /**
     * Simpan baris kontak valid ke RepeatOrderPrediction & LeadCustomer secara batch tanpa duplikasi nomor HP.
     *
     * @param  list<array{name: string, phone: string, item: string, classification: string}>  $rawRows
     * @return array{created: int, updated: int, invalid: int}
     */
    private function persistLeadRows(array $rawRows, int $userId, WatzapService $watzap, string $inputMode = 'single'): array
    {
        $created = 0;
        $updated = 0;
        $invalid = 0;
        $normalizedEntries = [];

        foreach ($rawRows as $row) {
            $normalizedPhone = $watzap->normalizePhone($row['phone']);
            if ($normalizedPhone === null) {
                $invalid++;
                continue;
            }

            // Hindari duplikat dalam satu unggahan yang sama
            $normalizedEntries[$normalizedPhone] = [
                'name' => $row['name'],
                'phone' => $normalizedPhone,
                'item' => $row['item'],
                'classification' => $row['classification'],
            ];
        }

        if ($normalizedEntries === []) {
            return ['created' => 0, 'updated' => 0, 'invalid' => $invalid];
        }

        $codePrefix = match ($inputMode) {
            'single' => 'INM',
            'bulk' => 'INP',
            'file' => 'INX',
            default => 'INM',
        };
        $dayPrefix = "{$codePrefix}-".now()->format('dmY').'-';

        DB::transaction(function () use ($normalizedEntries, $userId, $dayPrefix, &$created, &$updated): void {
            $phones = array_keys($normalizedEntries);
            $existingLeads = LeadCustomer::where('user_id', $userId)
                ->whereIn('no_hp_customer', $phones)
                ->get()
                ->keyBy('no_hp_customer');

            $existingPredictions = RepeatOrderPrediction::whereIn('no_hp_customer', $phones)
                ->get()
                ->keyBy('no_hp_customer');

            $nextSequence = $this->resolveNextDailyCodeSequence($dayPrefix);

            foreach ($normalizedEntries as $phone => $entry) {
                $cleanName = $entry['name'] !== '' ? $entry['name'] : 'Pelanggan';
                $cleanItem = $entry['item'] !== '' ? $entry['item'] : 'Penawaran Promo Gadgetmart';
                $itemCode = $entry['item'] !== '' ? Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9.\-_]/', '-', $entry['item']) ?? 'BROADCAST', 32, '')) : 'BROADCAST';
                $existingLead = $existingLeads->get($phone);

                if ($existingLead) {
                    $existingLead->update([
                        'customer_vendor_name' => $entry['name'] !== '' ? $cleanName : $existingLead->getRawOriginal('customer_vendor_name'),
                        'item_code' => $entry['item'] !== '' ? $itemCode : $existingLead->item_code,
                        'dscription' => $entry['item'] !== '' ? $cleanItem : $existingLead->dscription,
                        'classification' => $entry['classification'],
                        'status' => 'follow_up',
                        'assigned_at' => now(),
                    ]);
                    if ($existingLead->prediction) {
                        $existingLead->prediction->update([
                            'customer_vendor_name' => $entry['name'] !== '' ? $cleanName : $existingLead->prediction->getRawOriginal('customer_vendor_name'),
                            'dscription' => $entry['item'] !== '' ? $cleanItem : $existingLead->prediction->dscription,
                        ]);
                    }
                    $updated++;
                    continue;
                }

                $prediction = $existingPredictions->get($phone);
                if (! $prediction) {
                    $generatedCode = $dayPrefix.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
                    $nextSequence++;

                    $prediction = RepeatOrderPrediction::create([
                        'cross_selling_import_id' => null,
                        'customer_vendor_code' => $generatedCode,
                        'customer_vendor_name' => $cleanName,
                        'no_hp_customer' => $phone,
                        'item_code' => $itemCode,
                        'dscription' => $cleanItem,
                        'classification' => $entry['classification'],
                        'transaction_count' => 0,
                        'total_quantity' => 0,
                        'total_value' => 0,
                        'confidence' => 0,
                    ]);
                    $existingPredictions->put($phone, $prediction);
                }

                LeadCustomer::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'repeat_order_prediction_id' => $prediction->id,
                    ],
                    [
                        'customer_vendor_code' => $prediction->customer_vendor_code,
                        'customer_vendor_name' => $entry['name'] !== '' ? $cleanName : ($prediction->getRawOriginal('customer_vendor_name') ?: $cleanName),
                        'no_hp_customer' => $phone,
                        'classification' => $entry['classification'],
                        'item_code' => $entry['item'] !== '' ? $itemCode : ($prediction->item_code ?: $itemCode),
                        'dscription' => $entry['item'] !== '' ? $cleanItem : ($prediction->dscription ?: $cleanItem),
                        'status' => 'follow_up',
                        'assigned_at' => now(),
                    ]
                );
                $created++;
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'invalid' => $invalid,
        ];
    }

    /**
     * Ambil nomor urut berikutnya untuk prefix kode lead harian (mis. INM-10122026-001).
     */
    private function resolveNextDailyCodeSequence(string $dayPrefix): int
    {
        $maxSeq = 0;
        $codes = RepeatOrderPrediction::where('customer_vendor_code', 'like', $dayPrefix.'%')
            ->pluck('customer_vendor_code')
            ->merge(
                LeadCustomer::where('customer_vendor_code', 'like', $dayPrefix.'%')
                    ->pluck('customer_vendor_code')
            );

        foreach ($codes as $code) {
            if (preg_match('/-(\d+)$/', (string) $code, $matches)) {
                $maxSeq = max($maxSeq, (int) $matches[1]);
            }
        }

        return $maxSeq + 1;
    }

    /**
     * Bersihkan data prediksi dummy hasil input manual Leads Customer jika sudah tidak dirujuk lead atau laporan broadcast lain.
     *
     * @param  list<int>  $predictionIds
     */
    private function cleanupOrphanedManualPredictions(array $predictionIds): void
    {
        if ($predictionIds === []) {
            return;
        }

        foreach (array_chunk(array_values(array_unique($predictionIds)), 400) as $chunk) {
            RepeatOrderPrediction::query()
                ->whereIn('id', $chunk)
                ->whereNull('cross_selling_import_id')
                ->where(function (Builder $q): void {
                    $q->where('customer_vendor_code', 'like', 'LEAD-%')
                        ->orWhere('customer_vendor_code', 'like', 'IN-%')
                        ->orWhere('customer_vendor_code', 'like', 'INM-%')
                        ->orWhere('customer_vendor_code', 'like', 'INP-%')
                        ->orWhere('customer_vendor_code', 'like', 'INX-%')
                        ->orWhere('customer_vendor_code', 'like', 'KPL-%');
                })
                ->whereNotExists(function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('lead_customers')
                        ->whereColumn('lead_customers.repeat_order_prediction_id', 'repeat_order_predictions.id');
                })
                ->whereNotExists(function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('broadcast_reports')
                        ->whereColumn('broadcast_reports.repeat_order_prediction_id', 'repeat_order_predictions.id');
                })
                ->delete();
        }
    }
}
