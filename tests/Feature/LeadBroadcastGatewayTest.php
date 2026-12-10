<?php

namespace Tests\Feature;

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
}
