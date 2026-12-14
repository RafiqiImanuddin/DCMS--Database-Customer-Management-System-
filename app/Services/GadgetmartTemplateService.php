<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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
     * Fetch normalized product captions and photo paths for a supported brand.
     *
     * @return array{ok: bool, source_label: ?string, products: list<array<string, mixed>>, error: ?string}
     */
    public function fetchBrandProducts(string $brand, bool $refresh = false): array
    {
        $normalizedBrand = strtolower(trim($brand));
        if (! in_array($normalizedBrand, self::BRANDS, true)) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => 'Brand tidak termasuk daftar API template.',
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => 'GADGETMART_TEMPLATE_API_KEY belum dikonfigurasi di .env server.',
            ];
        }

        $cacheKey = 'gadgetmart_template_brand_v4_' . $normalizedBrand;
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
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
            ];
        }

        $payload = $response->json();
        if (! is_array($payload) || empty($payload['ok'])) {
            return [
                'ok' => false,
                'source_label' => null,
                'products' => [],
                'error' => (string) ($payload['error'] ?? 'Respons API template tidak valid.'),
            ];
        }

        $products = [];
        foreach (($payload['products'] ?? []) as $item) {
            if (! is_array($item) || ! empty($item['rejected'])) {
                continue;
            }
            $caption = trim((string) ($item['caption'] ?? ''));
            $name = trim((string) ($item['namaProduk'] ?? ($item['raw']['PRODUCT_NAME'] ?? '')));
            if ($caption === '' && $name === '') {
                continue;
            }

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

            $photoPath = $this->sanitizePhotoPath((string) ($mergedItem['photoUrl'] ?? ''));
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
                'caption' => $caption,
                'formatted_caption' => $this->formatBroadcastCaptionFromProduct($mergedItem),
                'photo_path' => $photoPath,
                'proxy_photo_url' => $photoPath !== null
                    ? route('broadcasts.template_feed.photo', ['path' => $photoPath], false)
                    : null,
            ];
        }

        $totalRows = (int) ($payload['totalRows'] ?? count($products));
        $result = [
            'ok' => true,
            'source_label' => $payload['sourceLabel'] ?? (strtoupper($normalizedBrand) . ' (' . $totalRows . ' produk)'),
            'products' => $products,
            'error' => null,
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

        $response = Http::timeout(20)
            ->withHeaders(['x-api-key' => $this->apiKey()])
            ->get($this->baseUrl() . $safePath);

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
        $rawKey = (string) ($query['key'] ?? 'template-product');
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

        if (! str_starts_with($trimmed, '/api/photo-file?') && ! $this->isAllowedStaticPosterAsset($trimmed)) {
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

        if (preg_match('/dari\s+harga\s+(?:Rp\.?\s*)?([\d.,]+)\s+jadi\s+(?:Rp\.?\s*)?([\d.,]+)/iu', $caption, $m)) {
            $hargaNormal = trim($m[1], " .,");
            $hargaPromo = trim($m[2], " .,");
            $hasPriceDiff = $hargaNormal !== '' && $hargaPromo !== '' && $hargaNormal !== $hargaPromo;
        } elseif (preg_match('/ada\s+di\s+(?:Rp\.?\s*)?([\d.,]+)/iu', $caption, $m)) {
            $hargaNormal = trim($m[1], " .,");
            $hargaPromo = $hargaNormal;
        }

        if (preg_match('/hadiah\s+berikut\s*:\s*\R+(.*?)(?:\R\s*(?:promonya\s+untuk|Berminat\s+kaka|note\s*:)|\z)/ius', $caption, $gm)) {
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
     * Check whether the path matches one of the whitelisted static poster assets on the Worker host.
     */
    private function isAllowedStaticPosterAsset(string $path): bool
    {
        if (in_array($path, self::STATIC_POSTER_ASSETS, true)) {
            return true;
        }

        return (bool) preg_match('/^\/promo-header-sosmed-\d+\.png$/', $path);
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
