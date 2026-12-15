<?php

namespace Tests\Feature;

use App\Models\BroadcastBatch;
use App\Models\BroadcastDevice;
use App\Models\BroadcastReport;
use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadBroadcastGatewayTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        return User::factory()->create([
            'role' => 'superadmin',
        ]);
    }

    private function createPrediction(string $phone = '081234567890'): RepeatOrderPrediction
    {
        return RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C001',
            'customer_vendor_name' => 'Syahrul',
            'no_hp_customer' => $phone,
            'item_code' => 'IPHONE15',
            'dscription' => 'iPhone 15 128GB',
            'classification' => 'tinggi',
        ]);
    }

    public function test_init_batch_and_send_item_via_broadcast_gateway_with_image(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('081543161770');

        Setting::set('baileys_bot_enabled', '1');
        Setting::set('baileys_bot_url', 'https://bot1.example.test');
        Setting::set('baileys_bot_api_key', 'key1');

        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot2.example.test');
        Setting::set('baileys_broadcast_api_key', 'key2');

        Http::fake([
            'https://bot2.example.test/api/send-message' => Http::response([
                'success' => true,
                'message_id' => 'msg_qr2_123',
            ], 200),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'APPLE TEST',
            'message' => 'Halo Kak {nama}',
            'prediction_ids' => [$prediction->id],
            'gateway_target' => 'broadcast',
            'image' => UploadedFile::fake()->image('promo.jpg', 200, 200),
        ]);

        $initRes->assertOk()->assertJson(['success' => true]);
        $batchId = $initRes->json('batch_id');

        $sendRes = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $prediction->id,
            'gateway_target' => 'broadcast',
        ]);

        $sendRes->assertOk()->assertJson([
            'success' => true,
            'status' => 'sent',
        ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://bot2.example.test/api/send-message'
                && $request->header('X-Api-Key')[0] === 'key2'
                && $request['phone'] === '6281543161770'
                && ! empty($request['file_base64']);
        });
    }

    public function test_send_item_via_primary_gateway_does_not_fallback_to_watzap_on_baileys_error(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('087839201183');

        Setting::set('baileys_bot_enabled', '1');
        Setting::set('baileys_bot_url', 'https://bot1.example.test');
        Setting::set('baileys_bot_api_key', 'key1');

        Http::fake([
            'https://bot1.example.test/api/send-message' => Http::response([
                'success' => false,
                'message' => '[send_image_buffer] bad-request',
            ], 500),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'TEST QR1 ERROR',
            'message' => 'Halo {nama}',
            'prediction_ids' => [$prediction->id],
            'gateway_target' => 'default',
        ]);
        $batchId = $initRes->json('batch_id');

        $sendRes = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $prediction->id,
            'gateway_target' => 'default',
        ]);

        $sendRes->assertOk()->assertJson([
            'success' => true,
            'status' => 'failed',
        ]);

        $this->assertStringContainsString('[send_image_buffer] bad-request', $sendRes->json('provider_response'));
    }

    public function test_send_item_formats_502_html_from_render_cleanly(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('081945598888');

        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot2.example.test');
        Setting::set('baileys_broadcast_api_key', 'key2');

        Http::fake([
            'https://bot2.example.test/api/send-message' => Http::response('<!DOCTYPE html><html><title>502</title></html>', 502),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'TEST 502',
            'message' => 'Halo {nama}',
            'prediction_ids' => [$prediction->id],
            'gateway_target' => 'broadcast',
        ]);
        $batchId = $initRes->json('batch_id');

        $sendRes = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $prediction->id,
            'gateway_target' => 'broadcast',
        ]);

        $sendRes->assertOk()->assertJson([
            'success' => true,
            'status' => 'failed',
        ]);

        $this->assertStringContainsString('HTTP 502', $sendRes->json('provider_response'));
        $this->assertStringNotContainsString('<!DOCTYPE', $sendRes->json('provider_response'));
    }

    public function test_master_customer_index_renders_clean_summary_and_gateway_selector(): void
    {
        $user = $this->createAdminUser();
        RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C002',
            'customer_vendor_name' => 'Budi',
            'no_hp_customer' => '6281234567890',
            'cabang' => 'BJM',
            'item_code' => 'IPHONE15',
            'dscription' => 'iPhone 15 128GB',
            'classification' => 'tinggi',
            'period_label' => '2026-12',
        ]);

        // Hit 1: populate cache; Hit 2: read from cache
        $this->followingRedirects()->actingAs($user)->get(route('predictions.index'))->assertOk();
        $response = $this->followingRedirects()
            ->actingAs($user)
            ->get(route('predictions.index', ['classification' => 'tinggi']));

        $response->assertOk();
        $response->assertSee('Cabang BJM');
        $response->assertSee('Tampilkan Analitik &amp; Filter Cepat', false);
        $response->assertSee('QR 2 — Broadcast Outbound');
        $response->assertSee('QR 1 — Gateway Utama');
    }

    public function test_dashboard_renders_clean_cards_and_brand_sales(): void
    {
        $user = $this->createAdminUser();
        $this->createPrediction('6281234567890');

        $response = $this->followingRedirects()
            ->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Pelanggan Potensial');
        $response->assertSee('Periode Cross-selling');
        $response->assertSee('Brand Terlaris');
        $response->assertSee('Prediksi Terdekat');
    }

    public function test_dashboard_cached_payload_renders_safely_when_serializable_classes_is_false(): void
    {
        $user = $this->createAdminUser();
        $this->createPrediction('6281234567890');

        config([
            'cache.default' => 'file',
            'cache.serializable_classes' => false,
        ]);
        cache()->forget('dashboard_default_payload_v3');

        try {
            // 1. Prime cache using file store (serializes payload)
            $first = $this->followingRedirects()->actingAs($user)->get(route('dashboard'));
            $first->assertOk()->assertSee('Pelanggan Potensial');

            // 2. Hit cache with unserialize(..., ['allowed_classes' => false])
            $second = $this->followingRedirects()->actingAs($user)->get(route('dashboard'));
            $second->assertOk()
                ->assertSee('Pelanggan Potensial')
                ->assertSee('Periode Cross-selling')
                ->assertSee('Brand Terlaris')
                ->assertSee('Prediksi Terdekat');
        } finally {
            cache()->forget('dashboard_default_payload_v3');
        }
    }

    public function test_pause_and_resume_broadcast_batch_preserves_unsent_leads_and_resumes_remaining_targets(): void
    {
        $user = $this->createAdminUser();
        $p1 = $this->createPrediction('081111111111');
        $p2 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C002',
            'customer_vendor_name' => 'Aulia',
            'no_hp_customer' => '082222222222',
            'item_code' => 'REALMEC63',
            'dscription' => 'Realme C63',
            'classification' => 'tinggi',
        ]);

        foreach ([$p1, $p2] as $pred) {
            LeadCustomer::create([
                'user_id' => $user->id,
                'repeat_order_prediction_id' => $pred->id,
                'customer_vendor_code' => $pred->customer_vendor_code,
                'customer_vendor_name' => $pred->customer_vendor_name,
                'no_hp_customer' => $pred->no_hp_customer,
                'classification' => $pred->classification,
                'item_code' => $pred->item_code,
                'dscription' => $pred->dscription,
                'status' => 'pending',
                'assigned_at' => now(),
            ]);
        }

        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot2.example.test');
        Setting::set('baileys_broadcast_api_key', 'key2');

        Http::fake([
            'https://bot2.example.test/api/send-message' => Http::response([
                'success' => true,
                'message_id' => 'msg_pause_resume',
            ], 200),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'REALME CAMPAIGN',
            'message' => 'Halo Kak {nama}',
            'prediction_ids' => [$p1->id, $p2->id],
            'gateway_target' => 'broadcast',
            'redirect_to' => 'leads.index',
        ]);
        $initRes->assertOk()->assertJson(['success' => true, 'total' => 2]);
        $batchId = (int) $initRes->json('batch_id');

        $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $p1->id,
            'gateway_target' => 'broadcast',
        ])->assertOk()->assertJson(['status' => 'sent']);

        $pauseRes = $this->actingAs($user)->postJson(route('broadcasts.pause_batch'), [
            'batch_id' => $batchId,
            'redirect_to' => 'leads.index',
        ]);
        $pauseRes->assertOk()
            ->assertJson([
                'success' => true,
                'remaining_count' => 1,
                'batch' => ['status' => 'paused', 'total_sent' => 1, 'total_recipients' => 2],
            ]);

        $this->assertDatabaseMissing('lead_customers', ['repeat_order_prediction_id' => $p1->id]);
        $this->assertDatabaseHas('lead_customers', ['repeat_order_prediction_id' => $p2->id]);

        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Broadcast Dijeda')
            ->assertSee('REALME CAMPAIGN')
            ->assertSee('Lanjutkan');

        $this->followingRedirects()->actingAs($user)->get(route('broadcasts.index', ['tab' => 'batches']))
            ->assertOk()
            ->assertSee('Dijeda')
            ->assertSee('Lanjutkan');

        $resumeRes = $this->actingAs($user)->getJson(route('broadcasts.batches.resume_data', $batchId));
        $resumeRes->assertOk()
            ->assertJson([
                'success' => true,
                'batch_id' => $batchId,
                'already_sent' => 1,
                'remaining_count' => 1,
            ]);
        $this->assertSame([$p2->id], array_column($resumeRes->json('targets'), 'id'));

        $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $p2->id,
        ])->assertOk()->assertJson(['status' => 'sent']);

        $finishRes = $this->actingAs($user)->postJson(route('broadcasts.finish_batch'), [
            'batch_id' => $batchId,
            'prediction_ids' => [$p2->id],
            'redirect_to' => 'leads.index',
            'stopped' => false,
        ]);
        $finishRes->assertOk()->assertJson([
            'success' => true,
            'batch' => ['status' => 'completed', 'total_sent' => 2, 'total_recipients' => 2],
        ]);

        $this->assertDatabaseMissing('lead_customers', ['repeat_order_prediction_id' => $p2->id]);
    }

    public function test_finish_batch_when_stopped_early_does_not_delete_unsent_leads(): void
    {
        $user = $this->createAdminUser();
        $p1 = $this->createPrediction('083333333333');
        $p2 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C003',
            'customer_vendor_name' => 'Rizky',
            'no_hp_customer' => '084444444444',
            'item_code' => 'OPPOA3',
            'dscription' => 'OPPO A3',
            'classification' => 'tinggi',
        ]);

        foreach ([$p1, $p2] as $pred) {
            LeadCustomer::create([
                'user_id' => $user->id,
                'repeat_order_prediction_id' => $pred->id,
                'customer_vendor_code' => $pred->customer_vendor_code,
                'customer_vendor_name' => $pred->customer_vendor_name,
                'no_hp_customer' => $pred->no_hp_customer,
                'classification' => $pred->classification,
                'item_code' => $pred->item_code,
                'dscription' => $pred->dscription,
                'status' => 'pending',
                'assigned_at' => now(),
            ]);
        }

        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot2.example.test');
        Setting::set('baileys_broadcast_api_key', 'key2');

        Http::fake([
            'https://bot2.example.test/api/send-message' => Http::response(['success' => true], 200),
        ]);

        $batch = BroadcastBatch::create([
            'user_id' => $user->id,
            'title' => 'STOP TEST',
            'message' => 'Halo',
            'target_prediction_ids' => [$p1->id, $p2->id],
            'gateway_target' => 'broadcast',
            'redirect_to' => 'leads.index',
            'total_recipients' => 2,
            'total_sent' => 0,
            'total_failed' => 0,
            'delivery_rate' => 0,
            'status' => 'processing',
            'sent_at' => now(),
        ]);

        $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batch->id,
            'prediction_id' => $p1->id,
        ])->assertOk();

        $this->actingAs($user)->postJson(route('broadcasts.finish_batch'), [
            'batch_id' => $batch->id,
            'prediction_ids' => [$p1->id, $p2->id],
            'redirect_to' => 'leads.index',
            'stopped' => true,
        ])->assertOk();

        $this->assertDatabaseMissing('lead_customers', ['repeat_order_prediction_id' => $p1->id]);
        $this->assertDatabaseHas('lead_customers', ['repeat_order_prediction_id' => $p2->id]);
    }

    public function test_broadcast_rotates_content_abc_and_resolves_nested_spintax(): void
    {
        $user = $this->createAdminUser();
        $predictions = [];
        for ($i = 1; $i <= 4; $i++) {
            $predictions[] = RepeatOrderPrediction::create([
                'customer_vendor_code' => 'CV00'.$i,
                'customer_vendor_name' => 'Pelanggan '.$i,
                'no_hp_customer' => '0812000000'.$i,
                'item_code' => 'ITEM'.$i,
                'dscription' => 'Produk '.$i,
                'classification' => 'tinggi',
            ]);
        }

        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot2.example.test');
        Setting::set('baileys_broadcast_api_key', 'key2');
        Setting::set('broadcast_spintax_enabled', '1');

        $sentMessages = [];
        Http::fake(function ($request) use (&$sentMessages) {
            $sentMessages[] = $request['message'];

            return Http::response(['success' => true, 'message_id' => 'msg_abc_'.count($sentMessages)], 200);
        });

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'ABC SPINTAX TEST',
            'message' => '[A] {Halo {Kak|Bos}|Hai} {nama}!',
            'message_variants' => [
                '[B] Promo {spesial|hemat} untuk {nama}',
                '[C] Khusus {nama}, cek {item}',
                '   ',
            ],
            'prediction_ids' => array_map(fn ($p) => $p->id, $predictions),
            'gateway_target' => 'broadcast',
        ]);

        $initRes->assertOk()->assertJson([
            'success' => true,
            'variants_count' => 3,
        ]);
        $batchId = (int) $initRes->json('batch_id');

        $expectedLabels = ['A', 'B', 'C', 'A'];
        foreach ($predictions as $idx => $pred) {
            // Pause after sending the 2nd recipient, then resume cleanly before sending 3rd & 4th
            if ($idx === 2) {
                $this->actingAs($user)->postJson(route('broadcasts.pause_batch'), [
                    'batch_id' => $batchId,
                ])->assertOk();

                $this->actingAs($user)->getJson(route('broadcasts.batches.resume_data', $batchId))
                    ->assertOk()
                    ->assertJson(['variants_count' => 3, 'remaining_count' => 2]);
            }

            $res = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
                'batch_id' => $batchId,
                'prediction_id' => $pred->id,
            ]);
            $res->assertOk()->assertJson([
                'success' => true,
                'status' => 'sent',
                'variant_label' => $expectedLabels[$idx],
            ]);
        }

        $this->assertCount(4, $sentMessages);
        $this->assertStringStartsWith('[A] ', $sentMessages[0]);
        $this->assertStringContainsString('Pelanggan 1!', $sentMessages[0]);
        $this->assertStringNotContainsString('{', $sentMessages[0]);

        $this->assertStringStartsWith('[B] Promo ', $sentMessages[1]);
        $this->assertStringContainsString('Pelanggan 2', $sentMessages[1]);

        $this->assertSame('[C] Khusus Pelanggan 3, cek Produk 3', $sentMessages[2]);
        $this->assertStringStartsWith('[A] ', $sentMessages[3]);
        $this->assertStringContainsString('Pelanggan 4!', $sentMessages[3]);

        // Verify composer UI renders on Leads Customer
        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Konten A')
            ->assertSee('Konten B')
            ->assertSee('Konten C')
            ->assertSee('Acak Spintext');
    }

    public function test_unfinished_legacy_processing_batch_shows_resume_action_and_supports_picker(): void
    {
        $user = $this->createAdminUser();
        $sentPred = $this->createPrediction('081500000001');
        $unsentPred = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C009',
            'customer_vendor_name' => 'Dina',
            'no_hp_customer' => '081500000002',
            'item_code' => 'REALME13',
            'dscription' => 'Realme 13 Pro',
            'classification' => 'tinggi',
        ]);

        LeadCustomer::create([
            'user_id' => $user->id,
            'repeat_order_prediction_id' => $unsentPred->id,
            'customer_vendor_code' => $unsentPred->customer_vendor_code,
            'customer_vendor_name' => $unsentPred->customer_vendor_name,
            'no_hp_customer' => $unsentPred->no_hp_customer,
            'classification' => 'tinggi',
            'item_code' => $unsentPred->item_code,
            'dscription' => $unsentPred->dscription,
            'status' => 'pending',
            'assigned_at' => now(),
        ]);

        // Legacy interrupted batch: status processing, total_recipients = 2, total_sent = 1, target_prediction_ids = null
        $batch = BroadcastBatch::create([
            'user_id' => $user->id,
            'title' => 'REALME LEGACY',
            'message' => 'Halo Kak {nama}',
            'target_prediction_ids' => null,
            'total_recipients' => 2,
            'total_sent' => 1,
            'total_failed' => 0,
            'delivery_rate' => 50.0,
            'status' => 'processing',
            'sent_at' => now(),
        ]);

        BroadcastReport::create([
            'user_id' => $user->id,
            'repeat_order_prediction_id' => $sentPred->id,
            'broadcast_batch_id' => $batch->id,
            'customer_vendor_code' => $sentPred->customer_vendor_code,
            'phone_number' => $sentPred->no_hp_customer,
            'channel' => 'whatsapp',
            'message' => 'Halo Kak Syahrul',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->followingRedirects()->actingAs($user)->get(route('broadcasts.index', ['tab' => 'batches']))
            ->assertOk()
            ->assertSee('Lanjutkan (1)');

        $this->followingRedirects()->actingAs($user)->get(route('broadcasts.batches.show', $batch))
            ->assertOk()
            ->assertSee('Lanjutkan (1 Sisa)');

        $pickerRes = $this->actingAs($user)->getJson(route('broadcasts.batches.resume_data', $batch->id));
        $pickerRes->assertOk()->assertJson([
            'success' => true,
            'needs_target_selection' => true,
            'remaining_needed' => 1,
        ]);
        $this->assertSame([$unsentPred->id], array_column($pickerRes->json('candidates'), 'id'));

        $confirmRes = $this->actingAs($user)->postJson(route('broadcasts.batches.resume_data', $batch->id), [
            'prediction_ids' => [$unsentPred->id],
        ]);
        $confirmRes->assertOk()->assertJson([
            'success' => true,
            'already_sent' => 1,
            'remaining_count' => 1,
        ]);
        $this->assertSame([$unsentPred->id], array_column($confirmRes->json('targets'), 'id'));
    }

    public function test_template_feed_products_proxy_and_init_batch_with_worker_photo(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('081234567890');

        config([
            'services.gadgetmart_template.base_url' => 'https://template.example.test',
            'services.gadgetmart_template.api_key' => 'gm_ro_test_key',
        ]);

        $fakePng = "\x89PNG\r\n\x1a\nfakebinary";
        Http::fake([
            'https://template.example.test/api/default*' => Http::response([
                'ok' => true,
                'sourceLabel' => 'xiaomi.xlsx (Data PM)',
                'products' => [
                    [
                        'namaProduk' => 'XIAOMI 17 12GB/256GB',
                        'hargaNormalStr' => '14.999.000',
                        'hargaPromoStr' => '14.999.000',
                        'hasPriceDiff' => false,
                        'teksPromo' => 'FREE BAND 11 ACTIVE',
                        'caption' => 'Untuk harga XIAOMI 17 ada di 14.999.000.',
                        'photoUrl' => '/api/photo-file?key=photo%3Axiaomi%3Axiaomi-17&v=1',
                        'rejected' => false,
                    ],
                    [
                        'namaProduk' => 'SAMSUNG GALAXY A07 4GB/64GB',
                        'hargaNormalStr' => '2.399.000',
                        'hargaPromoStr' => '2.199.000',
                        'hasPriceDiff' => true,
                        'teksPromo' => '',
                        'caption' => 'Promo Samsung A07.',
                        'photoUrl' => '',
                        'rejected' => false,
                    ],
                ],
            ], 200),
            'https://template.example.test/api/photo-file*' => Http::response($fakePng, 200, [
                'Content-Type' => 'image/png',
            ]),
            'https://template.example.test/promo-bg.png' => Http::response($fakePng, 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        $feedRes = $this->actingAs($user)->getJson(route('broadcasts.template_feed.products', ['brand' => 'xiaomi']));
        $feedRes->assertOk()->assertJson([
            'success' => true,
            'brand' => 'xiaomi',
            'source_label' => 'xiaomi.xlsx (Data PM)',
            'products' => [
                [
                    'base_name' => 'XIAOMI 17',
                    'variant_label' => '12/256',
                ],
                [
                    'base_name' => 'SAMSUNG GALAXY A07',
                    'variant_label' => '4/64',
                    'has_price_diff' => true,
                ],
            ],
        ]);

        $bgProxyUrl = (string) $feedRes->json('promo_bg_url');
        $this->assertStringContainsString('promo-bg.png', $bgProxyUrl);
        $this->actingAs($user)->get($bgProxyUrl)->assertOk();

        $formattedCaption = (string) $feedRes->json('products.0.formatted_caption');
        $this->assertStringStartsWith('Hallo kaka, kami dari Gadgetmart Official', $formattedCaption);
        $this->assertStringContainsString('*XIAOMI 17 12GB/256GB*', $formattedCaption);
        $this->assertStringContainsString('*Rp 14.999.000*', $formattedCaption);
        $this->assertStringContainsString('FREE BAND 11 ACTIVE', $formattedCaption);
        $this->assertStringContainsString('08115115775', $formattedCaption);
        $this->assertStringContainsString('085151207273', $formattedCaption);
        $this->assertStringContainsString('Sinar Jaya', $formattedCaption);

        $discountedCaption = (string) $feedRes->json('products.1.formatted_caption');
        $this->assertStringContainsString('~Rp 2.399.000~ ➜ *Rp 2.199.000*', $discountedCaption);
        $this->assertStringContainsString('Unit ready & Garansi Resmi!', $discountedCaption);

        $proxyUrl = $feedRes->json('products.0.proxy_photo_url');
        $this->assertStringContainsString('/broadcasts/template-feed/photo?path=', $proxyUrl);

        $photoRes = $this->actingAs($user)->get($proxyUrl);
        $photoRes->assertOk();
        $this->assertStringContainsString('image/png', (string) $photoRes->headers->get('Content-Type'));

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'XIAOMI 17',
            'message' => "Halo {Kak|Kakak} {nama},\n\nUntuk harga XIAOMI 17 ada di 14.999.000.",
            'prediction_ids' => [$prediction->id],
            'image_url' => $proxyUrl,
            'redirect_to' => 'leads.index',
        ]);
        $initRes->assertOk()->assertJson(['success' => true]);
        $this->assertStringContainsString('/media/broadcasts/', (string) $initRes->json('image_url'));

        // UI appears on Leads Customer only (not Master Customer)
        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Rekomendasi Caption Web Template')
            ->assertSee('lead-feed-poster-theme');
        $this->followingRedirects()->actingAs($user)->get(route('predictions.index'))
            ->assertOk()
            ->assertDontSee('Rekomendasi Caption Web Template');
    }

    public function test_template_feed_adapts_to_minimal_worker_api_schema_and_new_poster_assets(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('081234567891');

        config([
            'services.gadgetmart_template.base_url' => 'https://template.example.test',
            'services.gadgetmart_template.api_key' => 'gm_ro_test_key',
        ]);

        $fakePng = "\x89PNG\r\n\x1a\nfakebinary";
        $fakeJpg = "\xFF\xD8\xFF\xE0fakejpg";
        Http::fake([
            'https://template.example.test/api/default*' => Http::response([
                'ok' => true,
                'totalRows' => 2,
                'products' => [
                    [
                        'raw' => ['PRODUCT_NAME' => 'HUAWEI MATEPAD 12X 12/256GB'],
                        'namaProduk' => 'HUAWEI MATEPAD 12X 12/256GB',
                        'caption' => "Untuk harga HUAWEI MATEPAD 12X 12/256GB ada di 9.299.000, garansi resmi indonesia.\n\nspesial keep dengan mimin (khusus cash dan debit) akan mendapatkan hadiah berikut:\nTWS TM senilai 199.000\nSPEAKER TM senilai 399.000.\n\npromonya untuk 2 orang pertama/hari kak",
                        'promoImageUrl' => '/api/promo-image?brand=huawei&product=HUAWEI+MATEPAD+12X+12%2F256GB',
                        'periode' => '1 - 31 DESEMBER 2026',
                    ],
                    [
                        'raw' => ['PRODUCT_NAME' => 'VIVO V80 LITE 6/128GB'],
                        'namaProduk' => 'VIVO V80 LITE 6/128GB',
                        'caption' => "Untuk harga VIVO V80 LITE 6/128GB dari harga 7.299.000 jadi 6.899.000, garansi resmi indonesia.\n\nnote: harga dan promo dapat berubah sewaktu-waktu ya kak",
                        'periode' => '01-15 DES',
                    ],
                ],
            ], 200),
            'https://template.example.test/api/promo-image*' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
            'https://template.example.test/promo-bg-new.jpg' => Http::response($fakeJpg, 200, ['Content-Type' => 'image/jpeg']),
            'https://template.example.test/promo-logo.png' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
            'https://template.example.test/promo-stok.png' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
            'https://template.example.test/promo-header.png' => Http::response($fakePng, 200, ['Content-Type' => 'image/png']),
        ]);

        $res = $this->actingAs($user)->getJson(route('broadcasts.template_feed.products', [
            'brand' => 'huawei',
            'refresh' => 1,
        ]));

        $res->assertOk()->assertJson([
            'success' => true,
            'brand' => 'huawei',
            'source_label' => 'HUAWEI (2 produk)',
            'products' => [
                [
                    'base_name' => 'HUAWEI MATEPAD 12X',
                    'variant_label' => '12/256',
                    'harga_normal' => '9.299.000',
                    'harga_promo' => '9.299.000',
                    'has_price_diff' => false,
                    'promo_text' => 'TWS TM senilai 199.000 • SPEAKER TM senilai 399.000',
                    'promo_period' => '1 - 31 DESEMBER 2026',
                    'is_ready_poster' => true,
                ],
                [
                    'base_name' => 'VIVO V80 LITE',
                    'variant_label' => '6/128',
                    'harga_normal' => '7.299.000',
                    'harga_promo' => '6.899.000',
                    'has_price_diff' => true,
                    'promo_text' => '',
                    'promo_period' => '01-15 DES',
                    'is_ready_poster' => false,
                ],
            ],
        ]);

        $promoProxyUrl = (string) $res->json('products.0.proxy_photo_url');
        $this->assertStringContainsString('promo-image', $promoProxyUrl);
        $this->actingAs($user)->get($promoProxyUrl)->assertOk();

        // Broadcast dengan promoImageUrl tersimpan menjadi BroadcastMedia lokal yang valid
        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'HUAWEI MATEPAD 12X',
            'message' => 'Promo HUAWEI MATEPAD 12X siap kirim',
            'prediction_ids' => [$prediction->id],
            'image_url' => $promoProxyUrl,
            'redirect_to' => 'leads.index',
        ]);
        $initRes->assertOk()->assertJson(['success' => true]);
        $this->assertStringContainsString('/media/broadcasts/', (string) $initRes->json('image_url'));

        $this->assertStringContainsString('*Rp 9.299.000*', (string) $res->json('products.0.formatted_caption'));
        $this->assertStringContainsString('TWS TM senilai 199.000 • SPEAKER TM senilai 399.000', (string) $res->json('products.0.formatted_caption'));
        $this->assertStringContainsString('🗓️ Periode Promo: *1 - 31 DESEMBER 2026*', (string) $res->json('products.0.formatted_caption'));
        $this->assertStringContainsString('~Rp 7.299.000~ ➜ *Rp 6.899.000*', (string) $res->json('products.1.formatted_caption'));
        $this->assertStringContainsString('🗓️ Periode Promo: *01-15 DES*', (string) $res->json('products.1.formatted_caption'));

        foreach (['bg_new', 'logo', 'stok', 'header'] as $assetKey) {
            $assetUrl = (string) $res->json("poster_assets.{$assetKey}");
            $this->assertNotEmpty($assetUrl);
            $this->actingAs($user)->get($assetUrl)->assertOk();
        }
    }

    public function test_worker_manifest_auto_discovers_new_brands_themes_and_warns_on_unparsed_caption(): void
    {
        $user = $this->createAdminUser();

        config([
            'services.gadgetmart_template.base_url' => 'https://template-auto.example.test',
            'services.gadgetmart_template.api_key' => 'gm_ro_auto_key',
        ]);

        $workerJs = <<<'JS'
const ALL_BRANDS = ['xiaomi', 'oppo', 'apple'];
function getPromoBgUrl(t) {
  if (t === 'gold') return '/promo-bg-gold.jpg';
  return '/promo-bg-new.jpg';
}
function drawCardYellowHeader(ctx) {
  ctx.fillStyle = '#facc15';
}
const footerText = 'SYARAT DAN KETENTUAN PROMO BERLAKU DI TOKO GADGETMART';
JS;
        $fakeJpg = "\xFF\xD8\xFF\xE0fakejpg";

        Http::fake([
            'https://template-auto.example.test/app.js' => Http::response($workerJs, 200, ['Content-Type' => 'application/javascript', 'ETag' => '"v99"']),
            'https://template-auto.example.test/promo-bg-gold.jpg' => Http::response($fakeJpg, 200, ['Content-Type' => 'image/jpeg']),
            'https://template-auto.example.test/api/default*' => Http::response([
                'ok' => true,
                'totalRows' => 1,
                'products' => [
                    [
                        'raw' => ['PRODUCT_NAME' => 'OPPO FIND X9'],
                        'namaProduk' => 'OPPO FIND X9',
                        'caption' => 'Promo spesial bundling eksklusif akhir pekan ini, hubungi cabang terdekat sekarang.',
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($user)->getJson(route('broadcasts.template_feed.products', [
            'brand' => 'oppo',
            'refresh' => 1,
        ]));

        $res->assertOk()->assertJson([
            'success' => true,
            'brand' => 'oppo',
            'schema_mode' => 'raw_fallback',
            'manifest' => [
                'brands' => ['xiaomi', 'oppo', 'apple'],
                'card_header_color' => '#facc15',
                'footer_disclaimer' => 'SYARAT DAN KETENTUAN PROMO BERLAKU DI TOKO GADGETMART',
            ],
        ]);

        $this->assertNotEmpty($res->json('schema_warning'));
        $this->assertStringContainsString('Promo spesial bundling eksklusif akhir pekan ini', (string) $res->json('products.0.formatted_caption'));
        $this->assertNotEmpty($res->json('poster_assets.bg_gold'));
        $this->actingAs($user)->get((string) $res->json('poster_assets.bg_gold'))->assertOk();
    }

    public function test_multi_session_broadcast_devices_crud_qr_check_and_sql_session_endpoint(): void
    {
        $user = $this->createAdminUser();

        Setting::set('baileys_bot_enabled', '1');
        Setting::set('baileys_bot_url', 'https://bot-multi.example.test');
        Setting::set('baileys_bot_api_key', 'multi-key');

        Http::fake([
            'https://bot-multi.example.test/api/status*' => Http::response([
                'connected' => true,
                'state' => 'CONNECTED',
                'phone' => '628111222333',
                'name' => 'Promo 1 WA',
                'qr' => null,
            ], 200),
            'https://bot-multi.example.test/api/pair*' => Http::response([
                'success' => true,
                'pairingCode' => 'ABCD-1234',
            ], 200),
            'https://bot-multi.example.test/api/reset*' => Http::response([
                'success' => true,
                'message' => 'Session reset',
            ], 200),
        ]);

        $storeRes = $this->actingAs($user)->postJson(route('settings.watzap.devices.store'), [
            'label' => 'Promo WA 1',
        ]);
        $storeRes->assertOk()->assertJson(['success' => true]);

        $device = BroadcastDevice::firstOrFail();
        $this->assertSame('Promo WA 1', $device->label);
        $this->assertNotEmpty($device->session_key);

        $this->actingAs($user)->patchJson(route('settings.watzap.devices.update', $device), [
            'label' => 'Promo Gadgetmart 1',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame('Promo Gadgetmart 1', $device->fresh()->label);

        $checkRes = $this->actingAs($user)->postJson(route('settings.watzap.devices.check', $device));
        $checkRes->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('device.online', true)
            ->assertJsonPath('device.phone', '628111222333');
        $this->assertSame('connected', $device->fresh()->status);

        $pairRes = $this->actingAs($user)->postJson(route('settings.watzap.devices.pair', $device), [
            'phone' => '08111222333',
        ]);
        $pairRes->assertOk()->assertJson([
            'success' => true,
            'pairingCode' => 'ABCD-1234',
        ]);

        $resetRes = $this->actingAs($user)->postJson(route('settings.watzap.devices.reset', $device));
        $resetRes->assertOk()->assertJson(['success' => true]);
        $this->assertSame('disconnected', $device->fresh()->status);

        // Multi-session SQL persistence & ?list=1 discovery endpoint
        $listRes = $this->withHeaders(['X-Api-Key' => 'multi-key'])
            ->getJson('/api/baileys-session?list=1&host='.urlencode('https://bot-multi.example.test'));
        $listRes->assertOk()->assertJson([
            'success' => true,
            'sessions' => [$device->session_key],
        ]);

        $credsPayload = ['creds.json' => '{"me":{"id":"628111222333@s.whatsapp.net"}}'];

        $this->withHeaders(['X-Api-Key' => 'multi-key'])
            ->postJson('/api/baileys-session?session='.$device->session_key, [
                'session' => $credsPayload,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->withHeaders(['X-Api-Key' => 'multi-key'])
            ->getJson('/api/baileys-session?session='.$device->session_key)
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'session' => $credsPayload,
            ]);

        $this->withHeaders(['X-Api-Key' => 'multi-key'])
            ->deleteJson('/api/baileys-session?session='.$device->session_key)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($user)->deleteJson(route('settings.watzap.devices.destroy', $device))
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertDatabaseMissing('broadcast_devices', ['id' => $device->id]);
    }

    public function test_multi_number_broadcast_rotation_and_specific_device_targeting(): void
    {
        $user = $this->createAdminUser();

        Setting::set('baileys_bot_enabled', '1');
        Setting::set('baileys_bot_url', 'https://bot-rotate.example.test');
        Setting::set('baileys_bot_api_key', 'rot-key');

        $deviceA = BroadcastDevice::create([
            'label' => 'Promo A',
            'session_key' => 'promo_a',
            'phone' => '628111100001',
            'status' => 'connected',
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $deviceB = BroadcastDevice::create([
            'label' => 'Promo B',
            'session_key' => 'promo_b',
            'phone' => '628222200002',
            'status' => 'connected',
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $p1 = $this->createPrediction('081111111101');
        $p2 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C002',
            'customer_vendor_name' => 'Rina',
            'no_hp_customer' => '081111111102',
            'item_code' => 'REALME',
            'dscription' => 'Realme 13',
            'classification' => 'tinggi',
        ]);
        $p3 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C003',
            'customer_vendor_name' => 'Dodi',
            'no_hp_customer' => '081111111103',
            'item_code' => 'VIVO',
            'dscription' => 'Vivo V40',
            'classification' => 'tinggi',
        ]);

        // Leads Customer & Master Customer dropdown should list Auto Rotation + both devices
        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Rotasi Otomatis (2 Nomor Terhubung)')
            ->assertSee('Promo A (+628111100001)')
            ->assertSee('Promo B (+628222200002)');

        $this->followingRedirects()->actingAs($user)->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('Rotasi Otomatis (2 Nomor Terhubung)');

        Http::fake([
            'https://bot-rotate.example.test/api/send-message*' => Http::response([
                'success' => true,
                'message_id' => 'msg_rot_ok',
            ], 200),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'ROTASI PROMO',
            'message' => 'Halo Kak {nama}',
            'prediction_ids' => [$p1->id, $p2->id, $p3->id],
            'gateway_target' => 'rotate',
            'redirect_to' => 'leads.index',
        ]);
        $initRes->assertOk()->assertJson([
            'success' => true,
            'gateway_target' => 'rotate',
        ]);
        $batchId = (int) $initRes->json('batch_id');

        // Send item 1 -> Promo A, item 2 -> Promo B, item 3 -> Promo A
        $res1 = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $p1->id,
            'gateway_target' => 'rotate',
        ])->assertOk()->assertJson(['status' => 'sent']);
        $this->assertStringContainsString('Promo A', (string) $res1->json('sender_label'));

        $res2 = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $p2->id,
            'gateway_target' => 'rotate',
        ])->assertOk()->assertJson(['status' => 'sent']);
        $this->assertStringContainsString('Promo B', (string) $res2->json('sender_label'));

        $res3 = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => $batchId,
            'prediction_id' => $p3->id,
            'gateway_target' => 'rotate',
        ])->assertOk()->assertJson(['status' => 'sent']);
        $this->assertStringContainsString('Promo A', (string) $res3->json('sender_label'));

        // Targeted single device send
        $singleBatch = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'SINGLE DEVICE',
            'message' => 'Halo {nama}',
            'prediction_ids' => [$p1->id],
            'gateway_target' => 'device:'.$deviceB->id,
        ])->assertOk();

        $singleSend = $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => (int) $singleBatch->json('batch_id'),
            'prediction_id' => $p1->id,
            'gateway_target' => 'device:'.$deviceB->id,
        ])->assertOk()->assertJson(['status' => 'sent']);
        $this->assertStringContainsString('Promo B', (string) $singleSend->json('sender_label'));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://bot-rotate.example.test/api/send-message'
                && ($request['session'] ?? null) === 'promo_a';
        });
        Http::assertSent(function ($request) {
            return $request->url() === 'https://bot-rotate.example.test/api/send-message'
                && ($request['session'] ?? null) === 'promo_b';
        });

        // Verifikasi Daftar Penerima Campaign menampilkan pengirim per item (Promo A & Promo B)
        $detailJson = $this->actingAs($user)->getJson(route('broadcasts.batches.show', ['batch' => $batchId, 'format' => 'json']));
        $detailJson->assertOk()->assertJsonPath('success', true);
        $detailReports = collect($detailJson->json('reports'));
        $this->assertTrue($detailReports->contains(fn ($r) => ($r['sender_label'] ?? null) === 'Promo A' && ($r['sender_phone'] ?? null) === '628111100001'));
        $this->assertTrue($detailReports->contains(fn ($r) => ($r['sender_label'] ?? null) === 'Promo B' && ($r['sender_phone'] ?? null) === '628222200002'));

        $this->followingRedirects()->actingAs($user)->get(route('broadcasts.batches.show', $batchId))
            ->assertOk()
            ->assertSee('Pengirim')
            ->assertSee('Promo A')
            ->assertSee('+628111100001')
            ->assertSee('Promo B');

        $this->followingRedirects()->actingAs($user)->get(route('broadcasts.index', ['tab' => 'all']))
            ->assertOk()
            ->assertSee('Promo A')
            ->assertSee('+628111100001');

        $dlRes = $this->actingAs($user)->get(route('broadcasts.batches.download', $batchId));
        $dlRes->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $dlRes->headers->get('Content-Type'));
    }

    public function test_manual_single_bulk_paste_and_file_input_on_leads_customer_work_for_broadcast(): void
    {
        $user = $this->createAdminUser();

        // 1. Input Satuan
        $singleRes = $this->actingAs($user)->post(route('leads.store'), [
            'input_mode' => 'single',
            'customer_name' => 'Rafi Manual',
            'phone' => '0812-3456-7890',
            'item_name' => 'iPhone 15 Pro',
            'classification' => 'tinggi',
        ]);
        $singleRes->assertRedirect(route('leads.index'));

        $todayStamp = now()->format('dmY');
        $manualLead = LeadCustomer::where('user_id', $user->id)
            ->where('no_hp_customer', '6281234567890')
            ->firstOrFail();
        $this->assertSame("INM-{$todayStamp}-001", $manualLead->customer_vendor_code);
        $this->assertSame('Rafi Manual', $manualLead->customer_vendor_name);
        $this->assertSame('tinggi', $manualLead->classification);
        $this->assertNotNull($manualLead->repeat_order_prediction_id);

        // Bisa langsung dibroadcast dari Leads Customer
        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bot-lead-manual.example.test');
        Setting::set('baileys_broadcast_api_key', 'manual-key');

        Http::fake([
            'https://bot-lead-manual.example.test/api/send-message' => Http::response([
                'success' => true,
                'message_id' => 'msg_manual_1',
            ], 200),
        ]);

        $batchRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'MANUAL LEAD TEST',
            'message' => 'Halo Kak {nama}, promo {item}',
            'prediction_ids' => [$manualLead->repeat_order_prediction_id],
            'gateway_target' => 'broadcast',
            'redirect_to' => 'leads.index',
        ])->assertOk();

        $this->actingAs($user)->postJson(route('broadcasts.send_item'), [
            'batch_id' => (int) $batchRes->json('batch_id'),
            'prediction_id' => $manualLead->repeat_order_prediction_id,
            'gateway_target' => 'broadcast',
        ])->assertOk()->assertJson(['status' => 'sent']);

        // 2. Paste Massal (mixed delimiter, reversed order, phone-only, invalid, duplicate)
        $bulkRes = $this->actingAs($user)->post(route('leads.store'), [
            'input_mode' => 'bulk',
            'default_item' => 'Promo Akhir Tahun',
            'classification' => 'baru',
            'bulk_text' => implode("\n", [
                '085151207273',
                'Sinta Dewi, 081345678901, Samsung A55',
                '082198765432 | Agus Salim | Realme C63',
                'nomor-ngawur-123',
            ]),
        ]);
        $bulkRes->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('lead_customers', [
            'user_id' => $user->id,
            'no_hp_customer' => '6285151207273',
            'customer_vendor_code' => "INP-{$todayStamp}-001",
        ]);
        $this->assertDatabaseHas('lead_customers', [
            'user_id' => $user->id,
            'no_hp_customer' => '6281345678901',
            'customer_vendor_code' => "INP-{$todayStamp}-002",
            'customer_vendor_name' => 'Sinta Dewi',
            'dscription' => 'Samsung A55',
        ]);
        $this->assertDatabaseHas('lead_customers', [
            'user_id' => $user->id,
            'no_hp_customer' => '6282198765432',
            'customer_vendor_code' => "INP-{$todayStamp}-003",
            'customer_vendor_name' => 'Agus Salim',
        ]);

        // 3. Download Template & Upload CSV File (harus langsung 200 file .xlsx tanpa 302 redirect)
        $templateRes = $this->actingAs($user)->get(route('leads.import_template'));
        $templateRes->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $templateRes->headers->get('Content-Type')
        );

        $csvContent = "Nama Pelanggan,No HP WhatsApp,Produk / Item,Klasifikasi\n"
            ."Dewi Sartika,087712345678,Vivo V40,tinggi\n"
            ."Bambang,628991122334,Oppo Reno 12,sedang\n";
        $csvFile = UploadedFile::fake()->createWithContent('kontak-promo.csv', $csvContent);

        $fileRes = $this->actingAs($user)->post(route('leads.store'), [
            'input_mode' => 'file',
            'classification' => 'baru',
            'import_file' => $csvFile,
        ]);
        $fileRes->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('lead_customers', [
            'user_id' => $user->id,
            'no_hp_customer' => '6287712345678',
            'customer_vendor_code' => "INX-{$todayStamp}-001",
            'customer_vendor_name' => 'Dewi Sartika',
            'classification' => 'tinggi',
        ]);
        $this->assertDatabaseHas('lead_customers', [
            'user_id' => $user->id,
            'no_hp_customer' => '628991122334',
            'customer_vendor_code' => "INX-{$todayStamp}-002",
            'customer_vendor_name' => 'Bambang',
            'classification' => 'sedang',
        ]);

        // 4. Guest forbidden & UI button visible for admin
        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Input Data Broadcast');

        $guest = User::factory()->create(['role' => 'guest']);
        $this->actingAs($guest)->postJson(route('leads.store'), [
            'input_mode' => 'single',
            'phone' => '081234567890',
        ])->assertForbidden();
    }

    public function test_destroy_all_leads_supports_filtered_and_full_deletion_across_pages(): void
    {
        $user = $this->createAdminUser();
        $otherUser = User::factory()->create(['role' => 'superadmin']);

        // Import 25 leads via bulk paste (spanning >1 page of 20)
        $lines = [];
        for ($i = 1; $i <= 25; $i++) {
            $tag = $i <= 5 ? 'TargetHapus' : 'LeadBiasa';
            $lines[] = "{$tag} {$i}, 08120000".str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }

        $this->actingAs($user)->post(route('leads.store'), [
            'input_mode' => 'bulk',
            'bulk_text' => implode("\n", $lines),
        ])->assertRedirect(route('leads.index'));

        // Lead milik user lain tidak boleh ikut terhapus
        $otherPred = $this->createPrediction('628999888777');
        LeadCustomer::create([
            'user_id' => $otherUser->id,
            'repeat_order_prediction_id' => $otherPred->id,
            'customer_vendor_code' => $otherPred->customer_vendor_code,
            'customer_vendor_name' => 'Milik Admin Lain',
            'no_hp_customer' => $otherPred->no_hp_customer,
            'classification' => 'tinggi',
            'status' => 'follow_up',
            'assigned_at' => now(),
        ]);

        // Cek UI tombol Hapus Semua muncul dengan total 25
        $this->followingRedirects()->actingAs($user)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Hapus Semua');

        // 1. Hapus semua sesuai filter aktif ("TargetHapus" -> 5 leads)
        $this->actingAs($user)->delete(route('leads.destroyAll'), [
            'search' => 'TargetHapus',
        ])->assertRedirect(route('leads.index'));

        $this->assertSame(20, LeadCustomer::where('user_id', $user->id)->count());

        // 2. Hapus seluruh sisa 20 leads sekaligus (tanpa filter)
        $this->actingAs($user)->delete(route('leads.destroyAll'))
            ->assertRedirect(route('leads.index'));

        $this->assertSame(0, LeadCustomer::where('user_id', $user->id)->count());
        // Orphaned manual predictions dibersihkan agar tidak mengotori Master Customer
        $this->assertSame(0, RepeatOrderPrediction::where('customer_vendor_code', 'like', 'INP-%')->count());
        // Lead user lain tetap aman
        $this->assertSame(1, LeadCustomer::where('user_id', $otherUser->id)->count());

        // 3. Guest diblokir
        $guest = User::factory()->create(['role' => 'guest']);
        $this->actingAs($guest)->deleteJson(route('leads.destroyAll'))->assertForbidden();
    }

    public function test_workspace_format_keep_loads_latest_period_without_hardcoded_november_or_stale_cache(): void
    {
        $user = $this->createAdminUser();

        \App\Models\SosmedKeep::create([
            'keep_timestamp' => now('Asia/Makassar')->format('Y-m-d H:i:s'),
            'nama' => 'Pelanggan Desember',
            'nomor_wa' => '6281234567890',
            'barang_keep' => 'iPhone 16',
            'cabang' => 'BJM',
            'kode_sosmed' => 'SOSMED 1',
            'periode' => 'Desember-26',
            'status' => 'PENDING',
        ]);

        $keepsRes = $this->actingAs($user)->getJson('/api/sosmed-keeps');
        $keepsRes->assertOk()->assertJsonPath('success', true);
        $this->assertNotEmpty($keepsRes->json('server_time'));
        $this->assertStringContainsString('no-store', (string) $keepsRes->headers->get('Cache-Control'));

        $latestRes = $this->actingAs($user)->getJson('/api/sosmed-keeps/latest?after_id=0');
        $latestRes->assertOk()->assertJsonPath('success', true);
        $this->assertStringContainsString('no-store', (string) $latestRes->headers->get('Cache-Control'));

        $pageRes = $this->followingRedirects()->actingAs($user)->get(route('workspace-sosmed.index', ['tab' => 4]));
        $pageRes->assertOk();
        $pageRes->assertDontSee('value="November-26" selected', false);
        $pageRes->assertSee('id="dcms-theme-toggle"', false);
    }

    public function test_init_batch_handles_worker_photo_timeout_gracefully_and_leads_view_uses_relative_fetch_urls(): void
    {
        $user = $this->createAdminUser();
        $prediction = $this->createPrediction('081299988877');

        config([
            'services.gadgetmart_template.base_url' => 'https://template.example.test',
            'services.gadgetmart_template.api_key' => 'test-key',
        ]);

        Http::fake([
            'https://template.example.test/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Connection timed out');
            },
        ]);

        $initRes = $this->actingAs($user)->postJson(route('broadcasts.init_batch'), [
            'title' => 'TEST TIMEOUT WORKER',
            'message' => 'Halo {nama}',
            'prediction_ids' => [$prediction->id],
            'gateway_target' => 'default',
            'image_url' => '/broadcasts/template-feed/photo?path=%2Fapi%2Fpromo-image%3Fid%3D123',
        ]);

        $initRes->assertOk()
            ->assertJson([
                'success' => true,
                'image_url' => null,
            ]);

        $leadsPage = $this->followingRedirects()->actingAs($user)->get(route('leads.index'));
        $leadsPage->assertOk();
        $leadsPage->assertSee('const initUrl = "/broadcasts/init-batch";', false);
        $leadsPage->assertSee('"/broadcasts/send-item"', false);
        $leadsPage->assertSee('"/broadcasts/pause-batch"', false);
        $leadsPage->assertSee('"/broadcasts/finish-batch"', false);
        $leadsPage->assertSee('"/broadcasts/template-feed/products?brand="', false);
        $leadsPage->assertDontSee('fetch("http://localhost:8000/broadcasts/init-batch"', false);
    }
}
