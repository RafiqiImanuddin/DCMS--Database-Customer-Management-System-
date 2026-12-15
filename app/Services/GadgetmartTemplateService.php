<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class GadgetmartTemplateService
{
    /**
     * Supported brand keys provided by template.gadgetmart.workers.dev.
     *
     * @var list<string>
     */
    public const BRANDS = [
        'xiaomi',
        'infinix',
        'vivo',
        'motorola',
        'samsung',
        'lenovo',
        'huawei',
        'tecno',
        'realme',
        'itel',
        'iqoo',
    ];

    /**
     * Static poster asset paths hosted on template.gadgetmart.workers.dev.
     *
     * @var list<string>
     */
    public const STATIC_POSTER_ASSETS = [
        '/promo-bg.png',
        '/promo-bg-new.jpg',
        '/promo-bg-purple.jpg',
        '/promo-bg-red.jpg',
        '/promo-bg-stars.jpg',
        '/promo-bg-flower.jpg',
        '/promo-logo.png',
        '/promo-stok.png',
        '/promo-header.png',
    ];

    public function baseUrl(): string
    {
        return rtrim((string) config('services.gadgetmart_template.base_url', 'https://template.gadgetmart.workers.dev'), '/');
    }

    public function apiKey(): string
    {
        return trim((string) config('services.gadgetmart_template.api_key', ''));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '';
    }

    /**
     * Discover live Worker configuration (brand list, poster themes, static image assets,
     * footer disclaimer, card header accent color, and asset fingerprint) from `app.js` and HTML.
     * Falls back seamlessly to static defaults if the Worker is offline or unchanged.
     *
     * @return array{
     *     brands: list<string>,
     *     poster_themes: list<array{key: string, label: string, path: string, url: string}>,
     *     poster_assets: array<string, string>,
     *     footer_disclaimer: string,
     *     card_header_color: string,
     *     fingerprint: string,
     *     synced_at: ?string,
     *     from_remote: bool
     * }
     */
    public function discoverWorkerManifest(bool $refresh = false): array
    {
        $cacheKey = 'gadgetmart_template_worker_manifest_v1';
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['brands'])) {
            return $cached;
        }

        $manifest = $this->defaultManifest();
        $baseUrl = $this->baseUrl();

        if ($baseUrl === '') {
            return $manifest;
        }

        $appJsBody = '';
        $htmlBody = '';
        $etag = '';

        try {
            $jsResponse = Http::timeout(8)->get($baseUrl . '/app.js');
            if ($jsResponse->successful()) {
                $appJsBody = (string) $jsResponse->body();
                $etag = trim((string) ($jsResponse->header('ETag') ?: $jsResponse->header('Last-Modified') ?: ''));
            }
        } catch (Throwable) {
            // Gunakan fallback default bila Worker sementara unreachable
        }

        if ($appJsBody === '' || ! str_contains($appJsBody, 'ALL_BRANDS')) {
            try {
                $htmlResponse = Http::timeout(8)->get($baseUrl . '/');
                if ($htmlResponse->successful()) {
                    $htmlBody = (string) $htmlResponse->body();
                }
            } catch (Throwable) {
                // Ignore HTML fallback failure
            }
        }

        $combinedSource = $appJsBody . "\n" . $htmlBody;
        if (trim($combinedSource) !== '') {
            $brands = $this->extractBrandsFromWorkerSource($appJsBody, $htmlBody);
            if (! empty($brands)) {
                $manifest['brands'] = $brands;
            }

            $themes = $this->extractPosterThemesFromWorkerSource($appJsBody);
            if (! empty($themes)) {
                $manifest['poster_themes'] = $themes;
            }

            $assets = $this->extractPosterAssetsFromWorkerSource($appJsBody, $themes);
            if (! empty($assets)) {
                $manifest['poster_assets'] = array_merge($manifest['poster_assets'], $assets);
            }

            if (preg_match('/const\s+footerText\s*=\s*[\'"]([^\'"]+)[\'"]/', $appJsBody, $fm)) {
                $footer = trim((string) $fm[1]);
                if ($footer !== '') {
                    $manifest['footer_disclaimer'] = $footer;
                }
            }

            if (preg_match('/drawCardYellowHeader[\s\S]{0,250}fillStyle\s*=\s*[\'"](#[0-9a-fA-F]{3,8})[\'"]/', $appJsBody, $cm)) {
                $manifest['card_header_color'] = (string) $cm[1];
            }

            $manifest['fingerprint'] = substr(sha1($etag . '|' . ($appJsBody !== '' ? $appJsBody : $htmlBody)), 0, 12);
            $manifest['synced_at'] = now()->toIso8601String();
            $manifest['from_remote'] = true;

            Cache::put($cacheKey, $manifest, now()->addMinutes(15));
        }

        return $manifest;
    }

    /**
     * Build the baseline manifest for offline/test fallback.
     *
     * @return array{
     *     brands: list<string>,
     *     poster_themes: list<array{key: string, label: string, path: string, url: string}>,
     *     poster_assets: array<string, string>,
     *     footer_disclaimer: string,
     *     card_header_color: string,
     *     fingerprint: string,
     *     synced_at: ?string,
     *     from_remote: bool
     * }
     */
    public function defaultManifest(): array
    {
        $themes = [
            $this->buildThemeEntry('/promo-bg-new.jpg', 'Tema Biru'),
            $this->buildThemeEntry('/promo-bg-purple.jpg', 'Tema Ungu'),
            $this->buildThemeEntry('/promo-bg-red.jpg', 'Tema Merah'),
            $this->buildThemeEntry('/promo-bg-stars.jpg', 'Tema Stars'),
            $this->buildThemeEntry('/promo-bg-flower.jpg', 'Tema Flower'),
        ];

        $posterAssets = [
            'logo' => $this->proxyPhotoRoute('/promo-logo.png'),
            'stok' => $this->proxyPhotoRoute('/promo-stok.png'),
            'header' => $this->proxyPhotoRoute('/promo-header.png'),
            'bg_legacy' => $this->proxyPhotoRoute('/promo-bg.png'),
        ];
        foreach ($themes as $theme) {
            $posterAssets[$theme['key']] = $theme['url'];
        }

        return [
            'brands' => self::BRANDS,
            'poster_themes' => $themes,
            'poster_assets' => $posterAssets,
            'footer_disclaimer' => 'HARGA DAN PROMO DISINI DAPAT BERUBAH SEWAKTU-WAKTU, WAJIB KONFIRMASI TERLEBIH DULU SEBELUM DATANG MEMBELI',
            'card_header_color' => '#fde047',
            'fingerprint' => 'default',
            'synced_at' => null,
            'from_remote' => false,
        ];
    }

    /**
     * Fetch normalized product captions and photo paths for a supported brand.
     *
     * @return array{
     *     ok: bool,
     *     source_label: ?string,
     *     products: list<array<string, mixed>>,
     *     error: ?string,
     *     schema_mode: string,
     *     schema_warning: ?string,
     *     manifest: array<string, mixed>
     * }
     */
    public function fetchBrandProducts(string $brand, bool $refresh = false): array
    {
        $manifest = $this->discoverWorkerManifest($refresh);
        $allowedBrands = ! empty($manifest['brands']) ? $manifest['brands'] : self::BRANDS;
        $normalizedBrand = strtolower(trim($brand));

        if (! in_array($normalizedBrand, $allowedBrands, true)) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => 'Brand tidak termasuk daftar API template.',
                'schema_mode' => 'error',
                'schema_warning' => null,
                'manifest' => $manifest,
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => 'GADGETMART_TEMPLATE_API_KEY belum dikonfigurasi di .env server.',
                'schema_mode' => 'error',
                'schema_warning' => null,
                'manifest' => $manifest,
            ];
        }

        $fingerprint = (string) ($manifest['fingerprint'] ?? 'default');
        $cacheKey = 'gadgetmart_template_brand_v7_' . $fingerprint . '_' . $normalizedBrand;
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            $cached['manifest'] = $manifest;

            return $cached;
        }

        $response = Http::timeout(15)
            ->withHeaders(['x-api-key' => $this->apiKey()])
            ->get($this->baseUrl() . '/api/default', [
                'brand' => $normalizedBrand,
            ]);

        if (! $response->successful()) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => 'Gagal mengambil data template (HTTP ' . $response->status() . ').',
                'schema_mode' => 'error',
                'schema_warning' => null,
                'manifest' => $manifest,
            ];
        }

        $payload = $response->json();
        if (! is_array($payload) || empty($payload['ok'])) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => (string) ($payload['error'] ?? 'Respons API template tidak valid.'),
                'schema_mode' => 'error',
                'schema_warning' => null,
                'manifest' => $manifest,
            ];
        }

        $products = [];
        $hasStructuredCount = 0;
        $hasParsedCaptionCount = 0;
        $hasRawFallbackCount = 0;

        foreach (($payload['products'] ?? []) as $item) {
            if (! is_array($item) || ! empty($item['rejected'])) {
                continue;
            }
            $caption = trim((string) ($item['caption'] ?? ''));
            $name = trim((string) ($item['namaProduk'] ?? ($item['raw']['PRODUCT_NAME'] ?? '')));
            if ($caption === '' && $name === '') {
                continue;
            }

            $hadStructuredFields = trim((string) ($item['hargaNormalStr'] ?? '')) !== ''
                || trim((string) ($item['hargaPromoStr'] ?? '')) !== ''
                || trim((string) ($item['teksPromo'] ?? '')) !== ''
                || trim((string) ($item['photoUrl'] ?? '')) !== ''
                || trim((string) ($item['promoImageUrl'] ?? '')) !== '';

            $parsedFromCaption = $this->parseProductDetailsFromCaption($caption);
            $mergedItem = $item;
            if (trim((string) ($mergedItem['hargaNormalStr'] ?? '')) === '' && $parsedFromCaption['harga_normal'] !== '') {
                $mergedItem['hargaNormalStr'] = $parsedFromCaption['harga_normal'];
            }
            if (trim((string) ($mergedItem['hargaPromoStr'] ?? '')) === '' && $parsedFromCaption['harga_promo'] !== '') {
                $mergedItem['hargaPromoStr'] = $parsedFromCaption['harga_promo'];
            }
            if (! isset($mergedItem['hasPriceDiff']) && $parsedFromCaption['has_price_diff']) {
                $mergedItem['hasPriceDiff'] = true;
            }
            if (trim((string) ($mergedItem['teksPromo'] ?? '')) === '' && $parsedFromCaption['promo_text'] !== '') {
                $mergedItem['teksPromo'] = $parsedFromCaption['promo_text'];
            }

            $parsedAnyPriceOrPromo = trim((string) ($mergedItem['hargaNormalStr'] ?? '')) !== ''
                || trim((string) ($mergedItem['hargaPromoStr'] ?? '')) !== ''
                || trim((string) ($mergedItem['teksPromo'] ?? '')) !== '';

            if ($hadStructuredFields) {
                $hasStructuredCount++;
            } elseif ($parsedAnyPriceOrPromo) {
                $hasParsedCaptionCount++;
            } else {
                $hasRawFallbackCount++;
            }

            $promoPosterPath = $this->sanitizePhotoPath((string) ($mergedItem['promoImageUrl'] ?? ''));
            $photoPath = $promoPosterPath ?? $this->sanitizePhotoPath((string) ($mergedItem['photoUrl'] ?? ''));
            $promoPeriod = $this->extractPromoPeriod($mergedItem);
            if ($promoPeriod !== '') {
                $mergedItem['periode'] = $promoPeriod;
            }
            $displayName = $name !== '' ? $name : 'Produk';
            [$baseName, $variantLabel] = $this->splitProductBaseAndVariant($displayName);
            $products[] = [
                'name' => $displayName,
                'base_name' => $baseName,
                'variant_label' => $variantLabel,
                'harga_normal' => trim((string) ($mergedItem['hargaNormalStr'] ?? '')),
                'harga_promo' => trim((string) ($mergedItem['hargaPromoStr'] ?? '')),
                'has_price_diff' => ! empty($mergedItem['hasPriceDiff']),
                'promo_text' => trim((string) ($mergedItem['teksPromo'] ?? '')),
                'promo_period' => $promoPeriod,
                'caption' => $caption,
                'formatted_caption' => $this->formatBroadcastCaptionFromProduct($mergedItem),
                'photo_path' => $photoPath,
                'is_ready_poster' => $promoPosterPath !== null,
                'proxy_photo_url' => $photoPath !== null
                    ? $this->proxyPhotoRoute($photoPath)
                    : null,
            ];
        }

        $schemaMode = 'caption_parsed';
        $schemaWarning = null;
        if (! empty($products)) {
            if ($hasStructuredCount > 0) {
                $schemaMode = 'structured';
            } elseif ($hasParsedCaptionCount === 0 && $hasRawFallbackCount > 0) {
                $schemaMode = 'raw_fallback';
                $schemaWarning = 'Format caption dari web template berubah; menampilkan teks asli Worker sebagai fallback.';
            }
        }

        $totalRows = (int) ($payload['totalRows'] ?? count($products));
        $result = [
            'ok' => true,
            'source_label' => $payload['sourceLabel'] ?? (strtoupper($normalizedBrand) . ' (' . $totalRows . ' produk)'),
            'products' => $products,
            'error' => null,
            'schema_mode' => $schemaMode,
            'schema_warning' => $schemaWarning,
            'manifest' => $manifest,
        ];

        Cache::put($cacheKey, $result, now()->addMinutes(10));

        return $result;
    }

    /**
     * Build a concise, persuasive WhatsApp broadcast message from a template product entry,
     * including the mandatory Gadgetmart Official greeting, official contacts, and Sinar Jaya notice.
     *
     * @param  array<string, mixed>  $item
     */
    public function formatBroadcastCaptionFromProduct(array $item): string
    {
        $name = trim((string) ($item['namaProduk'] ?? ''));
        $rawCaption = trim((string) ($item['caption'] ?? ''));
        if ($name === '') {
            return $this->formatBroadcastCaption($rawCaption);
        }

        $hargaNormal = ltrim(trim((string) ($item['hargaNormalStr'] ?? '')), 'Rp ');
        $hargaPromo = ltrim(trim((string) ($item['hargaPromoStr'] ?? '')), 'Rp ');
        $promoText = trim((string) ($item['teksPromo'] ?? ''));
        $promoPeriod = $this->extractPromoPeriod($item);

        // Jika Worker mengubah format total sehingga harga dan bonus tidak terdeteksi sama sekali,
        // tetap teruskan caption asli Worker agar tidak kehilangan informasi promo.
        if ($hargaNormal === '' && $hargaPromo === '' && $promoText === '' && $rawCaption !== '') {
            $fallbackText = $rawCaption;
            if ($promoPeriod !== '' && stripos($fallbackText, $promoPeriod) === false) {
                $fallbackText .= "\n\n🗓️ Periode Promo: *{$promoPeriod}*";
            }

            return $this->formatBroadcastCaption($fallbackText);
        }

        $details = ["🔥 *{$name}*"];

        $hasDiscount = ! empty($item['hasPriceDiff']) && $hargaNormal !== '' && $hargaPromo !== '' && $hargaNormal !== $hargaPromo;
        if ($hasDiscount) {
            $details[] = "💸 Harga Spesial: ~Rp {$hargaNormal}~ ➜ *Rp {$hargaPromo}* _(Garansi Resmi Indonesia)_";
        } elseif ($hargaPromo !== '' || $hargaNormal !== '') {
            $price = $hargaPromo !== '' ? $hargaPromo : $hargaNormal;
            $details[] = "💸 Harga: *Rp {$price}* _(Garansi Resmi Indonesia)_";
        }

        $hasPromo = ! in_array(strtolower($promoText), ['', '0', '-', 'null', 'none', 'tidak ada'], true);
        if ($hasPromo) {
            $details[] = "🎁 Bonus Eksklusif: *{$promoText}*";
            $details[] = '⏳ Kuota terbatas *2 orang pertama/hari* (khusus Cash/Debit)';
        } else {
            $details[] = '✅ Unit ready & Garansi Resmi!';
        }

        if ($promoPeriod !== '') {
            $details[] = "🗓️ Periode Promo: *{$promoPeriod}*";
        }

        $body = "Lagi incar gadget baru? Ada penawaran spesial nih buat kaka 👇\n\n"
            . implode("\n", $details)
            . "\n\nJangan sampai kelewatan ya kak! Balas chat ini sekarang biar langsung mimin amankan unit & promonya 🙌";

        return $this->formatBroadcastCaption($body);
    }

    /**
     * Wrap any copy body with the mandatory Gadgetmart Official greeting,
     * official contact numbers, and anti-fraud bank transfer notice.
     */
    public function formatBroadcastCaption(string $rawCaption): string
    {
        $caption = trim($rawCaption);
        $greeting = 'Hallo kaka, kami dari Gadgetmart Official ✨';
        $footer = "───────────────\n"
            . "📲 *Kontak Resmi Gadgetmart:*\n"
            . "08115115775 atau 085151207273\n"
            . '⚠️ _Hindari transaksi/transfer ke rekening pribadi atau selain atas nama *Sinar Jaya*._';

        $hasGreeting = stripos($caption, 'kami dari gadgetmart official') !== false;
        $hasFooter = str_contains($caption, '08115115775') && stripos($caption, 'Sinar Jaya') !== false;

        $parts = [];
        if (! $hasGreeting) {
            $parts[] = $greeting;
        }
        if ($caption !== '') {
            $parts[] = $caption;
        }
        if (! $hasFooter) {
            $parts[] = $footer;
        }

        return implode("\n\n", $parts);
    }

    /**
     * Download binary image bytes from Worker `/api/photo-file` endpoint using the static API key.
     *
     * @return ?array{content: string, mime_type: string, filename: string}
     */
    public function fetchPhotoBinary(string $rawPhotoPath): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $safePath = $this->sanitizePhotoPath($rawPhotoPath);
        if ($safePath === null) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withHeaders(['x-api-key' => $this->apiKey()])
                ->get($this->baseUrl() . $safePath);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        if (! str_starts_with($contentType, 'image/')) {
            return null;
        }

        $ext = match (true) {
            str_contains($contentType, 'png') => 'png',
            str_contains($contentType, 'webp') => 'webp',
            str_contains($contentType, 'gif') => 'gif',
            default => 'jpg',
        };

        $query = [];
        parse_str((string) parse_url($safePath, PHP_URL_QUERY), $query);
        $rawKey = (string) ($query['product'] ?? $query['key'] ?? 'template-product');
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $rawKey) ?: 'template-product';

        return [
            'content' => $response->body(),
            'mime_type' => explode(';', $contentType)[0],
            'filename' => trim($slug, '-') . '.' . $ext,
        ];
    }

    /**
     * Allow only safe relative `/api/photo-file?...` paths on the configured Workers host.
     */
    public function sanitizePhotoPath(string $rawPath): ?string
    {
        $trimmed = trim($rawPath);
        if ($trimmed === '') {
            return null;
        }

        // Accept relative `/api/photo-file?...` or our own `/broadcasts/template-feed/photo?path=...`
        if (str_contains($trimmed, '/broadcasts/template-feed/photo')) {
            $query = [];
            parse_str((string) parse_url($trimmed, PHP_URL_QUERY), $query);
            $trimmed = (string) ($query['path'] ?? '');
        } elseif (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $path = (string) parse_url($trimmed, PHP_URL_PATH);
            $q = (string) parse_url($trimmed, PHP_URL_QUERY);
            $trimmed = $path . ($q !== '' ? '?' . $q : '');
        }

        if (
            ! str_starts_with($trimmed, '/api/photo-file?')
            && ! str_starts_with($trimmed, '/api/promo-image?')
            && ! $this->isAllowedStaticPosterAsset($trimmed)
        ) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Extract structured price and bonus/gift details from Worker's read-only caption string
     * when newer Worker versions omit raw price/promo JSON fields for `x-api-key` callers.
     *
     * @return array{harga_normal: string, harga_promo: string, has_price_diff: bool, promo_text: string}
     */
    public function parseProductDetailsFromCaption(string $caption): array
    {
        $hargaNormal = '';
        $hargaPromo = '';
        $hasPriceDiff = false;
        $promoText = '';

        if (preg_match('/(?:dari\s+harga|turun\s+(?:harga\s+)?dari)\s+(?:Rp\.?\s*)?([\d.,]+)\s+(?:jadi|menjadi|ke)\s+(?:Rp\.?\s*)?([\d.,]+)/iu', $caption, $m)) {
            $hargaNormal = trim($m[1], " .,");
            $hargaPromo = trim($m[2], " .,");
            $hasPriceDiff = $hargaNormal !== '' && $hargaPromo !== '' && $hargaNormal !== $hargaPromo;
        } elseif (preg_match('/(?:ada\s+di|harga\s+spesial(?:\s+di)?|harga(?:\s+promo)?\s*:?)\s+(?:Rp\.?\s*)?([\d]{1,3}(?:[.,]\d{3})+)/iu', $caption, $m)) {
            $hargaNormal = trim($m[1], " .,");
            $hargaPromo = $hargaNormal;
        }

        if (preg_match('/(?:hadiah\s+berikut|bonus\s+berikut|bonus|hadiah|free)\s*:\s*\R*(.*?)(?:\R\s*(?:promonya\s+untuk|Berminat\s+kaka|note\s*:)|\z)/ius', $caption, $gm)) {
            $rawBlock = trim($gm[1]);
            $lines = array_values(array_filter(array_map(static function (string $line): string {
                $clean = preg_replace('/^[🎁•\-\s]+/u', '', trim($line)) ?? '';

                return rtrim($clean, " \t\n\r\0\x0B.");
            }, preg_split('/\R+/', $rawBlock) ?: []), static fn (string $line): bool => $line !== ''));

            if (! empty($lines)) {
                $promoText = implode(' • ', $lines);
            }
        }

        return [
            'harga_normal' => $hargaNormal,
            'harga_promo' => $hargaPromo,
            'has_price_diff' => $hasPriceDiff,
            'promo_text' => $promoText,
        ];
    }

    /**
     * Check whether the path matches a safe Worker poster image asset (either static default
     * or discovered dynamically from the live Worker script).
     */
    private function isAllowedStaticPosterAsset(string $path): bool
    {
        if (str_contains($path, '..')) {
            return false;
        }

        if (in_array($path, self::STATIC_POSTER_ASSETS, true)) {
            return true;
        }

        return (bool) preg_match('/^\/promo-[a-z0-9_-]+\.(?:png|jpe?g|webp)$/i', $path);
    }

    /**
     * @return list<string>
     */
    private function extractBrandsFromWorkerSource(string $appJsBody, string $htmlBody): array
    {
        $brands = [];

        if (preg_match('/ALL_BRANDS\s*=\s*\[(.*?)\]/s', $appJsBody, $m)) {
            if (preg_match_all('/[\'"]([a-z0-9_-]+)[\'"]/i', $m[1], $bm)) {
                foreach ($bm[1] as $brand) {
                    $norm = strtolower(trim($brand));
                    if ($norm !== '' && ! in_array($norm, $brands, true)) {
                        $brands[] = $norm;
                    }
                }
            }
        }

        if (empty($brands) && $htmlBody !== '') {
            if (preg_match_all('/<button[^>]*data-brand=[\'"]([a-z0-9_-]+)[\'"][^>]*>/i', $htmlBody, $hm)) {
                foreach ($hm[0] as $idx => $tag) {
                    if (stripos($tag, 'disabled') !== false) {
                        continue;
                    }
                    $norm = strtolower(trim($hm[1][$idx]));
                    if ($norm !== '' && ! in_array($norm, $brands, true)) {
                        $brands[] = $norm;
                    }
                }
            }
        }

        return $brands;
    }

    /**
     * @return list<array{key: string, label: string, path: string, url: string}>
     */
    private function extractPosterThemesFromWorkerSource(string $appJsBody): array
    {
        if (! preg_match_all('/(\/promo-bg(?:-[a-z0-9_-]+)?\.(?:jpg|jpeg|png|webp))/i', $appJsBody, $matches)) {
            return [];
        }

        $labelMap = [
            'bg_new' => 'Tema Biru',
            'bg_purple' => 'Tema Ungu',
            'bg_red' => 'Tema Merah',
            'bg_stars' => 'Tema Stars',
            'bg_flower' => 'Tema Flower',
            'bg' => 'Tema Klasik',
        ];

        $themes = [];
        $seenPaths = [];

        foreach ($matches[1] as $path) {
            if (isset($seenPaths[$path])) {
                continue;
            }
            $seenPaths[$path] = true;

            // Let /promo-bg.png stay as fallback unless no other theme exists
            if ($path === '/promo-bg.png' && count($matches[1]) > 1) {
                continue;
            }

            $entry = $this->buildThemeEntry($path, '');
            $entry['label'] = $labelMap[$entry['key']] ?? ('Tema ' . ucfirst(str_replace(['bg_', '_'], ['', ' '], $entry['key'])));
            $themes[] = $entry;
        }

        usort($themes, static fn (array $a, array $b): int => ($b['key'] === 'bg_new') <=> ($a['key'] === 'bg_new'));

        return $themes;
    }

    /**
     * @param  list<array{key: string, label: string, path: string, url: string}>  $themes
     * @return array<string, string>
     */
    private function extractPosterAssetsFromWorkerSource(string $appJsBody, array $themes): array
    {
        $assets = [];
        foreach ($themes as $theme) {
            $assets[$theme['key']] = $theme['url'];
        }

        if (preg_match('/(\/promo-logo[a-z0-9_-]*\.(?:png|jpe?g|webp))/i', $appJsBody, $lm)) {
            $assets['logo'] = $this->proxyPhotoRoute($lm[1]);
        }
        if (preg_match('/(\/promo-stok[a-z0-9_-]*\.(?:png|jpe?g|webp))/i', $appJsBody, $sm)) {
            $assets['stok'] = $this->proxyPhotoRoute($sm[1]);
        }
        if (preg_match('/(\/promo-header\.(?:png|jpe?g|webp))/i', $appJsBody, $hm)) {
            $assets['header'] = $this->proxyPhotoRoute($hm[1]);
        } elseif (preg_match('/(\/promo-header-[a-z0-9_-]+\.(?:png|jpe?g|webp))/i', $appJsBody, $hm)) {
            $assets['header'] = $this->proxyPhotoRoute($hm[1]);
        }

        return $assets;
    }

    /**
     * @return array{key: string, label: string, path: string, url: string}
     */
    private function buildThemeEntry(string $path, string $label): array
    {
        $filename = pathinfo($path, PATHINFO_FILENAME);
        $slug = str_replace('promo-', '', $filename);
        $key = preg_replace('/[^a-z0-9]+/', '_', strtolower($slug)) ?: 'bg_custom';

        return [
            'key' => $key,
            'label' => $label,
            'path' => $path,
            'url' => $this->proxyPhotoRoute($path),
        ];
    }

    private function proxyPhotoRoute(string $path): string
    {
        return route('broadcasts.template_feed.photo', ['path' => $path], false);
    }

    /**
     * Extract clean promo period string (e.g. "01-31 DES", "14 - 17 DESEMBER 2026") from Worker payload.
     *
     * @param  array<string, mixed>  $item
     */
    private function extractPromoPeriod(array $item): string
    {
        $candidates = [
            $item['periode'] ?? null,
            $item['promoPeriod'] ?? null,
            $item['pmNotes']['periode'] ?? null,
            $item['raw']['PERIODE'] ?? null,
            $item['raw']['periode'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $clean = trim((string) $candidate);
            if ($clean === '' || in_array(strtolower($clean), ['0', '-', '--', 'null', 'none', 'n/a', 'na'], true)) {
                continue;
            }

            return $clean;
        }

        return '';
    }

    /**
     * Split full model string like "XIAOMI 17 12GB/256GB" into base model name and variant pill.
     *
     * @return array{0: string, 1: string}
     */
    private function splitProductBaseAndVariant(string $fullName): array
    {
        if (preg_match('/^(.*?)\s+(\d+(?:GB|MB)?\/\d+(?:GB|TB)?(?:\s*\([^)]*\))?)$/i', trim($fullName), $m)) {
            return [trim($m[1]), strtoupper(str_replace('GB', '', trim($m[2])))];
        }

        return [trim($fullName), ''];
    }
}
