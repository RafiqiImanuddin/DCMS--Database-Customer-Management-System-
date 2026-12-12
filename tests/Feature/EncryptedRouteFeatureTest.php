<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RouteCipher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EncryptedRouteFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_encrypted_route_requires_auth(): void
    {
        $url = RouteCipher::url('dashboard');
        $response = $this->get($url);
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_access_dashboard_via_encrypted_route(): void
    {
        $user = User::factory()->create();

        $url = RouteCipher::url('dashboard');
        $response = $this->actingAs($user)->get($url);
        $response->assertStatus(200);
        $response->assertSee('DCMS');
        $response->assertSee('Selamat datang di DCMS Gadgetmart');
    }

    public function test_authenticated_user_can_access_predictions_master_customer_via_encrypted_route(): void
    {
        $user = User::factory()->create();

        $url = RouteCipher::url('predictions.index');
        $response = $this->actingAs($user)->get($url);
        $response->assertStatus(200);
        $response->assertSee('Master Customer');
    }

    public function test_authenticated_user_can_access_leads_customer_via_encrypted_route(): void
    {
        $user = User::factory()->create();

        $url = RouteCipher::url('leads.index');
        $response = $this->actingAs($user)->get($url);
        $response->assertStatus(200);
        $response->assertSee('Leads Customer');
    }

    public function test_authenticated_user_can_access_broadcast_report_via_encrypted_route(): void
    {
        $user = User::factory()->create();

        $url = RouteCipher::url('broadcasts.index');
        $response = $this->actingAs($user)->get($url);
        $response->assertStatus(200);
        $response->assertSee('Laporan Broadcast');
    }

    public function test_authenticated_user_can_access_workspace_tabs_via_encrypted_route(): void
    {
        $user = User::factory()->create();

        // Tab 1 (Dashboard Sosmed)
        $url1 = RouteCipher::url('workspace-sosmed.index', ['tab' => 1]);
        $response1 = $this->actingAs($user)->get($url1);
        $response1->assertStatus(200);
        $response1->assertSee('Workspace Sosmed');

        // Tab 4 (Format Keep)
        $url4 = RouteCipher::url('workspace-sosmed.index', ['tab' => 4]);
        $response4 = $this->actingAs($user)->get($url4);
        $response4->assertStatus(200);
        $response4->assertSee('Format Keep Customer');
        $response4->assertSee('<title>DCMS - SOSMED</title>', false);
        
        $content4 = $response4->getContent();
        preg_match('/<section id="tabContent1"[^>]*class="([^"]*)"/', $content4, $m1);
        preg_match('/<section id="tabContent4"[^>]*class="([^"]*)"/', $content4, $m4);
        $this->assertStringNotContainsString('active', $m1[1] ?? '');
        $this->assertStringContainsString('active', $m4[1] ?? '');

        // Tab 9 (Inbox FU)
        $url9 = RouteCipher::url('workspace-sosmed.index', ['tab' => 9]);
        $response9 = $this->actingAs($user)->get($url9);
        $response9->assertStatus(200);
        $response9->assertSee('Workspace Sosmed');
    }

    public function test_sidebar_contains_encrypted_urls(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertStatus(200);

        // Verify that sidebar links point to encrypted URLs (/r/)
        $response->assertSee(RouteCipher::url('dashboard'));
        $response->assertSee(RouteCipher::url('predictions.index'));
        $response->assertSee(RouteCipher::url('leads.index'));
        $response->assertSee(RouteCipher::url('broadcasts.index'));
        $response->assertSee(RouteCipher::url('workspace-sosmed.index', ['tab' => 1]));
        $response->assertSee(RouteCipher::url('workspace-sosmed.index', ['tab' => 9]));
    }

    public function test_invalid_encrypted_token_returns_404(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/r/invalid-tampered-token-12345');
        $response->assertStatus(404);
    }

    public function test_parameterized_batch_detail_preserves_route_param_and_handles_stale_empty_token(): void
    {
        $user = User::factory()->create();
        $batch = \App\Models\BroadcastBatch::create([
            'user_id' => $user->id,
            'title' => 'CAMPAIGN ENCRYPTED DETAIL',
            'message' => 'Test message',
            'total_recipients' => 1,
            'total_sent' => 1,
            'total_failed' => 0,
            'delivery_rate' => 100,
            'status' => 'completed',
            'sent_at' => now(),
        ]);

        // Buka halaman detail batch langsung -> JS maskedToken di layout harus berisi token dengan batch ID, bukan token kosong 02d2-56c9-ceb7
        $expectedToken = RouteCipher::encode('broadcasts.batches.show', ['batch' => $batch->id]);
        $staleEmptyToken = RouteCipher::encode('broadcasts.batches.show', []);
        $this->assertNotSame($staleEmptyToken, $expectedToken);

        $detailRes = $this->actingAs($user)->get(route('broadcasts.batches.show', $batch));
        $detailRes->assertOk()
            ->assertSee($expectedToken, false)
            ->assertDontSee($staleEmptyToken, false);

        // Mengakses /r/{expectedToken} (hasil F5/refresh di browser) tetap tampil 200 OK
        $this->actingAs($user)
            ->get('/r/' . $expectedToken)
            ->assertOk()
            ->assertSee('CAMPAIGN ENCRYPTED DETAIL');

        // Mengakses token stale lama (tanpa parameter batch) tidak 500 error, melainkan redirect aman ke Manage Broadcast
        $this->actingAs($user)
            ->get('/r/' . $staleEmptyToken)
            ->assertRedirect(RouteCipher::url('broadcasts.index'));
    }
}
