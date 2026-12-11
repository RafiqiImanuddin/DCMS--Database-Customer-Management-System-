<?php

namespace Tests\Feature;

use App\Models\BroadcastReport;
use App\Models\LeadCustomer;
use App\Models\RepeatOrderPrediction;
use App\Models\SosmedKeep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeepLoseToLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_and_import_lose_keeps_applies_smart_suppression_and_kpl_code(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);

        // 1. Eligible LOSE (harga/kompetitor -> tinggi)
        SosmedKeep::create([
            'keep_timestamp' => now()->subDays(5),
            'nama' => 'Budi Harga',
            'nomor_wa' => '081234567801',
            'barang_keep' => 'iPhone 15 128GB',
            'cabang' => 'BJM',
            'item' => 'IPHONE',
            'status' => 'LOSE',
            'feedback_tim_fu' => 'Kemahalan, pilih toko sebelah',
            'periode' => 'Desember-26',
        ]);

        // 2. LOSE tapi customer yang sama sudah WIN setelahnya -> MUST BE SUPPRESSED
        SosmedKeep::create([
            'keep_timestamp' => now()->subDays(6),
            'nama' => 'Siti Sudah Beli',
            'nomor_wa' => '081234567802',
            'barang_keep' => 'Samsung A55',
            'cabang' => 'BJM',
            'item' => 'SAMSUNG',
            'status' => 'LOSE',
            'feedback_tim_fu' => 'Tunggu gajian',
            'periode' => 'Desember-26',
        ]);
        SosmedKeep::create([
            'keep_timestamp' => now()->subDays(2),
            'nama' => 'Siti Sudah Beli',
            'nomor_wa' => '6281234567802',
            'barang_keep' => 'Samsung A55',
            'cabang' => 'BJM',
            'item' => 'SAMSUNG',
            'status' => 'WIN',
            'periode' => 'Desember-26',
        ]);

        // 3. LOSE tapi baru dikirimi broadcast 2 hari lalu (within 7d cooldown) -> MUST BE SUPPRESSED
        SosmedKeep::create([
            'keep_timestamp' => now()->subDays(6),
            'nama' => 'Dodi Cooldown',
            'nomor_wa' => '081234567803',
            'barang_keep' => 'Oppo Reno 12',
            'cabang' => 'MTP',
            'item' => 'OPPO',
            'status' => 'LOSE',
            'feedback_tim_fu' => 'Stok warna habis',
            'periode' => 'Desember-26',
        ]);
        $dummyPrediction = RepeatOrderPrediction::create([
            'customer_vendor_code' => 'C-DUMMY-1',
            'customer_vendor_name' => 'Dodi Cooldown',
            'no_hp_customer' => '6281234567803',
            'item_code' => 'OPPO',
            'dscription' => 'Oppo Reno 12',
            'classification' => 'sedang',
        ]);
        BroadcastReport::create([
            'user_id' => $user->id,
            'repeat_order_prediction_id' => $dummyPrediction->id,
            'customer_vendor_code' => 'C-DUMMY-1',
            'phone_number' => '6281234567803',
            'channel' => 'whatsapp',
            'message' => 'Promo',
            'status' => 'sent',
            'sent_at' => now()->subDays(2),
        ]);

        // 4. LOSE hari ini (too_recent < 3 days) -> SUPPRESSED by min_age_days=3
        SosmedKeep::create([
            'keep_timestamp' => now()->subHours(4),
            'nama' => 'Eka Baru Lose',
            'nomor_wa' => '081234567804',
            'barang_keep' => 'Vivo V40',
            'cabang' => 'BJB',
            'item' => 'VIVO',
            'status' => 'LOSE',
            'periode' => 'Desember-26',
        ]);

        // Preview check
        $preview = $this->actingAs($user)->getJson(route('leads.lose_keep.preview', [
            'periode' => 'Desember-26',
            'min_age_days' => 3,
            'cooldown_days' => 7,
        ]));

        $preview->assertOk()
            ->assertJson([
                'success' => true,
                'stats' => [
                    'raw_lose_rows' => 4,
                    'too_recent' => 1,
                    'suppressed_won_active' => 1,
                    'suppressed_cooldown' => 1,
                    'ready_count' => 1,
                ],
            ]);

        // Import check
        $import = $this->actingAs($user)->postJson(route('leads.lose_keep.import'), [
            'periode' => 'Desember-26',
            'min_age_days' => 3,
            'cooldown_days' => 7,
            'classification' => 'auto',
        ]);

        $import->assertOk()
            ->assertJson([
                'success' => true,
                'created' => 1,
                'updated' => 0,
            ]);

        $lead = LeadCustomer::where('no_hp_customer', '6281234567801')->first();
        $this->assertNotNull($lead);
        $this->assertStringStartsWith('KPL-' . now()->format('dmY') . '-', $lead->customer_vendor_code);
        $this->assertSame('tinggi', $lead->classification);
        $this->assertSame('iPhone 15 128GB', $lead->dscription);
    }

    public function test_guest_user_cannot_preview_or_import_lose_keep_leads(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)->getJson(route('leads.lose_keep.preview'))->assertStatus(403);
        $this->actingAs($guest)->postJson(route('leads.lose_keep.import'))->assertStatus(403);
    }
}
