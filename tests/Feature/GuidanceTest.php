<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuidanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('guidance.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_superadmin_can_view_guidance_and_full_formulas(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $response = $this->actingAs($superadmin)->get(route('guidance.index'));

        $response->assertOk();
        $response->assertSee('Rumus Sistem');
        $response->assertSee('ENGINE PREDIKSI REPEAT ORDER');
        $response->assertSee('PredictedDate = LastOrderDate + MedianGap');
        $response->assertSee('MAD = Median(|gapᵢ - MedianGap|)');
        $response->assertSee('Rumus &amp; Panduan', false);
        $response->assertSee('Rumus');
    }

    public function test_superadmin_can_view_kpi_assessment_formula_tab(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $response = $this->actingAs($superadmin)->get(route('guidance.index', ['tab' => 'formula_penilaian']));

        $response->assertOk();
        $response->assertSee('Rumus &amp; Standar Penilaian Kinerja Admin Sales Harian', false);
        $response->assertSee('Total Skor Terbobot Harian');
        $response->assertSee('Cara Balas Chat Konsumen');
        $response->assertSee('GRADE A');
        $response->assertSee('GRADE D');
    }

    public function test_staff_admin_can_view_general_sop_only(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('guidance.index'));

        $response->assertOk();
        $response->assertSee('Panduan &amp; Standar Operasional Sales', false);
        $response->assertSee('Cara Balas Chat Konsumen');
        $response->assertSee('Respon Time &amp; Standby', false);
        $response->assertSee('Etika &amp; Keramahan 3S', false);
        $response->assertSee('Panduan &amp; SOP Sales', false);

        // Staff must NOT see internal math formulas
        $response->assertDontSee('ENGINE PREDIKSI REPEAT ORDER');
        $response->assertDontSee('PredictedDate = LastOrderDate + MedianGap');
        $response->assertDontSee('MAD = Median(|gapᵢ - MedianGap|)');
        $response->assertDontSee('Formula Total Skor Terbobot Harian');
    }

    public function test_staff_admin_cannot_access_formula_tabs_via_query_param(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('guidance.index', ['tab' => 'formula_potensi']));

        $response->assertOk();
        // Server overrides activeTab to sop_chat for non-superadmin
        $response->assertDontSee('ENGINE PREDIKSI REPEAT ORDER');
        $response->assertDontSee('PredictedDate = LastOrderDate + MedianGap');
        $response->assertSee('Standar Cara Balas Chat Konsumen');
    }

    public function test_login_triggers_guidance_modal_session_and_renders_popup(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'sales@gadgetmart.id',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->post(route('login'), [
            'email' => 'sales@gadgetmart.id',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertTrue(session('show_login_guidance') === true);

        // Follow redirect to dashboard and assert modal is present
        $dashboardResponse = $this->actingAs($user)
            ->withSession(['show_login_guidance' => true])
            ->get(route('dashboard'));
            
        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('id="login-guidance-modal"', false);
        $dashboardResponse->assertSee('SOP Layanan Prima Sales Konsumen');
        $dashboardResponse->assertSee('Saya Mengerti');
    }

    public function test_superadmin_sees_executive_formula_modal_on_login(): void
    {
        $superadmin = User::factory()->superadmin()->create([
            'email' => 'manager@gadgetmart.id',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->post(route('login'), [
            'email' => 'manager@gadgetmart.id',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertTrue(session('show_login_guidance') === true);

        $dashboardResponse = $this->actingAs($superadmin)
            ->withSession(['show_login_guidance' => true])
            ->get(route('dashboard'));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('id="login-guidance-modal"', false);
        $dashboardResponse->assertSee('Ringkasan Rumus &amp; Algoritma DCMS', false);
        $dashboardResponse->assertSee('Superadmin Guidance &amp; Formula', false);
        $dashboardResponse->assertSee('Saya Mengerti &amp; Mulai Bekerja', false);
    }

    public function test_dismiss_guidance_prompt_clears_session(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->actingAs($user)
            ->withSession(['show_login_guidance' => true])
            ->postJson(route('guidance.dismiss'));

        $response->assertOk();
        $response->assertJson(['success' => true]);
        $this->assertFalse(session()->has('show_login_guidance'));
    }

    public function test_staff_and_superadmin_can_view_modul_tab_and_encrypted_sidebar_route(): void
    {
        $admin = User::factory()->admin()->create();
        $superadmin = User::factory()->superadmin()->create();

        $adminResp = $this->actingAs($admin)->get(route('encrypted.route', ['token' => 'a91f-4e2c-8b3d']));
        $adminResp->assertOk();
        $adminResp->assertSee('Modul Follow-Up &amp; Penawaran', false);
        $adminResp->assertSee('SOP Follow-Up User Step-by-Step');
        $adminResp->assertSee('Antigores, Case HP, Kartu Perdana');
        $adminResp->assertDontSee('+ Tambah Modul Baru');
        $adminResp->assertDontSee('Update Modul');

        $superResp = $this->actingAs($superadmin)->get(route('encrypted.route', ['token' => 'a91f-4e2c-8b3d']));
        $superResp->assertOk();
        $superResp->assertSee('+ Tambah Modul Baru');
        $superResp->assertSee('Update Modul');
    }

    public function test_non_superadmin_cannot_modify_or_reset_modules(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('guidance.modules.save'), [
            'order' => 1,
            'category' => 'Cross-Selling',
            'title' => 'Ilegal Edit',
            'role_target' => 'Admin',
            'steps' => [
                ['title' => 'Step 1', 'instruction' => 'Test'],
            ],
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('guidance.modules.reset'))->assertForbidden();
        $this->actingAs($admin)->delete(route('guidance.modules.destroy', 'mod_followup_user'))->assertForbidden();
    }

    public function test_superadmin_can_create_update_delete_and_reset_modules(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $admin = User::factory()->admin()->create();
        $modulMaskedUrl = route('encrypted.route', ['token' => 'a91f-4e2c-8b3d']);

        // 1. Tambah modul baru oleh Superadmin
        $createResp = $this->actingAs($superadmin)->post(route('guidance.modules.save'), [
            'order' => 5,
            'category' => 'Cross-Selling',
            'title' => 'Modul Khusus Bundling Charger & ATG',
            'role_target' => 'Admin Sosmed & Kasir',
            'items_badge' => 'Antigores • Case HP • Kartu Perdana',
            'summary' => 'Panduan bundling aksesoris tambahan terbaru.',
            'catatan_template' => 'sdh ditawarkan paket bundling baru',
            'steps' => [
                [
                    'title' => 'Langkah 1 Penawaran Awal',
                    'pic' => 'Admin Sosmed',
                    'instruction' => 'Tawarkan paket aksesoris lengkap setelah unit HP dipilih.',
                    'script' => 'Halo Kak, sekalian siapin ATG & Case ya!',
                    'output' => 'Tercatat di kolom Catatan Format Keep.',
                ],
            ],
        ]);

        $createResp->assertRedirect();
        $createResp->assertSessionHas('success');

        // Staff melihat update modul yang baru disimpan Superadmin
        $staffCheck = $this->actingAs($admin)->get($modulMaskedUrl);
        $staffCheck->assertOk();
        $staffCheck->assertSee('Modul Khusus Bundling Charger &amp; ATG', false);
        $staffCheck->assertSee('Halo Kak, sekalian siapin ATG &amp; Case ya!', false);

        // 2. Update modul bawaan yang sudah ada
        $updateResp = $this->actingAs($superadmin)->post(route('guidance.modules.save'), [
            'id' => 'mod_crosssell_atg_case_perdana',
            'order' => 3,
            'category' => 'Cross-Selling',
            'title' => 'Modul 3 Updated: Promo ATG 15%',
            'role_target' => 'Tim Follow-Up & Kasir',
            'steps' => [
                [
                    'title' => 'Tawarkan ATG Promo 15%',
                    'pic' => 'Kasir Store',
                    'instruction' => 'Tawarkan saat unboxing HP baru.',
                    'script' => 'Khusus hari ini ATG diskon 15% Kak.',
                    'output' => 'Faktur AR tercatat.',
                ],
            ],
        ]);
        $updateResp->assertRedirect();

        $this->actingAs($admin)->get($modulMaskedUrl)
            ->assertSee('Modul 3 Updated: Promo ATG 15%');

        // 3. Hapus modul
        $this->actingAs($superadmin)
            ->delete(route('guidance.modules.destroy', 'mod_crosssell_atg_case_perdana'))
            ->assertRedirect();

        $this->actingAs($admin)->get($modulMaskedUrl)
            ->assertDontSee('Modul 3 Updated: Promo ATG 15%');

        // 4. Reset ke template standar
        $this->actingAs($superadmin)
            ->post(route('guidance.modules.reset'))
            ->assertRedirect();

        $this->actingAs($admin)->get($modulMaskedUrl)
            ->assertSee('Modul 3: Penawaran Cross-Selling 3 Item Utama (Antigores, Case HP, Kartu Perdana)');
    }
}
