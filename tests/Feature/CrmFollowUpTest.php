<?php

namespace Tests\Feature;

use App\Models\BroadcastBatch;
use App\Models\BroadcastReport;
use App\Models\CrmFollowUp;
use App\Models\RepeatOrderPrediction;
use App\Models\User;
use App\Services\BroadcastService;
use App\Services\CrmFollowUpService;
use App\Services\WatzapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CrmFollowUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_broadcast_automatically_creates_crm_ticket_and_inbound_reply_marks_responded(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed' => 'BJM.SOS.017 - SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);

        $prediction = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'KPL-11122026-001',
            'customer_vendor_name' => 'Rina Test',
            'no_hp_customer' => '6281234567811',
            'cabang' => 'BJMC',
            'item_code' => 'IPHONE',
            'dscription' => 'iPhone 15 128GB',
            'classification' => 'tinggi',
        ]);

        $batch = BroadcastBatch::create([
            'user_id' => $admin->id,
            'title' => 'Promo Akhir Tahun',
            'message' => 'Halo {nama}',
            'total_recipients' => 1,
            'status' => 'processing',
            'gateway_target' => 'broadcast',
        ]);

        $watzap = Mockery::mock(WatzapService::class);
        $watzap->shouldReceive('isBaileysBroadcastEnabled')->andReturn(true);
        $watzap->shouldReceive('sendOmnichannel')
            ->once()
            ->andReturn([
                'success' => true,
                'message_id' => 'WA_CRM_001',
                'message' => 'Sent',
                'sender_label' => 'QR 2 — Broadcast',
                'sender_phone' => '6285111000222',
            ]);

        $service = new BroadcastService($watzap);
        $report = $service->send(
            $prediction,
            'Halo Rina Test',
            $admin->id,
            null,
            $batch->id,
            'broadcast'
        );

        $this->assertEquals('sent', $report->status);

        $this->assertDatabaseHas('crm_follow_ups', [
            'broadcast_report_id' => $report->id,
            'kode_sosmed_norm' => 'SOSMED 17',
            'customer_name' => 'Rina Test',
            'phone_number' => '6281234567811',
            'status' => 'NEW',
            'campaign_title' => 'Promo Akhir Tahun',
        ]);

        // Simulate inbound WhatsApp reply -> NEW auto-upgrades to RESPONDED
        $updated = app(CrmFollowUpService::class)->markCustomerReplied('081234567811', 'Masih ada stok warna hitam kak?');
        $this->assertSame(1, $updated);

        $this->assertDatabaseHas('crm_follow_ups', [
            'broadcast_report_id' => $report->id,
            'status' => 'RESPONDED',
            'last_reply_snippet' => 'Masih ada stok warna hitam kak?',
        ]);
    }

    public function test_manager_sees_all_crm_data_while_admin_is_scoped_to_kode_sosmed(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin17 = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);
        $admin5 = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
        ]);

        $crm17 = CrmFollowUp::create([
            'user_id' => $admin17->id,
            'kode_sosmed' => 'BJM.SOS.017 - SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
            'customer_name' => 'Customer Sosmed 17',
            'phone_number' => '6281111111117',
            'sender_display' => 'Rafiqi 1 (+6285181925304)',
            'status' => 'NEW',
            'broadcasted_at' => now(),
        ]);

        $crm5 = CrmFollowUp::create([
            'user_id' => $admin5->id,
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
            'customer_name' => 'Customer Sosmed 5',
            'phone_number' => '6281111111105',
            'status' => 'ON PROGRESS HOT',
            'broadcasted_at' => now(),
        ]);

        // Manager sees both, and sees Pengirim Broadcast column (nama & nomor pengirim)
        $managerRes = $this->actingAs($manager)->get(route('crm.index'));
        $managerRes->assertOk()
            ->assertSee('Customer Sosmed 17')
            ->assertSee('Customer Sosmed 5')
            ->assertSee('Pengirim Broadcast')
            ->assertSee('Rafiqi 1')
            ->assertSee('+6285181925304')
            ->assertDontSee('PIC &amp; Report AR', false)
            ->assertDontSee('Belum ada PIC');

        // Admin SOSMED 17 only sees SOSMED 17
        $admin17Res = $this->actingAs($admin17)->get(route('crm.index'));
        $admin17Res->assertOk()
            ->assertSee('Customer Sosmed 17')
            ->assertDontSee('Customer Sosmed 5');

        // Admin SOSMED 17 cannot update Admin SOSMED 5's ticket
        $this->actingAs($admin17)
            ->patchJson(route('crm.update', $crm5), ['status' => 'WIN'])
            ->assertStatus(403);

        // Admin SOSMED 17 can update their own SOSMED 17 ticket
        $this->actingAs($admin17)
            ->patchJson(route('crm.update', $crm17), [
                'status' => 'WIN',
                'pic_name' => 'Marlina',
                'report_ar' => '260339991',
                'feedback' => 'Deal iPhone 15',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('crm_follow_ups', [
            'id' => $crm17->id,
            'status' => 'WIN',
            'pic_name' => 'Marlina',
            'report_ar' => '260339991',
            'feedback' => 'Deal iPhone 15',
        ]);
    }

    public function test_crm_backfill_sync_export_and_guest_restrictions(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $guest = User::factory()->create(['role' => 'guest']);

        $pred = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C-BACKFILL-1',
            'customer_vendor_name' => 'Budi Backfill',
            'no_hp_customer' => '6285555555501',
            'item_code' => 'SAMSUNG',
            'dscription' => 'Samsung A55',
            'classification' => 'tinggi',
        ]);

        BroadcastReport::create([
            'user_id' => $manager->id,
            'repeat_order_prediction_id' => $pred->id,
            'customer_vendor_code' => 'C-BACKFILL-1',
            'phone_number' => '6285555555501',
            'channel' => 'whatsapp',
            'message' => 'Promo Samsung',
            'status' => 'sent',
            'provider_response' => '[Pengirim: QR 2 — Broadcast (+6285111000222)] Sent',
            'sent_at' => now()->subDay(),
        ]);

        // Backfill sync imports sent report
        $syncRes = $this->actingAs($manager)->postJson(route('crm.sync'));
        $syncRes->assertOk()->assertJson(['success' => true, 'imported' => 1]);

        $this->assertDatabaseHas('crm_follow_ups', [
            'customer_name' => 'Budi Backfill',
            'phone_number' => '6285555555501',
            'status' => 'NEW',
        ]);

        // Export Excel returns spreadsheetml.sheet
        $exportRes = $this->actingAs($manager)->get(route('crm.export'));
        $exportRes->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $exportRes->headers->get('content-type')
        );

        // Guest can view (with masked phone 6285****501), cannot mutate/export
        $this->actingAs($guest)->get(route('crm.index'))->assertOk()->assertSee('6285****501')->assertDontSee('6285555555501');
        $this->actingAs($guest)->postJson(route('crm.sync'))->assertStatus(403);
        $this->actingAs($guest)->get(route('crm.export'))->assertStatus(403);
    }

    public function test_superadmin_can_assign_manager_role_and_kode_sosmed_to_users(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($superadmin)->post(route('settings.users.store'), [
            'name' => 'Rina Sosmed 12',
            'email' => 'rina12@gadgetmart.id',
            'role' => 'admin',
            'kode_sosmed' => 'BJM.SOS.012 - SOSMED 12',
            'password' => 'secret123',
        ])->assertRedirect();

        $createdUser = User::where('email', 'rina12@gadgetmart.id')->firstOrFail();
        $this->assertSame('admin', $createdUser->role);
        $this->assertSame('SOSMED 12', $createdUser->kode_sosmed_norm);
        $this->assertTrue($createdUser->canAccessFeature('crm'));
        $this->assertFalse($createdUser->canViewAllCrm());

        $this->actingAs($superadmin)->put(route('settings.users.permissions.update', $createdUser), [
            'role' => 'manager',
            'kode_sosmed' => '',
            'permissions' => ['crm', 'leads', 'broadcasts'],
        ])->assertRedirect();

        $createdUser->refresh();
        $this->assertSame('manager', $createdUser->role);
        $this->assertTrue($createdUser->canViewAllCrm());
    }

    public function test_crm_and_broadcast_report_display_response_rate_and_conversion_rate(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);

        $batch = BroadcastBatch::create([
            'user_id' => $manager->id,
            'title' => 'PROMO CONVERSION TEST',
            'message' => 'Halo Promo',
            'total_recipients' => 4,
            'total_sent' => 4,
            'total_failed' => 0,
            'delivery_rate' => 100.0,
            'status' => 'completed',
            'sent_at' => now(),
        ]);

        // 1 NEW, 1 RESPONDED, 1 WIN (pernah balas), 1 LOSE (tanpa balas)
        // Total = 4, Responded total (status RESPONDED + last_reply_at) = 2 (50%), WIN = 1 (25%, dari balas 50%)
        \App\Models\CrmFollowUp::create([
            'broadcast_batch_id' => $batch->id,
            'user_id' => $manager->id,
            'customer_name' => 'Customer New',
            'phone_number' => '628111111001',
            'campaign_title' => $batch->title,
            'status' => 'NEW',
        ]);
        \App\Models\CrmFollowUp::create([
            'broadcast_batch_id' => $batch->id,
            'user_id' => $manager->id,
            'customer_name' => 'Customer Responded',
            'phone_number' => '628111111002',
            'campaign_title' => $batch->title,
            'status' => 'RESPONDED',
            'last_reply_at' => now()->subHour(),
            'last_reply_snippet' => 'Berapa harganya?',
        ]);
        \App\Models\CrmFollowUp::create([
            'broadcast_batch_id' => $batch->id,
            'user_id' => $manager->id,
            'customer_name' => 'Customer Win Replied',
            'phone_number' => '628111111003',
            'campaign_title' => $batch->title,
            'status' => 'WIN',
            'last_reply_at' => now()->subMinutes(30),
            'last_reply_snippet' => 'Jadi ambil kak',
        ]);
        \App\Models\CrmFollowUp::create([
            'broadcast_batch_id' => $batch->id,
            'user_id' => $manager->id,
            'customer_name' => 'Customer Lose',
            'phone_number' => '628111111004',
            'campaign_title' => $batch->title,
            'status' => 'LOSE',
        ]);

        // Cek halaman CRM Follow-Up
        $crmRes = $this->followingRedirects()->actingAs($manager)->get(route('crm.index'));
        $crmRes->assertOk()
            ->assertSee('Response Rate')
            ->assertSee('50%')
            ->assertSee('2/4 balas WA')
            ->assertSee('Conversion Rate')
            ->assertSee('25%')
            ->assertSee('Dari balas: 50%');

        // Filter ?status=REPLIED menampilkan semua yang pernah balas (Customer Responded + Customer Win Replied)
        $repliedRes = $this->followingRedirects()->actingAs($manager)->get(route('crm.index', ['status' => 'REPLIED']));
        $repliedRes->assertOk()
            ->assertSee('Customer Responded')
            ->assertSee('Customer Win Replied')
            ->assertDontSee('Customer New')
            ->assertDontSee('Customer Lose');

        // Cek JSON Detail Batch (Modal di Manage Broadcast) & halaman Laporan Broadcast
        $showJson = $this->actingAs($manager)->getJson(route('broadcasts.batches.show', $batch));
        $showJson->assertOk()
            ->assertJsonPath('batch.responded_count', 2)
            ->assertJsonPath('batch.response_rate', 50)
            ->assertJsonPath('batch.win_count', 1)
            ->assertJsonPath('batch.conversion_rate', 25);

        $bcRes = $this->followingRedirects()->actingAs($manager)->get(route('broadcasts.index'));
        $bcRes->assertOk()
            ->assertSee('Response rate: 50%')
            ->assertSee('1 Closing WIN')
            ->assertSee('25%');
    }

    public function test_empty_protocol_webhook_does_not_mark_responded_and_migration_resets_phantom_rows(): void
    {
        $ticket = CrmFollowUp::create([
            'customer_name' => 'VENCI',
            'phone_number' => '6282139710938',
            'kode_sosmed_norm' => 'SOSMED 17',
            'status' => 'NEW',
        ]);

        // 1. Panggilan langsung markCustomerReplied dengan snippet kosong wajib diabaikan
        $ignoredCount = app(CrmFollowUpService::class)->markCustomerReplied('6282139710938', '   ');
        $this->assertSame(0, $ignoredCount);
        $this->assertSame('NEW', $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->last_reply_at);

        // 2. Webhook Baileys kosong / paket protokol tidak boleh menandai RESPONDED
        $webhookRes = $this->postJson('/api/watzap-webhook', [
            'event' => 'message',
            'payload' => [
                'id' => 'PROTO_MSG_' . uniqid(),
                'from' => '6282139710938@s.whatsapp.net',
                'to' => '6285181925304@s.whatsapp.net',
                'fromMe' => false,
                'body' => '',
                'hasMedia' => false,
            ],
        ]);
        $webhookRes->assertOk()->assertJsonPath('message', 'Protocol or empty message ignored');
        $this->assertSame('NEW', $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->last_reply_at);

        // 3. Migration cleanup mengembalikan baris RESPONDED palsu (last_reply_at terisi tapi snippet kosong & feedback kosong) ke NEW,
        // namun tetap menjaga baris RESPONDED asli yang memiliki last_reply_snippet
        $phantomTicket = CrmFollowUp::create([
            'customer_name' => 'Phantom Responded',
            'phone_number' => '6282100001111',
            'kode_sosmed_norm' => 'SOSMED 17',
            'status' => 'RESPONDED',
            'last_reply_at' => now()->subHours(16),
            'last_reply_snippet' => null,
        ]);

        $realRespondedTicket = CrmFollowUp::create([
            'customer_name' => 'Real Responded',
            'phone_number' => '6282100002222',
            'kode_sosmed_norm' => 'SOSMED 17',
            'status' => 'RESPONDED',
            'last_reply_at' => now()->subHours(2),
            'last_reply_snippet' => 'Oke kak mau warna biru',
        ]);

        $migration = require database_path('migrations/2026_12_15_090000_reset_phantom_responded_crm_tickets.php');
        $migration->up();

        $this->assertSame('NEW', $phantomTicket->fresh()->status);
        $this->assertNull($phantomTicket->fresh()->last_reply_at);

        $this->assertSame('RESPONDED', $realRespondedTicket->fresh()->status);
        $this->assertSame('Oke kak mau warna biru', $realRespondedTicket->fresh()->last_reply_snippet);
    }

    public function test_read_receipt_marks_crm_hanya_dibaca_and_computes_read_conversion_metrics(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);

        $batch = \App\Models\BroadcastBatch::create([
            'user_id' => $manager->id,
            'title' => 'Campaign Read Receipt',
            'channel' => 'baileys',
            'message' => 'Promo spesial read receipt',
            'total_recipients' => 4,
            'total_sent' => 3,
            'total_failed' => 1,
            'delivery_rate' => 75.0,
            'status' => 'completed',
            'sent_at' => now(),
        ]);

        // Report 1: akan menjadi Hanya Dibaca (dibaca tanpa membalas)
        $rReadOnly = BroadcastReport::create([
            'user_id' => $manager->id,
            'broadcast_batch_id' => $batch->id,
            'customer_vendor_code' => 'C-READ-1',
            'phone_number' => '628111000111',
            'channel' => 'baileys',
            'message' => 'Halo Budi',
            'status' => 'sent',
            'external_message_id' => 'WA_MSG_READ_ONLY',
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);

        // Report 2: dibaca dan membalas (Responded)
        $rReplied = BroadcastReport::create([
            'user_id' => $manager->id,
            'broadcast_batch_id' => $batch->id,
            'customer_vendor_code' => 'C-REP-2',
            'phone_number' => '628111000222',
            'channel' => 'baileys',
            'message' => 'Halo Sinta',
            'status' => 'sent',
            'external_message_id' => 'WA_MSG_REPLIED',
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);

        // Report 3: hanya terkirim (belum dibaca)
        BroadcastReport::create([
            'user_id' => $manager->id,
            'broadcast_batch_id' => $batch->id,
            'customer_vendor_code' => 'C-SENT-3',
            'phone_number' => '628111000333',
            'channel' => 'baileys',
            'message' => 'Halo Rudi',
            'status' => 'sent',
            'external_message_id' => 'WA_MSG_SENT_ONLY',
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);

        // Report 4: gagal kirim
        BroadcastReport::create([
            'user_id' => $manager->id,
            'broadcast_batch_id' => $batch->id,
            'customer_vendor_code' => 'C-FAIL-4',
            'phone_number' => '628111000444',
            'channel' => 'baileys',
            'message' => 'Halo Gagal',
            'status' => 'failed',
            'delivery_status' => 'failed',
        ]);

        $crmReadOnly = CrmFollowUp::create([
            'broadcast_report_id' => $rReadOnly->id,
            'broadcast_batch_id' => $batch->id,
            'customer_name' => 'Budi Hanya Baca',
            'phone_number' => '628111000111',
            'campaign_title' => 'Campaign Read Receipt',
            'status' => 'NEW',
            'broadcast_delivery_status' => 'sent',
        ]);

        $crmReplied = CrmFollowUp::create([
            'broadcast_report_id' => $rReplied->id,
            'broadcast_batch_id' => $batch->id,
            'customer_name' => 'Sinta Balas WA',
            'phone_number' => '628111000222',
            'campaign_title' => 'Campaign Read Receipt',
            'status' => 'RESPONDED',
            'last_reply_at' => now(),
            'last_reply_snippet' => 'Berapa cicilannya?',
            'broadcast_delivery_status' => 'read',
            'broadcast_read_at' => now(),
        ]);

        // 1. Webhook ACK Read (centang 2 biru, ack = 4) untuk WA_MSG_READ_ONLY
        $this->postJson('/api/watzap-webhook', [
            'event' => 'message.status_update',
            'payload' => [
                'id' => 'WA_MSG_READ_ONLY',
                'phone' => '628111000111',
                'ack' => 4,
            ],
        ])->assertOk();

        // 2. Pastikan ACK delivered belakangan tidak menurunkan status read kembali ke delivered
        $this->postJson('/api/watzap-webhook', [
            'event' => 'message.status_update',
            'payload' => [
                'id' => 'WA_MSG_READ_ONLY',
                'phone' => '628111000111',
                'ack' => 3,
            ],
        ])->assertOk();

        // Status CRM Budi tetap NEW (tidak jadi RESPONDED), namun ditandai read -> Hanya Dibaca
        $this->assertSame('read', $rReadOnly->fresh()->delivery_status);
        $this->assertNotNull($rReadOnly->fresh()->read_at);
        $this->assertSame('NEW', $crmReadOnly->fresh()->status);
        $this->assertSame('read', $crmReadOnly->fresh()->broadcast_delivery_status);
        $this->assertNotNull($crmReadOnly->fresh()->broadcast_read_at);

        // Tandai rReplied juga terbaca agar agregat report = 2 dibaca dari 4 target (50%) dan 3 terkirim (66.7%)
        $rReplied->update(['delivery_status' => 'read', 'delivered_at' => now(), 'read_at' => now()]);

        // 3. Cek tampilan CRM Follow-Up & filter READ_ONLY
        $crmPage = $this->followingRedirects()->actingAs($manager)->get(route('crm.index'));
        $crmPage->assertOk()
            ->assertSee('Hanya Dibaca')
            ->assertSee('Total dibaca: 100%');

        $readOnlyPage = $this->followingRedirects()->actingAs($manager)->get(route('crm.index', ['status' => 'READ_ONLY']));
        $readOnlyPage->assertOk()
            ->assertSee('Budi Hanya Baca')
            ->assertDontSee('Sinta Balas WA');

        // 4. Cek Manage Broadcast & Detail Batch JSON (2 dibaca dari 4 target = 50%, dari 3 terkirim = 66.7%)
        $this->followingRedirects()->actingAs($manager)->get(route('broadcasts.index'))
            ->assertOk()
            ->assertSee('Pesan Dibaca')
            ->assertSee('50% target')
            ->assertSee('66.7% terkirim');

        $this->actingAs($manager)->getJson(route('broadcasts.batches.show', $batch))
            ->assertOk()
            ->assertJsonPath('batch.total_recipients', 4)
            ->assertJsonPath('batch.total_sent', 3)
            ->assertJsonPath('batch.delivery_rate', 75)
            ->assertJsonPath('batch.read_count', 2)
            ->assertJsonPath('batch.read_from_total_rate', 50)
            ->assertJsonPath('batch.read_from_sent_rate', 66.7)
            ->assertJsonPath('batch.responded_count', 1);
    }

    public function test_crm_index_orders_newest_broadcast_data_first_regardless_of_status(): void
    {
        $manager = User::factory()->create(['role' => 'superadmin']);

        CrmFollowUp::create([
            'user_id' => $manager->id,
            'customer_name' => 'Old Responded Client',
            'phone_number' => '6281200000001',
            'status' => 'RESPONDED',
            'last_reply_at' => now()->subDays(2),
            'broadcasted_at' => now()->subDays(5),
        ]);

        CrmFollowUp::create([
            'user_id' => $manager->id,
            'customer_name' => 'Newest Broadcast Client',
            'phone_number' => '6281200000002',
            'status' => 'NEW',
            'broadcasted_at' => now()->subMinutes(5),
        ]);

        $res = $this->followingRedirects()->actingAs($manager)->get(route('crm.index'));
        $res->assertOk();

        $content = $res->getContent();
        $newestPos = strpos($content, 'Newest Broadcast Client');
        $oldPos = strpos($content, 'Old Responded Client');

        $this->assertNotFalse($newestPos);
        $this->assertNotFalse($oldPos);
        $this->assertLessThan($oldPos, $newestPos);
    }
}
