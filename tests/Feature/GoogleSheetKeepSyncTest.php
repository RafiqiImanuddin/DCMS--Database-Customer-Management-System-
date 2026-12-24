<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SosmedKeep;
use App\Models\User;
use App\Services\GoogleSheetKeepSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleSheetKeepSyncTest extends TestCase
{
    use RefreshDatabase;

    private function sampleCsv(): string
    {
        $headers = [
            'Timestamp', 'Nomor Sender', 'Grup ID', 'Sender', 'GRUP', '!grup',
            'Nama', 'Nomor WA', 'Barang Keep', 'Tanggal Ambil', 'Catatan', 'Remarks',
            'Kode Sosmed', 'REPORT AR', 'Tanggal Input AR', 'AR dari VLOOKUP', 'Tanggal VLOOKUP',
            'Cabang', 'Evidence', 'Nomor Follow Up', 'Nama Tim Follow Up', 'Status',
            'Feedback Tim FU', 'NAMA TOKO KOMPETITOR (JIKA USER DEAL DI TOKO LAIN)',
            'USER KREDIT', 'PERIODE', 'ITEM', 'HAPUS DATA', 'Nomor FU', 'Tanggal',
        ];

        $rows = [
            [
                '6/19/2026 14:57:11', '6283840837602', '120363295811163792@g.us', 'RIMA', 'COD ACC', 'GRUP',
                'Annafi Lama', '081990402844', 'TWS AUKEY', '', 'Catatan lama', 'SOSMED 10',
                'BJM.SOS.010 - SOSMED 10', '260172714', '', '', '',
                'BJMA', '', '6289508050023', 'SC.BJMA.05 - MEGA', 'WIN',
                'CLOSING', '', 'NON KREDIT', 'Juni-26', '', 'FALSE', '', '6/19/2026',
            ],
            [
                '12/11/2026 9:11:25', '62895700189629', '120363331030729373@g.us', 'MARLINA', 'HASIL TIM FU EXPERT', 'GRUP',
                'Rini_Ilmi', '085247725547', 'laptop lenovo + gift laptop', 'ada rencana ke store', '', 'SOSMED 17',
                'BJM.SOS.017 - SOSMED 17', '260330999', '12/11/2026', '260330999', '12/11/2026',
                'BJMC', '', '628111111111', 'BJM.SC.001 - SINTA', 'WIN',
                'Sudah deal di store', '', 'NON KREDIT', 'Desember-26', 'LAPTOP', 'FALSE', '628111111111', '12/11/2026',
            ],
            [
                '12/11/2026 9:30:35', '62895700189629', '120363331030729373@g.us', 'SHIFA', 'HASIL TIM FU EXPERT', 'GRUP',
                'Fikry Deleted', '082157154155', 'iPad Mini 7', '', '', 'SOSMED 5',
                'BJM.SOS.005 - SOSMED 5', '', '', '', '',
                'BJMC', '', '', '', 'WIN',
                '', '', 'KREDIT', 'Desember-26', 'IPAD', 'FALSE', '', '12/11/2026',
            ],
            [
                '12/11/2026 9:35:00', '62895700189629', '120363331030729373@g.us', 'SHIFA', 'HASIL TIM FU EXPERT', 'GRUP',
                'Baris Dihapus Sheet', '081299998888', 'Samsung S25', '', '', 'SOSMED 5',
                'BJM.SOS.005 - SOSMED 5', '', '', '', '',
                'BJMC', '', '', '', 'LOSE',
                '', '', 'NON KREDIT', 'Desember-26', 'SAMSUNG', 'TRUE', '', '12/11/2026',
            ],
            [
                '', '', '', '', '', '', '', '', '', '', '', '',
                '', '', '', '', '', '', '', '', '', '', '', '',
                'NON KREDIT', 'Desember-99', '', 'FALSE', '', '',
            ],
        ];

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return (string) $csv;
    }

    public function test_smart_sync_latest_scope_upserts_updates_without_duplicating_or_overwriting_dihapus_grup(): void
    {
        Http::fake([
            'https://docs.google.com/spreadsheets/d/*' => Http::response($this->sampleCsv(), 200),
        ]);

        // Pre-existing row matched by same day & customer/barang (simulating webhook row with slight timestamp delta)
        $existingActive = SosmedKeep::create([
            'message_id' => 'BAILEYS_MSG_ACTIVE_01',
            'keep_timestamp' => '2026-12-11 09:11:30',
            'grup_id' => '120363331030729373@g.us',
            'nama' => 'Rini_Ilmi',
            'nomor_wa' => '6285247725547',
            'barang_keep' => 'laptop lenovo + gift laptop',
            'status' => 'ON PROGRESS',
            'periode' => 'Desember-26',
        ]);

        // Pre-existing row flagged DIHAPUS GRUP in DCMS — status must stay DIHAPUS GRUP
        $deletedInGroup = SosmedKeep::create([
            'message_id' => 'BAILEYS_MSG_REVOKED_02',
            'keep_timestamp' => '2026-12-11 09:30:35',
            'grup_id' => '120363331030729373@g.us',
            'nama' => 'Fikry Deleted',
            'nomor_wa' => '6282157154155',
            'barang_keep' => 'iPad Mini 7',
            'status' => 'DIHAPUS GRUP',
            'periode' => 'Desember-26',
        ]);

        $admin = User::factory()->create(['role' => 'superadmin']);

        $response = $this->actingAs($admin)->postJson(route('api.sosmed.import_google_sheet'), [
            'url' => GoogleSheetKeepSyncService::DEFAULT_SHEET_URL,
            'scope' => 'latest',
            'auto_sync' => true,
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'inserted' => 0,
                'updated' => 2,
                'unchanged' => 0,
            ]);

        // Spreadsheet overrides active row status, AR, feedback, & PIC
        $this->assertDatabaseHas('sosmed_keeps', [
            'id' => $existingActive->id,
            'message_id' => 'BAILEYS_MSG_ACTIVE_01',
            'status' => 'WIN',
            'report_ar' => '260330999',
            'nama_tim_follow_up' => 'BJM.SC.001 - SINTA',
            'feedback_tim_fu' => 'Sudah deal di store',
        ]);

        // Protected DIHAPUS GRUP status is preserved
        $this->assertDatabaseHas('sosmed_keeps', [
            'id' => $deletedInGroup->id,
            'status' => 'DIHAPUS GRUP',
        ]);

        // Trailing Desember-99, HAPUS DATA=TRUE, and Juni-26 (excluded by latest scope) were NOT inserted
        $this->assertDatabaseCount('sosmed_keeps', 2);
        $this->assertEquals('1', Setting::get(GoogleSheetKeepSyncService::SETTING_AUTO_SYNC_KEY));

        // Repeat sync is idempotent (0 inserted, 0 updated)
        $repeat = $this->actingAs($admin)->postJson(route('api.sosmed.import_google_sheet'), [
            'scope' => 'latest',
        ]);
        $repeat->assertOk()->assertJson([
            'inserted' => 0,
            'updated' => 0,
            'unchanged' => 2,
        ]);
    }

    public function test_smart_sync_all_scope_imports_new_rows_from_all_valid_periods(): void
    {
        Http::fake([
            'https://docs.google.com/spreadsheets/d/*' => Http::response($this->sampleCsv(), 200),
        ]);

        $admin = User::factory()->create(['role' => 'superadmin']);

        $response = $this->actingAs($admin)->postJson(route('api.sosmed.import_google_sheet'), [
            'scope' => 'all',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'inserted' => 3,
                'updated' => 0,
            ]);

        $this->assertDatabaseHas('sosmed_keeps', [
            'nama' => 'Annafi Lama',
            'nomor_wa' => '6281990402844',
            'periode' => 'Juni-26',
            'status' => 'WIN',
        ]);

        $this->assertDatabaseHas('sosmed_keeps', [
            'nama' => 'Rini_Ilmi',
            'nomor_wa' => '6285247725547',
            'periode' => 'Desember-26',
            'report_ar' => '260330999',
        ]);

        $this->assertDatabaseMissing('sosmed_keeps', [
            'nama' => 'Baris Dihapus Sheet',
        ]);

        $this->assertDatabaseMissing('sosmed_keeps', [
            'periode' => 'Desember-99',
        ]);
    }

    public function test_guest_user_cannot_trigger_google_sheet_sync(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)
            ->postJson(route('api.sosmed.import_google_sheet'), ['scope' => 'latest'])
            ->assertStatus(403);
    }

    public function test_report_ar_automatically_promotes_pending_keep_to_win_on_sync_and_migration(): void
    {
        $csvHeaders = [
            'Timestamp', 'Nomor Sender', 'Grup ID', 'Sender', 'GRUP', '!grup',
            'Nama', 'Nomor WA', 'Barang Keep', 'Tanggal Ambil', 'Catatan', 'Remarks',
            'Kode Sosmed', 'REPORT AR', 'Tanggal Input AR', 'AR dari VLOOKUP', 'Tanggal VLOOKUP',
            'Cabang', 'Evidence', 'Nomor Follow Up', 'Nama Tim Follow Up', 'Status',
            'Feedback Tim FU', 'NAMA TOKO KOMPETITOR (JIKA USER DEAL DI TOKO LAIN)',
            'USER KREDIT', 'PERIODE', 'ITEM', 'HAPUS DATA', 'Nomor FU', 'Tanggal',
        ];
        $csvRows = [
            [
                '12/11/2026 15:24:32', '62895700189629', '120363331030729373@g.us', 'SHIFA', 'ORDER ONLINE', 'GRUP',
                'Sutrio Wibowo', '', 'xiaomi 17 pro', '', '261211K7KBW515', 'SOSMED 23',
                'BJM.SOS.023 - SOSMED 23', '520118839', '12/11/2026', '', '',
                'ONLINE', '', '', '', 'PENDING',
                '', '', 'NON KREDIT', 'Desember-26', '', 'FALSE', '', '12/11/2026',
            ],
        ];
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $csvHeaders);
        fputcsv($stream, $csvRows[0]);
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        Http::fake([
            'https://docs.google.com/spreadsheets/d/*' => Http::response($csv, 200),
        ]);

        // Baris legacy dengan report_ar valid tapi status masih PENDING
        $legacyId = \Illuminate\Support\Facades\DB::table('sosmed_keeps')->insertGetId([
            'nama' => 'Legacy Marketplace',
            'nomor_wa' => '628123400001',
            'barang_keep' => 'Stylus Pen',
            'cabang' => 'ONLINE',
            'report_ar' => '260338884',
            'status' => 'PENDING',
            'periode' => 'Desember-26',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Status NEED TO CHECK tetap dipertahankan meski punya report_ar
        $needCheckId = \Illuminate\Support\Facades\DB::table('sosmed_keeps')->insertGetId([
            'nama' => 'Need Check Keep',
            'nomor_wa' => '628123400002',
            'barang_keep' => 'iPhone 16',
            'cabang' => 'BJMA',
            'report_ar' => '260338885',
            'status' => 'NEED TO CHECK',
            'periode' => 'Desember-26',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_12_170000_auto_win_sosmed_keeps_with_report_ar.php');
        $migration->up();

        $this->assertDatabaseHas('sosmed_keeps', ['id' => $legacyId, 'status' => 'WIN']);
        $this->assertDatabaseHas('sosmed_keeps', ['id' => $needCheckId, 'status' => 'NEED TO CHECK']);

        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)
            ->postJson(route('api.sosmed.import_google_sheet'), ['scope' => 'latest'])
            ->assertOk();

        $this->assertDatabaseHas('sosmed_keeps', [
            'nama' => 'Sutrio Wibowo',
            'report_ar' => '520118839',
            'status' => 'WIN',
        ]);
    }

    public function test_keep_kpi_summary_centralizes_win_or_report_ar_separates_online_and_formats_two_decimals(): void
    {
        $manager = User::factory()->create(['role' => 'superadmin']);
        $adminSosmed = User::factory()->create([
            'role' => 'admin',
            'kode_sosmed' => 'SOSMED 18',
        ]);

        // 1. WIN eksplisit (Reguler, SOSMED 18)
        SosmedKeep::create([
            'nama' => 'Cust Win Status',
            'nomor_wa' => '628111000111',
            'barang_keep' => 'iPhone 15',
            'cabang' => 'SAMPIT',
            'kode_sosmed' => 'SOSMED 18',
            'status' => 'WIN',
            'periode' => 'Desember-26',
        ]);

        // 2. Legacy row dengan status ON PROGRESS tetapi memiliki Report AR valid -> dihitung WIN (via DB insert agar menguji fallback query mentah)
        \Illuminate\Support\Facades\DB::table('sosmed_keeps')->insert([
            'nama' => 'Cust Win Report AR',
            'nomor_wa' => '628111000222',
            'barang_keep' => 'Soundcore R50i',
            'cabang' => 'SAMPIT',
            'kode_sosmed' => 'SOSMED 18',
            'kode_sosmed_norm' => 'SOSMED 18',
            'report_ar' => '260336719',
            'status' => 'ON PROGRESS',
            'periode' => 'Desember-26',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 3. Row aktif ON PROGRESS tanpa Report AR (Reguler, SOSMED 17)
        SosmedKeep::create([
            'nama' => 'Cust Progress',
            'nomor_wa' => '628111000333',
            'barang_keep' => 'Samsung Z Fold 8',
            'cabang' => 'BJMC',
            'kode_sosmed' => 'SOSMED 17',
            'status' => 'ON PROGRESS',
            'periode' => 'Desember-26',
        ]);

        // 4. Row DIHAPUS GRUP -> wajib dikecualikan dari total_keep & closing_rate
        SosmedKeep::create([
            'nama' => 'Cust Deleted Group',
            'nomor_wa' => '628111000444',
            'barang_keep' => 'Redmi Pad 2',
            'cabang' => 'BJMC',
            'kode_sosmed' => 'SOSMED 17',
            'report_ar' => '260999999',
            'status' => 'DIHAPUS GRUP',
            'periode' => 'Desember-26',
        ]);

        // 5. Row cabang ONLINE -> wajib terpisah ke scope=marketplace
        SosmedKeep::create([
            'nama' => 'Cust Marketplace Online',
            'nomor_wa' => '628111000555',
            'barang_keep' => 'Lenovo Ideapad',
            'cabang' => 'ONLINE',
            'kode_sosmed' => 'SOSMED 18',
            'status' => 'WIN',
            'periode' => 'Desember-26',
        ]);

        // Scope regular untuk manager: 3 aktif (2 WIN: 1 status + 1 report_ar, 1 ON PROGRESS) => 66.67%
        $regularRes = $this->actingAs($manager)->getJson(route('api.sosmed.keeps_kpi_summary', [
            'scope' => 'regular',
            'periode' => 'Desember-26',
        ]));

        $regularRes->assertOk()
            ->assertJsonPath('meta.scope', 'regular')
            ->assertJsonPath('meta.win_rule', 'STATUS_WIN_OR_VALID_REPORT_AR')
            ->assertJsonPath('meta.decimal_places', 2)
            ->assertJsonPath('summary.total_keep', 3)
            ->assertJsonPath('summary.deleted_in_group', 1)
            ->assertJsonPath('summary.closing_win', 2)
            ->assertJsonPath('summary.win_by_status', 1)
            ->assertJsonPath('summary.win_by_report_ar', 1)
            ->assertJsonPath('summary.on_progress', 1)
            ->assertJsonPath('summary.closing_rate', 66.67)
            ->assertJsonPath('summary.closing_rate_formatted', '66.67%')
            ->assertJsonPath('cabang_breakdown.0.cabang', 'SAMPIT')
            ->assertJsonPath('cabang_breakdown.0.closing_rate_formatted', '100.00%')
            ->assertJsonPath('cabang_breakdown.1.cabang', 'BJMC')
            ->assertJsonPath('cabang_breakdown.1.closing_rate_formatted', '0.00%');

        // Scope marketplace: hanya 1 keep ONLINE (100.00%)
        $mpRes = $this->actingAs($manager)->getJson(route('api.sosmed.keeps_kpi_summary', [
            'scope' => 'marketplace',
            'periode' => 'Desember-26',
        ]));

        $mpRes->assertOk()
            ->assertJsonPath('summary.total_keep', 1)
            ->assertJsonPath('summary.closing_win', 1)
            ->assertJsonPath('summary.closing_rate', 100)
            ->assertJsonPath('summary.closing_rate_formatted', '100.00%');

        // Endpoint /api/sosmed-keeps juga menyertakan kpi_summary & scope role SOSMED 18
        $scopedRes = $this->actingAs($adminSosmed)->getJson(route('api.sosmed.get_keeps', [
            'periode' => 'Desember-26',
        ]));

        $scopedRes->assertOk()
            ->assertJsonPath('kpi_summary.summary.total_keep', 2)
            ->assertJsonPath('kpi_summary.summary.closing_win', 2)
            ->assertJsonPath('kpi_summary.summary.closing_rate_formatted', '100.00%');
    }

    public function test_timestamp_fu_is_preserved_during_google_sheet_sync_and_returned_by_api(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);

        $keep = \App\Models\SosmedKeep::create([
            'keep_timestamp' => '2026-12-23 09:19:16',
            'nama' => 'Chatalia',
            'nomor_wa' => '628123033880',
            'barang_keep' => 'redmi pad 2',
            'cabang' => 'MISTORE',
            'kode_sosmed' => 'BJM.SOS.005 - SOSMED 5',
            'nama_tim_follow_up' => 'BJM.SC.017 - INTAN',
            'nomor_fu' => '6289608490123',
            'nomor_follow_up' => '6289608490123',
            'timestamp_fu' => '2026-12-23 09:24:10',
            'periode' => 'Desember-26',
            'status' => 'ON PROGRESS',
        ]);

        // CSV Google Sheet tidak memiliki kolom Timestamp FU, tetapi me-sync baris Chatalia
        $csvHeaders = [
            'Timestamp', 'Nomor Sender', 'Grup ID', 'Sender', 'GRUP', '!grup',
            'Nama', 'Nomor WA', 'Barang Keep', 'Tanggal Ambil', 'Catatan', 'Remarks',
            'Kode Sosmed', 'REPORT AR', 'Tanggal Input AR', 'AR dari VLOOKUP', 'Tanggal VLOOKUP',
            'Cabang', 'Evidence', 'Nomor Follow Up', 'Nama Tim Follow Up', 'Status',
            'Feedback Tim FU', 'NAMA TOKO KOMPETITOR (JIKA USER DEAL DI TOKO LAIN)',
            'USER KREDIT', 'PERIODE', 'ITEM', 'HAPUS DATA', 'Nomor FU', 'Tanggal',
        ];
        $csvRow = [
            '12/23/2026 09:19:16', '62895700189629', '120363331030729373@g.us', 'SHIFA', 'MISTORE', 'GRUP',
            'Chatalia', '628123033880', 'redmi pad 2', 'mau ke store', '-', 'SOSMED 5',
            'BJM.SOS.005 - SOSMED 5', '', '', '', '',
            'MISTORE', '', '6289608490123', 'BJM.SC.017 - INTAN', 'ON PROGRESS',
            '', '', 'NON KREDIT', 'Desember-26', '', 'FALSE', '6289608490123', '12/23/2026',
        ];
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $csvHeaders);
        fputcsv($stream, $csvRow);
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        Http::fake([
            'https://docs.google.com/spreadsheets/d/*' => Http::response($csv, 200),
        ]);

        $syncRes = $this->actingAs($admin)->postJson(route('api.sosmed.import_google_sheet'), [
            'scope' => 'all',
        ]);
        $syncRes->assertOk()->assertJsonPath('success', true);

        $keep->refresh();
        $this->assertSame('2026-12-23 09:24:10', $keep->timestamp_fu?->format('Y-m-d H:i:s'));

        $apiRes = $this->actingAs($admin)->getJson(route('api.sosmed.get_keeps', [
            'periode' => 'Desember-26',
        ]));
        $apiRes->assertOk()
            ->assertJsonPath('data.0.nama', 'Chatalia')
            ->assertJsonPath('data.0.timestamp_fu', '2026-12-23 09:24:10');
    }

    public function test_parse_sheet_timestamp_handles_indonesian_formats_and_falls_back_to_tanggal_column(): void
    {
        /** @var GoogleSheetKeepSyncService $service */
        $service = app(GoogleSheetKeepSyncService::class);

        $this->assertSame('2026-12-23 14:20:10', $service->parseSheetTimestamp('23/12/2026 14.20.10')?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-23 12:55:00', $service->parseSheetTimestamp('23/12/2026, 12:55 WITA')?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-22 09:15:00', $service->parseSheetTimestamp('22 Des 2026 09.15')?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 16:43:20', $service->parseSheetTimestamp('2026-12-21 16.43.20')?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 08:30:00', $service->parseSheetTimestamp('20-12-26 08:30')?->format('Y-m-d H:i:s'));

        // Uji sync CSV dengan Timestamp titik Indonesia + baris dengan Timestamp kosong yang fallback ke kolom Tanggal
        $admin = User::factory()->create(['role' => 'superadmin']);
        $csvHeaders = [
            'Timestamp', 'Nama', 'Nomor WA', 'Barang Keep', 'Cabang', 'Status', 'PERIODE', 'Tanggal',
        ];
        $rows = [
            ['22/12/2026 16.43.20', 'Rita Dot', '087852513618', 'Redmi 17', 'MISTORE', 'PENDING', 'Desember-26', '22/12/2026'],
            ['', 'Andi Tanggal', '081234567890', 'iPhone 15', 'BJMC', 'PENDING', 'Desember-26', '21/12/2026'],
        ];
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $csvHeaders);
        foreach ($rows as $r) {
            fputcsv($stream, $r);
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        Http::fake([
            'https://docs.google.com/spreadsheets/d/*' => Http::response($csv, 200),
        ]);

        $syncRes = $this->actingAs($admin)->postJson(route('api.sosmed.import_google_sheet'), [
            'scope' => 'all',
        ]);
        $syncRes->assertOk()->assertJsonPath('inserted', 2);

        $rita = SosmedKeep::where('nama', 'Rita Dot')->firstOrFail();
        $andi = SosmedKeep::where('nama', 'Andi Tanggal')->firstOrFail();
        $this->assertSame('2026-12-22 16:43:20', $rita->keep_timestamp?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 00:00:00', $andi->keep_timestamp?->format('Y-m-d H:i:s'));
    }
}
