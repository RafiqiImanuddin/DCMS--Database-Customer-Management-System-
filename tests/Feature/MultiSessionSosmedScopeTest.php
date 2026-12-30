<?php

namespace Tests\Feature;

use App\Models\BroadcastBatch;
use App\Models\BroadcastDevice;
use App\Models\CrossSelling;
use App\Models\RepeatOrderPrediction;
use App\Models\Setting;
use App\Models\SosmedKeep;
use App\Models\User;
use App\Services\RepeatOrderPredictor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiSessionSosmedScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_username_or_kode_sosmed_and_email_remains_working(): void
    {
        $admin17 = User::factory()->create([
            'name' => 'Admin SOSMED 17',
            'email' => 'sosmed17@dcms.local',
            'username' => 'sosmed 17',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
            'password' => Hash::make('admin123'),
        ]);

        $manager = User::factory()->create([
            'name' => 'Manager Utama',
            'email' => 'manager@gadgetmart.id',
            'role' => 'manager',
            'password' => Hash::make('secret123'),
        ]);

        // 1. Login via username "sosmed 17" (tanpa dashboard, redirect ke Master Customer / predictions.index)
        $this->post(route('login'), [
            'email' => 'sosmed 17',
            'password' => 'admin123',
        ])->assertRedirect(route('predictions.index'));
        $this->assertAuthenticatedAs($admin17);

        // Logout then login via compact variant "sosmed17" (uppercase/no space)
        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => 'SOSMED17',
            'password' => 'admin123',
        ])->assertRedirect(route('predictions.index'));
        $this->assertAuthenticatedAs($admin17);

        // Wrong password fails
        $this->post(route('logout'));
        $this->from(route('login'))
            ->post(route('login'), ['email' => 'sosmed 17', 'password' => 'wrongpass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Traditional email login continues working
        $this->post(route('login'), [
            'email' => 'manager@gadgetmart.id',
            'password' => 'secret123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($manager);
    }

    public function test_superadmin_can_generate_sosmed_accounts_in_bulk_and_edit_username(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($superadmin)
            ->post(route('settings.users.generate_sosmed'), [
                'start_number' => 16,
                'end_number' => 18,
                'default_password' => 'admin123',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $u17 = User::where('username', 'sosmed 17')->firstOrFail();
        $this->assertSame('admin', $u17->role);
        $this->assertSame('SOSMED 17', $u17->kode_sosmed_norm);

        // Verify generated account can authenticate immediately
        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => 'sosmed 17',
            'password' => 'admin123',
        ])->assertRedirect(route('predictions.index'));
        $this->assertAuthenticatedAs($u17);

        // Verify Superadmin can update username + kode_sosmed via User Management
        $this->actingAs($superadmin)
            ->put(route('settings.users.permissions.update', $u17), [
                'role' => 'admin',
                'username' => 'admin_s17',
                'kode_sosmed' => 'BJM.SOS.017 - SOSMED 17',
                'permissions' => ['dashboard', 'workspace_format_keep', 'predictions'],
            ])
            ->assertRedirect();

        $u17->refresh();
        $this->assertSame('admin_s17', $u17->username);
        $this->assertSame('SOSMED 17', $u17->kode_sosmed_norm);
    }

    public function test_format_keep_is_strictly_scoped_per_admin_kode_sosmed_and_protects_mutations(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin17 = User::factory()->create([
            'username' => 'sosmed 17',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);

        $keep17 = SosmedKeep::create([
            'nama' => 'Customer Tujuh Belas',
            'nomor_wa' => '6281111111117',
            'barang_keep' => 'iPhone 15',
            'kode_sosmed' => 'BJM.SOS.017 - SOSMED 17',
            'status' => 'PENDING',
        ]);

        $keep5 = SosmedKeep::create([
            'nama' => 'Customer Lima',
            'nomor_wa' => '6281111111105',
            'barang_keep' => 'Samsung A55',
            'kode_sosmed' => 'SOSMED 5',
            'status' => 'PENDING',
        ]);

        $keep1 = SosmedKeep::create([
            'nama' => 'Customer Satu',
            'nomor_wa' => '6281111111101',
            'barang_keep' => 'Xiaomi 14',
            'kode_sosmed' => 'SOSMED 1',
            'status' => 'PENDING',
        ]);

        // Admin SOSMED 17 sees only SOSMED 17 (must NOT see SOSMED 5 or false-match SOSMED 1)
        $res17 = $this->actingAs($admin17)->getJson('/api/sosmed-keeps');
        $res17->assertOk()->assertJsonPath('total', 1);
        $this->assertSame('Customer Tujuh Belas', $res17->json('data.0.nama'));

        // Latest polling is also scoped
        $latest17 = $this->actingAs($admin17)->getJson('/api/sosmed-keeps/latest?after_id=0');
        $latest17->assertOk()->assertJsonPath('latest_id', $keep17->id);

        // Mutating another admin's Format Keep row returns 403
        $this->actingAs($admin17)
            ->postJson('/api/update-keep-status', ['id' => $keep5->id, 'status' => 'WIN'])
            ->assertStatus(403);
        $this->actingAs($admin17)
            ->postJson('/api/update-report-ar', ['id' => $keep5->id, 'arDoc' => 'AR-999'])
            ->assertStatus(403);
        $this->actingAs($admin17)
            ->postJson('/api/assign-keep-fu', ['id' => $keep5->id, 'nama_fu' => 'Test', 'nomor_fu' => '08123456789'])
            ->assertStatus(403);

        // Mutating own SOSMED 17 row succeeds
        $this->actingAs($admin17)
            ->postJson('/api/update-keep-status', ['id' => $keep17->id, 'status' => 'ON PROGRESS'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('ON PROGRESS', $keep17->fresh()->status);

        // Manager sees all 3 rows
        $resMgr = $this->actingAs($manager)->getJson('/api/sosmed-keeps');
        $resMgr->assertOk()->assertJsonPath('total', 3);
    }

    public function test_master_customer_predictions_rebuild_and_scoping_isolate_per_admin_kode_sosmed(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin17 = User::factory()->create([
            'username' => 'sosmed 17',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);

        // Fallback SosmedKeep for Customer C (who bought via regular store sales in CrossSelling)
        SosmedKeep::create([
            'nama' => 'Customer C Keep17',
            'nomor_wa' => '6281333333303',
            'barang_keep' => 'Oppo Reno',
            'kode_sosmed' => 'SOSMED 17',
            'status' => 'WIN',
        ]);

        // Customer A: Explicit Sosmed 17 in CrossSelling.slp_name
        CrossSelling::create([
            'customer_vendor_code' => 'CUST-A17',
            'customer_vendor_name' => 'Customer A Tujuh Belas',
            'no_hp_customer' => '6281111111101',
            'cabang' => 'BJMC',
            'item_code' => 'GAD.SAM.A55',
            'dscription' => 'Samsung A55',
            'slp_name' => 'BJM.SOS.017 - SOSMED 17',
            'posting_date' => '2026-11-10',
            'quantity' => 1,
            'harga_jual' => 5000000,
        ]);

        // Customer B: Explicit Sosmed 5 in CrossSelling.slp_name
        CrossSelling::create([
            'customer_vendor_code' => 'CUST-B05',
            'customer_vendor_name' => 'Customer B Lima',
            'no_hp_customer' => '6281222222202',
            'cabang' => 'BJMC',
            'item_code' => 'GAD.XMI.14',
            'dscription' => 'Xiaomi 14',
            'slp_name' => 'BJM.SOS.005 - SOSMED 5',
            'posting_date' => '2026-11-12',
            'quantity' => 1,
            'harga_jual' => 7000000,
        ]);

        // Customer C: Regular SPG in CrossSelling, matched to SOSMED 17 via SosmedKeep phone
        CrossSelling::create([
            'customer_vendor_code' => 'CUST-C17',
            'customer_vendor_name' => 'Customer C Fallback17',
            'no_hp_customer' => '6281333333303',
            'cabang' => 'BJMA',
            'item_code' => 'GAD.OPP.R12',
            'dscription' => 'Oppo Reno 12',
            'slp_name' => 'SPG TOKO BJMA',
            'posting_date' => '2026-11-14',
            'quantity' => 1,
            'harga_jual' => 4500000,
        ]);

        // Customer D: Regular SPG with no Sosmed history
        CrossSelling::create([
            'customer_vendor_code' => 'CUST-D00',
            'customer_vendor_name' => 'Customer D Unassigned',
            'no_hp_customer' => '6281444444404',
            'cabang' => 'BJMC',
            'item_code' => 'GAD.VIV.V40',
            'dscription' => 'Vivo V40',
            'slp_name' => 'SPG REGULER',
            'posting_date' => '2026-11-15',
            'quantity' => 1,
            'harga_jual' => 6000000,
        ]);

        app(RepeatOrderPredictor::class)->rebuild();

        $predA = RepeatOrderPrediction::where('customer_vendor_code', 'CUST-A17')->firstOrFail();
        $predB = RepeatOrderPrediction::where('customer_vendor_code', 'CUST-B05')->firstOrFail();
        $predC = RepeatOrderPrediction::where('customer_vendor_code', 'CUST-C17')->firstOrFail();
        $predD = RepeatOrderPrediction::where('customer_vendor_code', 'CUST-D00')->firstOrFail();

        $this->assertSame('SOSMED 17', $predA->kode_sosmed_norm);
        $this->assertSame('SOSMED 5', $predB->kode_sosmed_norm);
        $this->assertSame('SOSMED 17', $predC->kode_sosmed_norm);
        $this->assertNull($predD->kode_sosmed_norm);

        // Admin SOSMED 17 sees A & C only, not B or D
        $adminRes = $this->followingRedirects()->actingAs($admin17)->get(route('predictions.index'));
        $adminRes->assertOk()
            ->assertSee('Mode Admin: SOSMED 17')
            ->assertSee('Customer A Tujuh Belas')
            ->assertSee('Customer C Fallback17')
            ->assertDontSee('Customer B Lima')
            ->assertDontSee('Customer D Unassigned');

        // Admin SOSMED 17 cannot assign or single-broadcast Customer B
        $this->actingAs($admin17)->post(route('predictions.assign'), [
            'prediction_ids' => [$predB->id],
        ]);
        $this->assertDatabaseMissing('lead_customers', [
            'user_id' => $admin17->id,
            'repeat_order_prediction_id' => $predB->id,
        ]);

        $this->actingAs($admin17)->post(route('broadcasts.store', $predB), [
            'message' => 'Test unauthorized',
            'gateway_target' => 'broadcast',
        ])->assertStatus(403);

        // Manager sees ALL 4 customers and can assign Customer D to SOSMED 17
        $mgrRes = $this->followingRedirects()->actingAs($manager)->get(route('predictions.index'));
        $mgrRes->assertOk()
            ->assertSee('Mode Manager: Semua Kode Sosmed')
            ->assertSee('Customer A Tujuh Belas')
            ->assertSee('Customer B Lima')
            ->assertSee('Customer D Unassigned');

        $this->actingAs($manager)->post(route('predictions.assign_sosmed'), [
            'prediction_ids' => [$predD->id],
            'kode_sosmed' => 'SOSMED 17',
        ])->assertRedirect();

        $this->assertSame('SOSMED 17', $predD->fresh()->kode_sosmed_norm);

        // Now Admin SOSMED 17 can see Customer D too
        $this->followingRedirects()
            ->actingAs($admin17)
            ->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('Customer D Unassigned');
    }

    public function test_each_admin_sosmed_has_isolated_broadcast_qr_devices_and_cannot_access_other_admins_devices(): void
    {
        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bc-bot.example.com');
        Setting::set('baileys_broadcast_api_key', 'secret-bc-key');

        Http::fake([
            '*' => Http::response([
                'online' => false,
                'status' => 'WAITING_QR',
                'hasQR' => true,
                'qr' => 'data:image/png;base64,FAKEQR',
            ], 200),
        ]);

        $manager = User::factory()->create(['role' => 'manager']);
        $admin5 = User::factory()->create([
            'name' => 'Admin SOSMED 5',
            'username' => 'sosmed 5',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
        ]);
        $admin17 = User::factory()->create([
            'name' => 'Admin SOSMED 17',
            'username' => 'sosmed 17',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);

        // Admin SOSMED 5 adds own broadcast QR device
        $resAdd5 = $this->actingAs($admin5)->postJson(route('settings.watzap.devices.store'), [
            'label' => 'WA SOSMED 5',
        ]);
        $resAdd5->assertOk()->assertJsonPath('success', true);
        $dev5 = BroadcastDevice::where('label', 'WA SOSMED 5')->firstOrFail();
        $this->assertSame($admin5->id, $dev5->user_id);
        $this->assertSame('SOSMED 5', $dev5->kode_sosmed_norm);
        $this->assertSame('data:image/png;base64,FAKEQR', $resAdd5->json('device.qr'));

        // Admin SOSMED 17 adds own broadcast QR device
        $resAdd17 = $this->actingAs($admin17)->postJson(route('settings.watzap.devices.store'), [
            'label' => 'WA SOSMED 17',
        ]);
        $resAdd17->assertOk()->assertJsonPath('success', true);
        $dev17 = BroadcastDevice::where('label', 'WA SOSMED 17')->firstOrFail();
        $this->assertSame($admin17->id, $dev17->user_id);
        $this->assertSame('SOSMED 17', $dev17->kode_sosmed_norm);

        // Admin SOSMED 5 sees only WA SOSMED 5 in WhatsApp settings and NOT secret gateway config or WA SOSMED 17
        $this->followingRedirects()
            ->actingAs($admin5)
            ->get(route('settings.watzap.index'))
            ->assertOk()
            ->assertSee('WhatsApp Broadcast Saya (SOSMED 5)')
            ->assertSee('WA SOSMED 5')
            ->assertDontSee('WA SOSMED 17')
            ->assertDontSee('Konfigurasi Server Gateway');

        // Admin SOSMED 5 sees only WA SOSMED 5 in Leads Customer sender dropdown
        $this->followingRedirects()
            ->actingAs($admin5)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('WA SOSMED 5')
            ->assertDontSee('WA SOSMED 17');

        // Admin SOSMED 5 cannot manage (edit/pair/reset/delete) Admin SOSMED 17's device
        $this->actingAs($admin5)->patchJson(route('settings.watzap.devices.update', $dev17), ['label' => 'Hacked'])->assertStatus(403);
        $this->actingAs($admin5)->postJson(route('settings.watzap.devices.reset', $dev17))->assertStatus(403);
        $this->actingAs($admin5)->deleteJson(route('settings.watzap.devices.destroy', $dev17))->assertStatus(403);

        // Admin SOSMED 5 cannot tamper gateway_target to broadcast using Admin SOSMED 17's device
        $pred5 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C-DEV5',
            'customer_vendor_name' => 'Target Lima',
            'no_hp_customer' => '6281555555505',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
            'item_code' => 'GAD.SAM.A55',
            'classification' => 'tinggi',
        ]);
        $this->actingAs($admin5)->post(route('broadcasts.store', $pred5), [
            'message' => 'Promo A55',
            'gateway_target' => 'device:' . $dev17->id,
        ])->assertStatus(403);

        // Manager sees both WA SOSMED 5 and WA SOSMED 17
        $this->followingRedirects()
            ->actingAs($manager)
            ->get(route('settings.watzap.index'))
            ->assertOk()
            ->assertSee('WA SOSMED 5')
            ->assertSee('WA SOSMED 17');
    }

    public function test_manager_can_monitor_whatsapp_settings_all_admin_broadcast_reports_and_incoming_device_inbox_webhook(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $admin5 = User::factory()->create([
            'name' => 'Admin Lima',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
        ]);
        $admin17 = User::factory()->create([
            'name' => 'Admin Tujuh Belas',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);

        // 1. Manager has default access to Pengaturan WhatsApp in sidebar
        $this->assertTrue($manager->canAccessFeature('watzap_settings'));
        $this->followingRedirects()
            ->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pengaturan WhatsApp');

        // 2. Manager sees ALL BroadcastBatches across admins in Laporan Broadcast
        $batch5 = BroadcastBatch::create([
            'user_id' => $admin5->id,
            'title' => 'Kampanye Sosmed 5',
            'message' => 'Promo A',
            'total_recipients' => 1,
            'total_sent' => 1,
            'total_failed' => 0,
            'delivery_rate' => 100,
            'status' => 'completed',
            'sent_at' => now(),
        ]);
        $batch17 = BroadcastBatch::create([
            'user_id' => $admin17->id,
            'title' => 'Kampanye Sosmed 17',
            'message' => 'Promo B',
            'total_recipients' => 1,
            'total_sent' => 1,
            'total_failed' => 0,
            'delivery_rate' => 100,
            'status' => 'completed',
            'sent_at' => now(),
        ]);

        $this->followingRedirects()
            ->actingAs($admin5)
            ->get(route('broadcasts.index'))
            ->assertOk()
            ->assertSee('Kampanye Sosmed 5')
            ->assertDontSee('Kampanye Sosmed 17');

        $this->followingRedirects()
            ->actingAs($manager)
            ->get(route('broadcasts.index'))
            ->assertOk()
            ->assertSee('Kampanye Sosmed 5')
            ->assertSee('Kampanye Sosmed 17')
            ->assertSee('SOSMED 5')
            ->assertSee('SOSMED 17');

        $this->followingRedirects()
            ->actingAs($manager)
            ->get(route('broadcasts.batches.show', $batch17))
            ->assertOk()
            ->assertSee('Kampanye Sosmed 17');

        // 3. Secondary broadcast session inbox webhook records gateway_phone without overwriting primary QR 1 bot phone
        cache()->put('baileys_bot_phone', '6285111426699', now()->addHour());
        $msgFile = public_path('workspace-sosmed/watzap_messages.json');
        $hadMsgFile = file_exists($msgFile);
        $origMsgContent = $hadMsgFile ? file_get_contents($msgFile) : null;
        $uniqueMsgId = 'MSG_ADMIN5_' . uniqid('', true);

        try {
            $webhookRes = $this->postJson('/api/watzap-webhook', [
                'event' => 'message',
                'payload' => [
                    'id' => $uniqueMsgId,
                    'from' => '6281999888777@s.whatsapp.net',
                    'to' => '6285181925305@s.whatsapp.net',
                    'fromMe' => false,
                    'body' => 'Halo kak stoknya ready?',
                    'pushname' => 'Prospek Admin 5',
                    'session' => 'bc_admin5_key',
                ],
            ]);
            $webhookRes->assertOk();
            $this->assertSame('6285111426699', cache()->get('baileys_bot_phone'));
            $this->assertDatabaseHas('whatsapp_chats', [
                'phone_number' => '6281999888777',
                'last_message' => 'Halo kak stoknya ready?',
            ]);
        } finally {
            if ($hadMsgFile && $origMsgContent !== null) {
                file_put_contents($msgFile, $origMsgContent);
            } elseif (! $hadMsgFile && file_exists($msgFile)) {
                @unlink($msgFile);
            }
        }
    }

    public function test_format_keep_submenu_items_can_be_toggled_individually_without_forced_fallbacks(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
            'permissions' => ['workspace_format_keep', 'predictions', 'leads', 'crm', 'watzap_settings'],
        ]);

        $this->assertTrue($admin->canAccessFeature('workspace_format_keep'));
        $this->assertFalse($admin->canAccessFeature('workspace_ola_cabang'));
        $this->assertFalse($admin->canAccessFeature('workspace_customer_segmentation'));
        $this->assertFalse($admin->canAccessFeature('workspace_auto_fu_h1'));
        $this->assertFalse($admin->canAccessFeature('workspace_cek_ar'));
        $this->assertFalse($admin->canAccessFeature('workspace_tracking_ar'));
        $this->assertFalse($admin->canAccessFeature('workspace_klaim_ar'));

        $res = $this->followingRedirects()
            ->actingAs($admin)
            ->get(route('workspace-sosmed.index', ['tab' => 4]));

        $res->assertOk()
            ->assertSee('Format Keep Customer')
            ->assertDontSee('Dashboard OLA Cabang')
            ->assertDontSee('Customer Segmentation')
            ->assertDontSee('Auto Follow Up H+1')
            ->assertDontSee('Log Render Baileys');
    }

    public function test_sosmed_dcms_local_accounts_share_uniform_default_permissions_and_bulk_sync(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $regularAdmin = User::factory()->create([
            'name' => 'Admin Biasa',
            'email' => 'admin.toko@gadgetmart.id',
            'role' => 'admin',
            'permissions' => ['dashboard', 'monitoring_sales'],
        ]);

        // Bulk generate sosmed 5..6 -> otomatis memakai preset seragam SOSMED Admin
        $this->actingAs($superadmin)
            ->post(route('settings.users.generate_sosmed'), [
                'start_number' => 5,
                'end_number' => 6,
                'default_password' => 'admin123',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $expected = User::defaultSosmedAdminPermissions();
        $sosmed5 = User::where('email', 'sosmed5@dcms.local')->firstOrFail();
        $sosmed6 = User::where('email', 'sosmed6@dcms.local')->firstOrFail();

        $this->assertTrue($sosmed5->isSosmedAdminAccount());
        $this->assertSame($expected, $sosmed5->permissions);
        $this->assertSame($expected, $sosmed6->permissions);
        $this->assertFalse($sosmed5->canAccessFeature('predictions_assign'));
        $this->assertFalse($sosmed5->canAccessFeature('predictions_download'));
        $this->assertFalse($sosmed5->canAccessFeature('workspace_ola_cabang'));
        $this->assertFalse($sosmed5->canAccessFeature('dashboard'));
        $this->assertTrue($sosmed5->canAccessFeature('workspace_format_keep'));
        $this->assertTrue($sosmed5->canAccessFeature('broadcasts_create'));

        // Ubah izin sosmed5 lalu klik "Samakan Izin Sosmed" -> kembali seragam
        $sosmed5->update(['permissions' => ['dashboard', 'workspace_ola_cabang']]);

        $this->actingAs($superadmin)
            ->post(route('settings.users.sync_sosmed_defaults'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($expected, $sosmed5->fresh()->permissions);
        $this->assertSame($expected, $sosmed6->fresh()->permissions);
        // Admin non-sosmed tidak ikut tertimpa
        $this->assertSame(['dashboard', 'monitoring_sales'], $regularAdmin->fresh()->permissions);

        // Reset default pada akun sosmed5@dcms.local menggunakan preset SOSMED Admin (bukan admin penuh)
        $this->actingAs($superadmin)
            ->put(route('settings.users.permissions.update', $sosmed5), [
                'action' => 'reset_default',
            ])
            ->assertRedirect();

        $sosmed5->refresh();
        $this->assertNull($sosmed5->permissions);
        $this->assertSame($expected, $sosmed5->getEffectivePermissions());
        $this->assertFalse($sosmed5->canAccessFeature('workspace_ola_cabang'));
        $this->assertTrue($sosmed5->canAccessFeature('workspace_format_keep'));
    }

    public function test_marketplace_keep_dashboard_tab_is_separated_and_permission_gated(): void
    {
        $this->assertSame(13, \App\Support\WorkspaceUrlCipher::decode('b4e9-7c21-3f8a'));
        $this->assertSame('b4e9-7c21-3f8a', \App\Support\RouteCipher::encode('workspace-sosmed.index', ['tab' => 13]));

        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $resSuper = $this->actingAs($superadmin)->get('/r/b4e9-7c21-3f8a');
        $resSuper->assertOk()
            ->assertSee('Dashboard Marketplace')
            ->assertSee('Format Keep Marketplace (Online)')
            ->assertSee('id="tabContent13"', false);

        // Admin tanpa workspace_marketplace hanya melihat Format Keep reguler tanpa tab Marketplace
        $keepOnlyAdmin = User::factory()->create([
            'role' => 'admin',
            'permissions' => ['workspace_format_keep'],
        ]);
        $resKeepOnly = $this->actingAs($keepOnlyAdmin)->get('/r/c4cf-6d71-6599');
        $resKeepOnly->assertOk()
            ->assertSee('Format Keep Customer')
            ->assertDontSee('id="tabContent13"', false)
            ->assertDontSee('Dashboard Marketplace');

        // Akses ke Tab 13 tanpa izin workspace_marketplace otomatis diarahkan ke tab izinnya (Tab 4), tidak merender Tab 13
        $resDenied = $this->actingAs($keepOnlyAdmin)->get('/r/b4e9-7c21-3f8a');
        $resDenied->assertOk()->assertDontSee('id="tabContent13"', false);
    }

    public function test_closing_rate_cabang_dashboard_tab_is_separated_and_permission_gated(): void
    {
        $this->assertSame(14, \App\Support\WorkspaceUrlCipher::decode('c7a2-8e4f-1b9d'));
        $this->assertSame('c7a2-8e4f-1b9d', \App\Support\RouteCipher::encode('workspace-sosmed.index', ['tab' => 14]));

        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $resSuper = $this->actingAs($superadmin)->get('/r/c7a2-8e4f-1b9d');
        $resSuper->assertOk()
            ->assertSee('Top Closing Rate Cabang')
            ->assertSee('Top Performance Closing Rate Cabang')
            ->assertSee('id="tabContent14"', false);

        // Admin tanpa workspace_closing_rate_cabang tidak merender Tab 14
        $keepOnlyAdmin = User::factory()->create([
            'role' => 'admin',
            'permissions' => ['workspace_format_keep'],
        ]);
        $resDenied = $this->actingAs($keepOnlyAdmin)->get('/r/c7a2-8e4f-1b9d');
        $resDenied->assertOk()->assertDontSee('id="tabContent14"', false);
    }

    public function test_baileys_session_sync_tunnel_url_updates_gateway_settings(): void
    {
        \App\Models\Setting::set('baileys_bot_api_key', 'dcms-secret-key');

        $this->withHeaders(['X-Api-Key' => 'wrong-key'])
            ->postJson('/api/baileys-session?action=sync-tunnel-url', [
                'url' => 'https://demo-tunnel.trycloudflare.com',
            ])
            ->assertStatus(401);

        $this->withHeaders(['X-Api-Key' => 'dcms-secret-key'])
            ->postJson('/api/baileys-session?action=sync-tunnel-url', [
                'url' => 'http://127.0.0.1:3000',
            ])
            ->assertStatus(422);

        $this->withHeaders(['X-Api-Key' => 'dcms-secret-key'])
            ->postJson('/api/baileys-session?action=sync-tunnel-url', [
                'url' => 'https://demo-tunnel.trycloudflare.com/',
                'sync_broadcast' => true,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'baileys_bot_url' => 'https://demo-tunnel.trycloudflare.com',
                'baileys_broadcast_url' => 'https://demo-tunnel.trycloudflare.com',
            ]);

        $this->assertSame('https://demo-tunnel.trycloudflare.com', \App\Models\Setting::get('baileys_bot_url'));
        $this->assertSame('https://demo-tunnel.trycloudflare.com', \App\Models\Setting::get('baileys_broadcast_url'));
    }

    public function test_update_keep_phone_normalizes_number_and_enforces_scope_and_guest_restrictions(): void
    {
        $keep = \App\Models\SosmedKeep::create([
            'nama' => 'Budi Santoso',
            'nomor_wa' => '628111000222',
            'barang_keep' => 'iPhone 15',
            'kode_sosmed' => 'SOSMED 17',
            'status' => 'PENDING',
        ]);

        // Guest tidak boleh mengubah nomor HP konsumen
        $guest = User::factory()->create(['role' => 'guest']);
        $this->actingAs($guest)
            ->postJson('/api/update-keep-phone', ['id' => $keep->id, 'nomor_wa' => '081234567890'])
            ->assertStatus(403);

        // Admin lain (kode berbeda) tidak boleh mengubah
        $otherAdmin = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed_norm' => 'SOSMED 22',
            'permissions' => ['workspace_format_keep'],
        ]);
        $this->actingAs($otherAdmin)
            ->postJson('/api/update-keep-phone', ['id' => $keep->id, 'nomor_wa' => '081234567890'])
            ->assertStatus(403);

        // Format nomor tidak valid ditolak (422)
        $ownerAdmin = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed_norm' => 'SOSMED 17',
            'permissions' => ['workspace_format_keep'],
        ]);
        $this->actingAs($ownerAdmin)
            ->postJson('/api/update-keep-phone', ['id' => $keep->id, 'nomor_wa' => '1234'])
            ->assertStatus(422);

        // Admin pemilik (atau Manager) berhasil edit & menormalkan nomor 08 -> 628
        $this->actingAs($ownerAdmin)
            ->postJson('/api/update-keep-phone', ['id' => $keep->id, 'nomor_wa' => '0812-3456-7890'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'id' => $keep->id,
                'nomor_wa' => '6281234567890',
            ]);

        $this->assertSame('6281234567890', $keep->fresh()->nomor_wa);
    }

    public function test_reaction_queue_promotes_second_reactor_when_first_unreacts_and_respects_wa_timestamp_and_win_lock(): void
    {
        $keep = \App\Models\SosmedKeep::create([
            'nama' => 'Siti Aminah',
            'nomor_wa' => '6285751461412',
            'barang_keep' => 'Samsung A16',
            'kode_sosmed' => 'SOSMED 18',
            'message_id' => 'MSG_RX_QUEUE_001',
            'status' => 'PENDING',
        ]);

        // 1. Orang 1 (Tiara) react lebih dulu
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'UPDATE_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285245494446',
            'sales_name' => 'SDN.SAM.01 - TIARA',
            'emoji' => '👍',
            'reaction_timestamp_ms' => 1797645001000,
        ])->assertOk()->assertJson([
            'success' => true,
            'claimed' => true,
            'pic' => '6285245494446',
            'status' => 'ON PROGRESS',
        ]);

        // 2. Orang 2 (Hanna) & Orang 3 (Yudi) ikut react -> masuk antrean #2 & #3
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'UPDATE_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285787141076',
            'sales_name' => 'SDN.SAM.02 - HANNA',
            'emoji' => '👍',
            'reaction_timestamp_ms' => 1797645002000,
        ])->assertOk()->assertJson([
            'success' => false,
            'already_claimed' => true,
            'queued' => true,
            'queue_position' => 2,
        ]);

        $this->postJson('/api/fonnte-webhook', [
            'action' => 'UPDATE_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6282252046491',
            'sales_name' => 'YUDI',
            'emoji' => '❤️',
            'reaction_timestamp_ms' => 1797645003000,
        ])->assertOk()->assertJson([
            'success' => false,
            'already_claimed' => true,
            'queued' => true,
            'queue_position' => 3,
        ]);

        // 3. Orang 1 (Tiara) cabut reaksi -> otomatis promosi ke Orang 2 (Hanna)
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'CLEAR_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285245494446',
        ])->assertOk()->assertJson([
            'success' => true,
            'unclaimed' => true,
            'promoted' => true,
            'pic' => '6285787141076',
            'pic_name' => 'SDN.SAM.02 - HANNA',
            'status' => 'ON PROGRESS',
        ]);

        $keep->refresh();
        $this->assertSame('6285787141076', $keep->nomor_fu);
        $this->assertSame('SDN.SAM.02 - HANNA', $keep->nama_tim_follow_up);

        // 4. Orang 3 (Yudi) cabut reaksi selagi Hanna masih pegang -> hanya hapus dari antrean, Hanna tetap aktif
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'CLEAR_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6282252046491',
        ])->assertOk()->assertJson([
            'success' => true,
            'unclaimed' => false,
            'removed_from_queue' => true,
        ]);

        $this->assertSame('6285787141076', $keep->fresh()->nomor_fu);

        // 5. Orang 2 (Hanna) cabut reaksi dan antrean kosong -> balik ke PENDING & kosong
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'CLEAR_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285787141076',
        ])->assertOk()->assertJson([
            'success' => true,
            'unclaimed' => true,
            'promoted' => false,
        ]);

        $keep->refresh();
        $this->assertNull($keep->nomor_fu);
        $this->assertSame('PENDING', $keep->status);

        // 6. Tes urutan timestamp WA: Paket B datang lebih dulu (ts=500), disusul Paket A yang klik lebih awal (ts=100)
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'UPDATE_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285787141076',
            'sales_name' => 'HANNA',
            'reaction_timestamp_ms' => 1797645005500,
        ])->assertOk()->assertJson(['claimed' => true]);

        $this->postJson('/api/fonnte-webhook', [
            'action' => 'UPDATE_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285245494446',
            'sales_name' => 'TIARA',
            'reaction_timestamp_ms' => 1797645005100,
        ])->assertOk()->assertJson(['claimed' => true, 'pic' => '6285245494446']);

        $this->assertSame('6285245494446', $keep->fresh()->nomor_fu);

        // 7. Jika sudah WIN / ada Report AR, cabut jempol tidak boleh mengubah PIC maupun status
        $keep->update(['report_ar' => '260330999', 'status' => 'WIN']);
        $this->postJson('/api/fonnte-webhook', [
            'action' => 'CLEAR_REACTION_FU',
            'message_id' => 'MSG_RX_QUEUE_001',
            'nomorFU' => '6285245494446',
        ])->assertOk()->assertJson([
            'success' => false,
            'protected' => true,
        ]);

        $keep->refresh();
        $this->assertSame('6285245494446', $keep->nomor_fu);
        $this->assertSame('WIN', $keep->status);
    }

    public function test_filled_follow_up_team_automatically_sets_status_on_progress_across_save_assign_and_kpi(): void
    {
        // 1. Auto-promote via model save (sistem/import/webhook) ketika status masih PENDING atau kosong
        $autoKeep = \App\Models\SosmedKeep::create([
            'nama' => 'MuhammadHrry',
            'nomor_wa' => '6285751461412',
            'barang_keep' => 'XIAOMI POCO X8 PRO',
            'kode_sosmed' => 'SOSMED 22',
            'nama_tim_follow_up' => 'FL.SDNC.03 - SITI HA',
            'nomor_fu' => '6285787141076',
            'status' => 'PENDING',
        ]);
        $this->assertSame('ON PROGRESS', $autoKeep->status);

        // Status khusus (DOUBLE KEEP, WIN, LOSE, NEED TO CHECK) tidak tertimpa walau Tim FU terisi
        $doubleKeep = \App\Models\SosmedKeep::create([
            'nama' => 'MuhammadHrry',
            'nomor_wa' => '6285751461412',
            'barang_keep' => 'XIAOMI POCO X8 PRO 5G',
            'kode_sosmed' => 'SOSMED 5',
            'nama_tim_follow_up' => 'FL.PLHC.08 - FIDIA RA',
            'nomor_fu' => '6285126991456',
            'status' => 'DOUBLE KEEP',
        ]);
        $this->assertSame('DOUBLE KEEP', $doubleKeep->status);

        // 2. Assign manual via /api/assign-keep-fu dari status UNASSIGN/PENDING otomatis menjadi ON PROGRESS
        $pendingKeep = \App\Models\SosmedKeep::create([
            'nama' => 'Rina Kartika',
            'nomor_wa' => '6281233445566',
            'barang_keep' => 'Samsung A55',
            'kode_sosmed' => 'SOSMED 5',
            'status' => 'UNASSIGN',
        ]);
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($superadmin)
            ->postJson('/api/assign-keep-fu', [
                'id' => $pendingKeep->id,
                'nama_fu' => 'SC.BJM.01 - RINA',
                'nomor_fu' => '081299887766',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'ON PROGRESS',
            ]);
        $this->assertSame('ON PROGRESS', $pendingKeep->fresh()->status);

        // 3. Row lama di DB yang statusnya masih PENDING tapi Tim FU sudah terisi tetap terhitung ON PROGRESS di KPI Summary
        \Illuminate\Support\Facades\DB::table('sosmed_keeps')->insert([
            'nama' => 'Legacy Pending Row',
            'nomor_wa' => '6281999888777',
            'barang_keep' => 'iPhone 13',
            'kode_sosmed' => 'SOSMED 5',
            'nama_tim_follow_up' => 'FL.SDNC.03 - SITI HA',
            'nomor_fu' => '6285787141076',
            'status' => 'PENDING',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary = app(\App\Services\KeepKpiSummaryService::class)->buildSummary($superadmin, ['scope' => 'regular']);
        $this->assertSame(0, $summary['summary']['pending']);
        $this->assertSame(3, $summary['summary']['on_progress']);
    }

    public function test_updating_feedback_or_ar_by_id_does_not_overwrite_other_keeps_with_same_phone(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        $keepOlder = \App\Models\SosmedKeep::create([
            'nama' => 'Riduan',
            'nomor_wa' => '6283123441010',
            'barang_keep' => 'xiaomi 17T 12/512GB (xs)',
            'kode_sosmed' => 'SOSMED 17',
            'nama_tim_follow_up' => 'BJM.SC.009 - MUHA',
            'status' => 'ON PROGRESS',
            'feedback_tim_fu' => 'Masih menunggu kabar Senin',
        ]);

        $keepNewer = \App\Models\SosmedKeep::create([
            'nama' => 'Riduan',
            'nomor_wa' => '6283123441010',
            'barang_keep' => 'Kredit Xiaomi 17T Pro',
            'kode_sosmed' => 'SOSMED 15',
            'nama_tim_follow_up' => 'BJM.SC.014 - JUMIATI',
            'status' => 'ON PROGRESS',
            'feedback_tim_fu' => '',
        ]);

        // Update feedback & status di keepNewer saja
        $this->actingAs($superadmin)
            ->postJson('/api/update-keep-status', [
                'id' => $keepNewer->id,
                'nomorWA' => '6283123441010',
                'status' => 'LOSE',
                'feedback' => 'Limit kredivo hanya 3 juta',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'id' => $keepNewer->id, 'status' => 'LOSE']);

        $this->assertSame('Limit kredivo hanya 3 juta', $keepNewer->fresh()->feedback_tim_fu);
        $this->assertSame('LOSE', $keepNewer->fresh()->status);
        $this->assertSame('Masih menunggu kabar Senin', $keepOlder->fresh()->feedback_tim_fu);
        $this->assertSame('ON PROGRESS', $keepOlder->fresh()->status);

        // Update Report AR di keepOlder saja
        $this->actingAs($superadmin)
            ->postJson('/api/update-report-ar', [
                'id' => $keepOlder->id,
                'nomorWA' => '6283123441010',
                'arDoc' => '260339999',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'id' => $keepOlder->id]);

        $this->assertSame('260339999', $keepOlder->fresh()->report_ar);
        $this->assertNull($keepNewer->fresh()->report_ar);

        // ID tidak ditemukan tidak boleh fallback menimpa baris lain dengan nomor WA sama
        $this->actingAs($superadmin)
            ->postJson('/api/update-keep-status', [
                'id' => 999999,
                'nomorWA' => '6283123441010',
                'status' => 'WIN',
                'feedback' => 'Salah sasaran',
            ])
            ->assertStatus(404);

        $this->assertSame('LOSE', $keepNewer->fresh()->status);
        $this->assertSame('Limit kredivo hanya 3 juta', $keepNewer->fresh()->feedback_tim_fu);
    }

    public function test_admin_without_sales_id_fails_closed_on_keeps_and_predictions(): void
    {
        $unassignedAdmin = User::factory()->create([
            'name' => 'Admin Tanpa Kode',
            'email' => 'tanpakode@dcms.local',
            'username' => 'tanpakode',
            'role' => 'admin',
            'kode_sosmed' => null,
            'kode_sosmed_norm' => null,
            'permissions' => ['predictions', 'workspace_format_keep'],
        ]);

        SosmedKeep::create([
            'nama' => 'Customer Rahasia 5',
            'nomor_wa' => '6281111111105',
            'barang_keep' => 'iPhone 15',
            'kode_sosmed' => 'SOSMED 5',
            'status' => 'PENDING',
        ]);

        RepeatOrderPrediction::create([
            'customer_vendor_code' => 'CUST-R5',
            'customer_vendor_name' => 'Pelanggan Rahasia 5',
            'no_hp_customer' => '6281111111105',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
            'item_code' => 'GAD.APL.IP15',
            'classification' => 'tinggi',
        ]);

        $this->assertSame(0, SosmedKeep::query()->visibleTo($unassignedAdmin)->count());
        $this->assertSame(0, RepeatOrderPrediction::query()->visibleTo($unassignedAdmin)->count());

        $this->actingAs($unassignedAdmin)
            ->getJson('/api/sosmed-keeps')
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->followingRedirects()
            ->actingAs($unassignedAdmin)
            ->get(route('predictions.index'))
            ->assertOk()
            ->assertDontSee('Pelanggan Rahasia 5');
    }

    public function test_default_seven_sosmed_accounts_seeder_and_endpoint_isolate_each_account(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        // 1. Seed via Superadmin endpoint
        $this->actingAs($superadmin)
            ->post(route('settings.users.seed_default_sosmed'), ['default_password' => 'admin123'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $expectedNums = [5, 15, 17, 18, 22, 23, 24];
        foreach ($expectedNums as $num) {
            $acc = User::where('username', "sosmed {$num}")->first();
            $this->assertNotNull($acc, "Akun sosmed {$num} harus terbuat");
            $this->assertSame('admin', $acc->role);
            $this->assertSame("SOSMED {$num}", $acc->kode_sosmed_norm);
            $this->assertSame("sosmed{$num}@dcms.local", $acc->email);
        }

        // 2. Idempoten: jalankan seeder ulang tidak menduplikasi
        $second = \Database\Seeders\SosmedDefaultAccountsSeeder::seedAccounts();
        $this->assertSame(0, $second['created']);
        $this->assertSame(7, $second['skipped']);

        // 3. Verifikasi isolasi antar akun default (misal SOSMED 5 vs SOSMED 24)
        SosmedKeep::create([
            'nama' => 'Cust S5',
            'nomor_wa' => '6285550000005',
            'barang_keep' => 'Oppo A5',
            'kode_sosmed' => 'SOSMED 5',
            'status' => 'PENDING',
        ]);
        SosmedKeep::create([
            'nama' => 'Cust S24',
            'nomor_wa' => '6285550000024',
            'barang_keep' => 'Vivo V24',
            'kode_sosmed' => 'SOSMED 24',
            'status' => 'PENDING',
        ]);

        // 3. Karena mode First Login aktif, login dengan email saja langsung diarahkan ke halaman buat password baru
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'sosmed24@dcms.local', 'password' => ''])
            ->assertRedirect(route('first-login.password.form'));

        // Selama belum membuat password baru, akses route lain dipaksa kembali ke form First Login
        $this->get(route('predictions.index'))
            ->assertRedirect(route('first-login.password.form'));

        // Simpan password rahasia baru
        $this->post(route('first-login.password.store'), [
            'password' => 'Rahasia24!',
            'password_confirmation' => 'Rahasia24!',
        ])->assertRedirect(route('predictions.index'));

        $acc24 = User::where('username', 'sosmed 24')->firstOrFail();
        $this->assertFalse($acc24->isFirstLoginPending());

        // Verifikasi isolasi antar akun default (SOSMED 24 hanya melihat Cust S24)
        $res24 = $this->getJson('/api/sosmed-keeps');
        $res24->assertOk()->assertJsonPath('total', 1);
        $this->assertSame('Cust S24', $res24->json('data.0.nama'));

        // Setelah password baru dibuat, login tanpa password HARUS ditolak
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'sosmed24@dcms.local', 'password' => ''])
            ->assertSessionHasErrors('password');
        $this->assertGuest();

        // Login menggunakan password rahasia baru berhasil langsung ke Workspace
        $this->post(route('login'), ['email' => 'sosmed24@dcms.local', 'password' => 'Rahasia24!'])
            ->assertRedirect(route('predictions.index'));
    }

    public function test_superadmin_can_create_user_with_first_login_and_force_reset_existing_user(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        // 1. Buat akun baru tanpa mengisi password sementara (mode First Login)
        $this->actingAs($superadmin)
            ->post(route('settings.users.store'), [
                'name' => 'Admin Cabang Baru',
                'email' => 'baru@dcms.local',
                'username' => 'sosmed 31',
                'role' => 'admin',
                'kode_sosmed' => 'SOSMED 31',
                'require_first_login' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $newAdmin = User::where('email', 'baru@dcms.local')->firstOrFail();
        $this->assertTrue($newAdmin->isFirstLoginPending());

        // Login pertama pakai email saja -> buat password rahasia
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'baru@dcms.local'])
            ->assertRedirect(route('first-login.password.form'));
        $this->post(route('first-login.password.store'), [
            'password' => 'Secret31!',
            'password_confirmation' => 'Secret31!',
        ])->assertRedirect(route('predictions.index'));
        $this->assertFalse($newAdmin->fresh()->isFirstLoginPending());

        // 2. Superadmin dapat mengaktifkan kembali mode First Login pada akun tersebut (misal lupa password)
        $this->post(route('logout'));
        $this->actingAs($superadmin)
            ->post(route('settings.users.force_first_login', $newAdmin))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertTrue($newAdmin->fresh()->isFirstLoginPending());
    }

    public function test_admin_without_own_device_does_not_see_or_use_manager_global_broadcast_device(): void
    {
        Setting::set('baileys_bot_enabled', '1');
        Setting::set('baileys_broadcast_enabled', '1');
        Setting::set('baileys_broadcast_url', 'https://bc-bot.example.com');

        // Global / Manager broadcast device (user_id null atau milik Manager)
        $manager = User::factory()->create(['role' => 'manager']);
        $globalManagerDevice = BroadcastDevice::create([
            'user_id' => null,
            'kode_sosmed_norm' => null,
            'label' => 'Manager',
            'session_key' => 'broadcast',
            'phone' => '6285181925304',
            'status' => 'disconnected',
            'is_active' => true,
        ]);
        $ownedManagerDevice = BroadcastDevice::create([
            'user_id' => $manager->id,
            'kode_sosmed_norm' => null,
            'label' => 'WA Pribadi Manager',
            'session_key' => 'bc_mgr_only',
            'phone' => '6285181929999',
            'status' => 'connected',
            'is_active' => true,
        ]);

        $admin23 = User::factory()->create([
            'name' => 'Admin SOSMED 23',
            'username' => 'sosmed 23',
            'email' => 'sosmed23@dcms.local',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 23',
            'kode_sosmed_norm' => 'SOSMED 23',
        ]);

        // 1. Dropdown Pengirim di Leads Customer & Master Customer tidak boleh menampilkan nomor Manager / QR Global
        $leadsRes = $this->followingRedirects()->actingAs($admin23)->get(route('leads.index'));
        $leadsRes->assertOk()
            ->assertDontSee('Manager (+6285181925304)')
            ->assertDontSee('WA Pribadi Manager')
            ->assertDontSee('QR 1 — Gateway Utama')
            ->assertDontSee('QR 2 — Broadcast Outbound')
            ->assertSee('Belum ada nomor WA Anda');

        // 2. Backend wajib menolak (403) jika Admin mencoba memaksa kirim lewat device Manager atau jalur default/broadcast
        $pred23 = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C-23',
            'customer_vendor_name' => 'Customer 23',
            'no_hp_customer' => '6281234562323',
            'kode_sosmed' => 'SOSMED 23',
            'kode_sosmed_norm' => 'SOSMED 23',
            'item_code' => 'GAD.SAM.A55',
            'classification' => 'tinggi',
        ]);

        foreach (['device:'.$globalManagerDevice->id, 'device:'.$ownedManagerDevice->id, 'default', 'broadcast', 'rotate'] as $forbiddenTarget) {
            $this->actingAs($admin23)->post(route('broadcasts.store', $pred23), [
                'message' => 'Promo Test',
                'gateway_target' => $forbiddenTarget,
            ])->assertStatus(403);
        }

        // 3. Manager tetap bisa melihat & memakai nomor global maupun pribadinya
        $this->followingRedirects()->actingAs($manager)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Manager (+6285181925304)')
            ->assertSee('WA Pribadi Manager');
    }

    public function test_superadmin_can_login_as_other_accounts_without_logout_and_return_safely(): void
    {
        $superadmin = User::factory()->create([
            'name' => 'Superadmin Utama',
            'role' => 'superadmin',
        ]);
        $otherSuperadmin = User::factory()->create([
            'name' => 'Superadmin Lain',
            'role' => 'superadmin',
        ]);
        $admin5 = User::factory()->create([
            'name' => 'Admin SOSMED 5',
            'email' => 'sosmed5@dcms.local',
            'username' => 'sosmed 5',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
        ]);
        $admin17 = User::factory()->create([
            'name' => 'Admin SOSMED 17',
            'email' => 'sosmed17@dcms.local',
            'username' => 'sosmed 17',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 17',
            'kode_sosmed_norm' => 'SOSMED 17',
        ]);
        $admin17->setFirstLoginPending(true);

        // Non-superadmin tidak boleh memakai fitur Login As
        $this->actingAs($admin5)
            ->post(route('settings.users.login_as', $admin17))
            ->assertForbidden();

        // Superadmin tidak boleh Login As ke sesama Superadmin
        $this->actingAs($superadmin)
            ->post(route('settings.users.login_as', $otherSuperadmin))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertAuthenticatedAs($superadmin);

        // Superadmin melihat dropdown Login As berisi akun non-superadmin saja
        $this->followingRedirects()
            ->actingAs($superadmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Login As')
            ->assertSee('Admin SOSMED 5')
            ->assertSee('Admin SOSMED 17')
            ->assertDontSee('Superadmin Lain');

        // 1. Klik Login As ke Admin SOSMED 17 (walau statusnya First Login pending, Superadmin tidak dipaksa ubah password Admin 17)
        $this->actingAs($superadmin)
            ->post(route('settings.users.login_as', $admin17))
            ->assertRedirect(route('predictions.index'));
        $this->assertAuthenticatedAs($admin17);
        $this->assertSame($superadmin->id, session('impersonator_id'));
        $this->assertTrue($admin17->fresh()->isFirstLoginPending());

        // Superadmin dalam mode Login As bisa langsung buka halaman Admin 17 & melihat banner Kembali ke Akun Superadmin
        $this->followingRedirects()
            ->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('Kembali ke Akun Superadmin')
            ->assertSee('Mode Admin: SOSMED 17');

        // 2. Bisa langsung pindah ke akun lain (Admin SOSMED 5) tanpa kembali/logout dulu
        $this->post(route('settings.users.login_as', $admin5))
            ->assertRedirect(route('predictions.index'));
        $this->assertAuthenticatedAs($admin5);
        $this->assertSame($superadmin->id, session('impersonator_id'));

        // 3. Klik Kembali ke Akun Superadmin memulihkan sesi Superadmin
        $this->post(route('settings.users.leave_impersonation'))
            ->assertRedirect();
        $this->assertAuthenticatedAs($superadmin);
        $this->assertFalse(session()->has('impersonator_id'));

        // 4. Guest hasil impersonation juga diizinkan kembali ke Superadmin oleh PreventGuestModification
        $guest = User::factory()->create(['name' => 'Tamu', 'role' => 'guest']);
        $this->actingAs($superadmin)
            ->post(route('settings.users.login_as', $guest))
            ->assertRedirect();
        $this->assertAuthenticatedAs($guest);
        $this->post(route('settings.users.leave_impersonation'))
            ->assertRedirect();
        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_personal_rapor_performa_shows_scoped_format_keep_and_kpi_per_sosmed(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        // Simulasikan akun Sosmed lama yang tersimpan sebelum monitoring_sales ditambahkan ke defaultSosmedAdminPermissions()
        $admin15 = User::factory()->create([
            'name' => 'Admin SOSMED 15',
            'email' => 'sosmed15@dcms.local',
            'username' => 'sosmed 15',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 15',
            'kode_sosmed_norm' => 'SOSMED 15',
            'permissions' => [
                'predictions',
                'leads',
                'crm',
                'broadcasts',
                'broadcasts_create',
                'workspace_format_keep',
                'guidance',
                'watzap_settings',
            ],
        ]);

        $admin5 = User::factory()->create([
            'name' => 'Admin SOSMED 5',
            'email' => 'sosmed5@dcms.local',
            'username' => 'sosmed 5',
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 5',
            'kode_sosmed_norm' => 'SOSMED 5',
        ]);

        $this->assertTrue($admin15->canAccessFeature('monitoring_sales'));
        $this->assertTrue($admin5->canAccessFeature('monitoring_sales'));

        $emp15 = \App\Models\Employee::create([
            'nik' => 'BJM.SOS.015',
            'name' => 'Ryan Pratama',
            'role' => 'Admin Sales',
            'cabang' => 'BJMC',
            'phone' => '081211110015',
            'status' => 'active',
        ]);

        $emp5 = \App\Models\Employee::create([
            'nik' => 'SLS-BJMA-05',
            'name' => 'Sinta Dewi',
            'role' => 'Admin Sales',
            'cabang' => 'BJMA',
            'phone' => '081211110005',
            'status' => 'active',
        ]);
        \App\Models\Employee::setSosmedMapping($emp5->id, 'SOSMED 5');

        $today = \Illuminate\Support\Carbon::now('Asia/Makassar')->format('Y-m-d');
        $nowWita = \Illuminate\Support\Carbon::now('Asia/Makassar');

        $ass15 = \App\Models\SalesAssessment::create([
            'employee_id' => $emp15->id,
            'period' => $today,
            'final_score' => 91.50,
            'grade' => 'A',
            'scores' => ['chat_reply' => 92, 'resp_time' => 90, 'ethics' => 95, 'promo_check' => 89],
            'evaluator_name' => 'Manager Utama',
        ]);

        $ass5 = \App\Models\SalesAssessment::create([
            'employee_id' => $emp5->id,
            'period' => $today,
            'final_score' => 72.00,
            'grade' => 'C',
            'scores' => ['chat_reply' => 72, 'resp_time' => 70, 'ethics' => 75, 'promo_check' => 71],
            'evaluator_name' => 'Manager Utama',
        ]);

        // Seed Format Keep bulan ini: 3 row milik SOSMED 15 (1 WIN, 1 ON PROGRESS, 1 DIHAPUS GRUP) + 1 WIN milik SOSMED 5
        SosmedKeep::create([
            'cabang' => 'BJMC',
            'nama_customer' => 'Cust Keep 15 Win',
            'nomor_wa' => '628111111151',
            'barang_keep' => 'iPhone 15',
            'kode_sosmed' => 'BJM.SOS.015 - SOSMED 15',
            'report_ar' => 'AR-15001',
            'status' => 'WIN',
            'keep_timestamp' => $nowWita->copy()->subMinutes(40),
            'timestamp_fu' => $nowWita->copy()->subMinutes(34), // 6 menit
        ]);

        SosmedKeep::create([
            'cabang' => 'BJMC',
            'nama_customer' => 'Cust Keep 15 Pending Overdue',
            'nomor_wa' => '628111111152',
            'barang_keep' => 'Redmi Note 14',
            'kode_sosmed' => 'SOSMED 15',
            'status' => 'PENDING',
            'keep_timestamp' => $nowWita->copy()->subMinutes(30),
        ]);

        SosmedKeep::create([
            'cabang' => 'BJMC',
            'nama_customer' => 'Cust Keep 15 Dihapus',
            'nomor_wa' => '628111111153',
            'barang_keep' => 'Batal Grup',
            'kode_sosmed' => 'SOSMED 15',
            'status' => 'DIHAPUS GRUP',
            'keep_timestamp' => $nowWita->copy()->subMinutes(20),
        ]);

        SosmedKeep::create([
            'cabang' => 'BJMA',
            'nama_customer' => 'Cust Keep 5 Win',
            'nomor_wa' => '628555555501',
            'barang_keep' => 'Galaxy A55',
            'kode_sosmed' => 'SOSMED 5',
            'report_ar' => 'AR-5001',
            'status' => 'WIN',
            'keep_timestamp' => $nowWita->copy()->subMinutes(10),
        ]);

        // Admin SOSMED 15 membuka Rapor Performa (di-redirect RouteCipher secara aman lewat followingRedirects)
        $response = $this->followingRedirects()
            ->actingAs($admin15)
            ->get(route('monitoring.sales.index'));

        $response->assertOk()
            ->assertSee('Rapor Performa Saya (SOSMED 15)')
            ->assertSee('Statistik Operasional Format Keep Bulan Ini')
            ->assertSee('50.0%') // 1 WIN / 2 Keep valid SOSMED 15 (DIHAPUS GRUP dikecualikan)
            ->assertSee('1 Overdue')
            ->assertSee('Ryan Pratama')
            ->assertDontSee('Sinta Dewi');

        // Endpoint showAssessment harus terisolasi: SOSMED 15 hanya bisa buka miliknya sendiri
        $this->actingAs($admin15)
            ->getJson(route('monitoring.sales.assessment.show', $ass15))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($admin15)
            ->getJson(route('monitoring.sales.assessment.show', $ass5))
            ->assertForbidden();

        // Admin SOSMED 15 tidak boleh input nilai / trigger WA / export
        $this->actingAs($admin15)
            ->postJson(route('monitoring.sales.assessment.store'), [
                'employee_id' => $emp15->id,
                'period' => $today,
                'scores' => ['chat_reply' => 100],
            ])
            ->assertForbidden();

        $this->actingAs($admin15)
            ->postJson(route('monitoring.sales.assessment.send_wa', $ass15))
            ->assertForbidden();

        // Superadmin tetap melihat semua sales & bisa memetakan Kode Sosmed lewat Karyawan Settings
        $this->followingRedirects()
            ->actingAs($superadmin)
            ->get(route('monitoring.sales.index'))
            ->assertOk()
            ->assertSee('Ryan Pratama')
            ->assertSee('Sinta Dewi')
            ->assertDontSee('Statistik Operasional Format Keep Bulan Ini');

        $this->actingAs($superadmin)
            ->put(route('settings.karyawan.update', $emp15), [
                'nik' => $emp15->nik,
                'name' => $emp15->name,
                'role' => $emp15->role,
                'level' => 'Karyawan',
                'target' => 500000000,
                'cabang' => 'BJMC',
                'phone' => $emp15->phone,
                'status' => 'active',
                'kode_sosmed' => 'SOSMED 15',
            ])
            ->assertRedirect();

        $this->assertSame('SOSMED 15', \App\Models\Employee::getSosmedMap()[$emp15->id] ?? null);
    }
}
