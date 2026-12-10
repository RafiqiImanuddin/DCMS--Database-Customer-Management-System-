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

        $cacheKey = 'gadgetmart_template_brand_' . $normalizedBrand;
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
            if ($caption === '') {
                continue;
            }
            $photoPath = $this->sanitizePhotoPath((string) ($item['photoUrl'] ?? ''));
            $products[] = [
                'name' => trim((string) ($item['namaProduk'] ?? 'Produk')),
                'harga_normal' => trim((string) ($item['hargaNormalStr'] ?? '')),
                'harga_promo' => trim((string) ($item['hargaPromoStr'] ?? '')),
                'promo_text' => trim((string) ($item['teksPromo'] ?? '')),
                'caption' => $caption,
                'formatted_caption' => $this->formatBroadcastCaption($caption),
                'photo_path' => $photoPath,
                'proxy_photo_url' => $photoPath !== null
                    ? route('broadcasts.template_feed.photo', ['path' => $photoPath], false)
                    : null,
            ];
        }

        $result = [
            'ok' => true,
            'source_label' => $payload['sourceLabel'] ?? ($normalizedBrand . '.xlsx'),
            'products' => $products,
            'error' => null,
        ];

        Cache::put($cacheKey, $result, now()->addMinutes(10));

        return $result;
    }

    /**
     * Wrap a product caption with the mandatory Gadgetmart Official greeting,
     * official contact numbers, and anti-fraud bank transfer notice.
     */
    public function formatBroadcastCaption(string $rawCaption): string
    {
        $caption = trim($rawCaption);
        $greeting = 'Hallo kaka, kami dari Gadgetmart Official';
        $footer = "Kontak Resmi Gadgetmart: 08115115775 atau 085151207273\n⚠️ Himbauan: Hindari transaksi / transfer ke rekening pribadi atau bukan atas nama Sinar Jaya.";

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

        if (! str_starts_with($trimmed, '/api/photo-file?')) {
            return null;
        }

        return $trimmed;
    }
}
