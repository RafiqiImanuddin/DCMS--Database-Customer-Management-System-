<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Str;

class SopModuleService
{
    public const SETTING_KEY = 'sop_training_modules_v1';

    /**
     * Ambil seluruh modul SOP dari database (atau default bawaan bila belum dikustomisasi).
     *
     * @return array<int, array{
     *     id: string,
     *     order: int,
     *     category: string,
     *     title: string,
     *     role_target: string,
     *     items_badge: string,
     *     summary: string,
     *     catatan_template: string,
     *     updated_at: string,
     *     updated_by: string,
     *     steps: array<int, array{
     *         step_no: int,
     *         title: string,
     *         pic: string,
     *         instruction: string,
     *         script: string,
     *         output: string
     *     }>
     * }>
     */
    public function getModules(): array
    {
        $raw = Setting::get(self::SETTING_KEY);
        if ($raw !== null && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && ! empty($decoded)) {
                return $this->normalizeModulesList($decoded);
            }
        }

        return $this->defaultModules();
    }

    /**
     * Simpan atau perbarui satu modul ke database Settings.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    public function upsertModule(array $input, string $actorName): array
    {
        $modules = $this->getModules();
        $id = trim((string) ($input['id'] ?? ''));
        if ($id === '') {
            $id = 'mod_'.Str::lower(Str::random(8));
        }

        $stepsInput = is_array($input['steps'] ?? null) ? $input['steps'] : [];
        $normalizedSteps = [];
        $stepIdx = 1;
        foreach ($stepsInput as $step) {
            if (! is_array($step)) {
                continue;
            }
            $sTitle = trim((string) ($step['title'] ?? ''));
            $sInst = trim((string) ($step['instruction'] ?? ''));
            if ($sTitle === '' && $sInst === '') {
                continue;
            }
            $normalizedSteps[] = [
                'step_no' => $stepIdx++,
                'title' => $sTitle !== '' ? $sTitle : 'Langkah '.$stepIdx,
                'pic' => trim((string) ($step['pic'] ?? 'Admin Sosmed / Tim FU')) ?: 'Admin Sosmed / Tim FU',
                'instruction' => $sInst,
                'script' => trim((string) ($step['script'] ?? '')),
                'output' => trim((string) ($step['output'] ?? '')),
            ];
        }

        $payload = [
            'id' => $id,
            'order' => max(1, (int) ($input['order'] ?? (count($modules) + 1))),
            'category' => trim((string) ($input['category'] ?? 'Follow Up')) ?: 'Follow Up',
            'title' => trim((string) ($input['title'] ?? 'Modul Baru')),
            'role_target' => trim((string) ($input['role_target'] ?? 'Admin Sosmed & Tim FU')) ?: 'Admin Sosmed & Tim FU',
            'items_badge' => trim((string) ($input['items_badge'] ?? '')),
            'summary' => trim((string) ($input['summary'] ?? '')),
            'catatan_template' => trim((string) ($input['catatan_template'] ?? '')),
            'updated_at' => now('Asia/Makassar')->format('d M Y H:i').' WITA',
            'updated_by' => $actorName !== '' ? $actorName : 'Superadmin',
            'steps' => $normalizedSteps,
        ];

        $replaced = false;
        foreach ($modules as $idx => $existing) {
            if (($existing['id'] ?? '') === $id) {
                $modules[$idx] = $payload;
                $replaced = true;
                break;
            }
        }

        if (! $replaced) {
            $modules[] = $payload;
        }

        $normalized = $this->normalizeModulesList($modules);
        Setting::set(self::SETTING_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $normalized;
    }

    /**
     * Hapus modul tertentu berdasarkan ID.
     *
     * @return array<int, array<string, mixed>>
     */
    public function deleteModule(string $moduleId): array
    {
        $modules = array_values(array_filter(
            $this->getModules(),
            fn (array $mod): bool => ($mod['id'] ?? '') !== $moduleId
        ));

        $normalized = $this->normalizeModulesList($modules);
        Setting::set(self::SETTING_KEY, json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $normalized;
    }

    /**
     * Kembalikan seluruh modul ke template standar bawaan sistem.
     *
     * @return array<int, array<string, mixed>>
     */
    public function resetToDefault(): array
    {
        Setting::forget(self::SETTING_KEY);

        return $this->defaultModules();
    }

    /**
     * Urutkan dan normalkan struktur array modul agar konsisten di Blade & JSON.
     *
     * @param  array<int, array<string, mixed>>  $modules
     * @return array<int, array<string, mixed>>
     */
    private function normalizeModulesList(array $modules): array
    {
        usort($modules, fn (array $a, array $b): int => ((int) ($a['order'] ?? 999)) <=> ((int) ($b['order'] ?? 999)));

        $result = [];
        foreach (array_values($modules) as $i => $mod) {
            $steps = [];
            foreach (array_values((array) ($mod['steps'] ?? [])) as $si => $st) {
                if (! is_array($st)) {
                    continue;
                }
                $steps[] = [
                    'step_no' => $si + 1,
                    'title' => (string) ($st['title'] ?? 'Langkah '.($si + 1)),
                    'pic' => (string) ($st['pic'] ?? 'Tim Terkait'),
                    'instruction' => (string) ($st['instruction'] ?? ''),
                    'script' => (string) ($st['script'] ?? ''),
                    'output' => (string) ($st['output'] ?? ''),
                ];
            }

            $result[] = [
                'id' => (string) ($mod['id'] ?? 'mod_'.($i + 1)),
                'order' => $i + 1,
                'category' => (string) ($mod['category'] ?? 'Follow Up'),
                'title' => (string) ($mod['title'] ?? 'Modul '.($i + 1)),
                'role_target' => (string) ($mod['role_target'] ?? 'Admin Sosmed & Tim FU'),
                'items_badge' => (string) ($mod['items_badge'] ?? ''),
                'summary' => (string) ($mod['summary'] ?? ''),
                'catatan_template' => (string) ($mod['catatan_template'] ?? ''),
                'updated_at' => (string) ($mod['updated_at'] ?? 'Standar Sistem'),
                'updated_by' => (string) ($mod['updated_by'] ?? 'System Default'),
                'steps' => $steps,
            ];
        }

        return $result;
    }

    /**
     * Daftar modul standar bawaan (Follow Up, Up-Selling, Cross-Selling ATG/Case/Perdana, Objection).
     *
     * @return array<int, array<string, mixed>>
     */
    public function defaultModules(): array
    {
        return [
            [
                'id' => 'mod_followup_user',
                'order' => 1,
                'category' => 'Follow Up',
                'title' => 'Modul 1: SOP Follow-Up User Step-by-Step (Chat -> Keep -> Cabang -> H+1)',
                'role_target' => 'Admin Sosmed & Tim Follow-Up Cabang',
                'items_badge' => 'OLA <= 15 Menit • Format Keep • Auto FU',
                'summary' => 'Runtutan standar melayani user dari chat masuk pertama kali, penggalian kebutuhan, pengisian Format Keep, respon cepat tim cabang, hingga follow-up jika belum datang.',
                'catatan_template' => 'Minat ambil [Hari/Jam] di cabang [Nama Cabang], sdh diinfokan syarat & estimasi.',
                'updated_at' => 'Standar Sistem',
                'updated_by' => 'System Default',
                'steps' => [
                    [
                        'step_no' => 1,
                        'title' => 'Sapa Ramah & Gali Kebutuhan User (Discovery)',
                        'pic' => 'Admin Sosmed',
                        'instruction' => 'Balas chat maksimal <= 5 menit dengan sapaan 3S ("Kak [Nama]"). Tanyakan 3 hal inti: tipe HP yang dicari, kebutuhan utama (gaming/foto/kerja), dan rencana pembayaran (Cash / Kredit / Trade-In).',
                        'script' => 'Halo Kak [Nama], terima kasih sudah menghubungi Gadgetmart 😊 Untuk [Tipe HP] ready ya Kak! Rencananya mau ambil Cash, Kredit, atau Trade-In? Boleh info pemakaian hariannya biar kami rekomendasikan varian paling pas.',
                        'output' => 'Kebutuhan & metode bayar user teridentifikasi jelas sebelum masuk penawaran harga.',
                    ],
                    [
                        'step_no' => 2,
                        'title' => 'Kunci Komitmen Unit & Isi Format Keep Lengkap',
                        'pic' => 'Admin Sosmed',
                        'instruction' => 'Setelah customer sepakat unit & cabang, tawarkan dulu cross-selling ringan, lalu kirim Format Keep resmi berisi Nama, Nomor WA aktif, Barang Keep, Tanggal Ambil, Cabang, dan Catatan penawaran.',
                        'script' => 'Siap Kak, unit [Tipe HP] kami bantu keep ke cabang [Cabang] ya. Boleh konfirmasi perkiraan jam kedatangannya hari ini atau besok Kak, biar unit & kelengkapannya bisa langsung disiapkan tim cabang?',
                        'output' => 'Pesan Format Keep masuk Grup WA Cabang dan otomatis terekam ke tab Format Keep DCMS.',
                    ],
                    [
                        'step_no' => 3,
                        'title' => 'Claim Cepat Tim Cabang & Konfirmasi Kedatangan (OLA <= 15m)',
                        'pic' => 'Tim Follow-Up Store (PIC)',
                        'instruction' => 'Tim FU cabang wajib memberi reaction jempol di grup WA maksimal 15 menit setelah Format Keep masuk, lalu chat pribadi customer untuk cek kesiapan stok & mengkonfirmasi jam kedatangan.',
                        'script' => 'Halo Kak [Nama], perkenalkan saya [Nama PIC] dari Gadgetmart Cabang [Cabang] 🙏 Pesanan keep [Tipe HP] sudah kami terima & unit ready ya Kak. Rencana merapat ke store jam berapa hari ini biar kami siapkan di meja layanan?',
                        'output' => 'Timestamp FU terisi di DCMS, status berubah otomatis dari PENDING menjadi On Progress.',
                    ],
                    [
                        'step_no' => 4,
                        'title' => 'Re-Follow Up H+1 / Reschedule Jika Belum Datang',
                        'pic' => 'Tim FU / Admin Sosmed',
                        'instruction' => 'Jika customer belum datang sesuai estimasi tanggal ambil atau masih menunda ("kabari lagi"), lakukan follow-up santun di H+1 tanpa menekan untuk menanyakan kendala atau menjadwalkan ulang.',
                        'script' => 'Halo Kak [Nama], izin follow-up untuk keep [Tipe HP] di cabang [Cabang] ya Kak 😊 Apakah hari ini jadi mampir ke store, atau mau dijadwalkan ulang besok agar stok tetap aman kami pegangkan?',
                        'output' => 'Customer konfirmasi jadwal ulang atau tercatat statusnya (WIN dengan No. AR / LOSE dengan alasan jelas).',
                    ],
                ],
            ],
            [
                'id' => 'mod_upselling_unit',
                'order' => 2,
                'category' => 'Up-Selling',
                'title' => 'Modul 2: Teknik Up-Selling Unit Utama (Sebelum Format Keep Dikunci)',
                'role_target' => 'Admin Sosmed & Sales Store',
                'items_badge' => 'Upgrade Memori • Seri Pro / 5G • Selisih Cicilan',
                'summary' => 'Panduan menaikkan kelas unit pilihan customer sebelum transaksi dikunci dengan membandingkan selisih biaya harian/bulanan vs manfaat jangka panjang.',
                'catatan_template' => 'Awal minat [Varian Dasar], berhasil up-sell ke [Varian Atas] / pertimbangkan di store.',
                'updated_at' => 'Standar Sistem',
                'updated_by' => 'System Default',
                'steps' => [
                    [
                        'step_no' => 1,
                        'title' => 'Deteksi Peluang Upgrade Storage (128GB -> 256GB)',
                        'pic' => 'Admin Sosmed',
                        'instruction' => 'Tanyakan apakah customer sering foto/video, simpan chat WA bertahun-tahun, atau main game berat. Jika iya, tawarkan varian memori satu tingkat di atasnya sebelum mengirim Format Keep.',
                        'script' => 'Kak, kalau sering simpan foto/video & aplikasi berat, nambah dikit ke varian 256GB jauh lebih lega buat pemakaian 2-3 tahun lho. Selisih cicilannya cuma beda tipis sekitar [Nominal]/bln daripada nanti memori cepat penuh.',
                        'output' => 'Customer sadar nilai jangka panjang sebelum mengunci anggaran di varian paling bawah.',
                    ],
                    [
                        'step_no' => 2,
                        'title' => 'Bandingkan Fitur Seri Standar vs Seri Pro / 5G',
                        'pic' => 'Admin Sosmed / PIC Store',
                        'instruction' => 'Jika customer menanyakan performa kamera, layar AMOLED/120Hz, atau kecepatan chipset, tampilkan perbandingan 2 keunggulan utama seri lebih tinggi yang langsung terasa.',
                        'script' => 'Untuk kebutuhan foto & konten, seri [Tipe Lebih Tinggi] sudah dapat kamera OIS + pengisian daya lebih ngebut Kak. Kalau diambil kredit/trade-in bedanya sangat ringan, mau saya hitungkan perbandingannya sekalian?',
                        'output' => 'Kenaikan nilai unit utama (ticket size) sebelum Format Keep dikirim atau saat konsultasi di store.',
                    ],
                ],
            ],
            [
                'id' => 'mod_crosssell_atg_case_perdana',
                'order' => 3,
                'category' => 'Cross-Selling',
                'title' => 'Modul 3: Penawaran Cross-Selling 3 Item Utama (Antigores, Case HP, Kartu Perdana)',
                'role_target' => 'Admin Sosmed, Tim FU Cabang & Kasir Store',
                'items_badge' => 'Antigores (ATG) • Case HP • Kartu Perdana',
                'summary' => 'Step-by-step penawaran aksesoris & perdana tepat setelah unit HP disepakati agar perangkat customer langsung aman dan siap pakai keluar toko.',
                'catatan_template' => 'sdh ditawarkan ATG 10% + Case HP + Kartu Perdana (siapkan di store / cek fisik saat unboxing)',
                'updated_at' => 'Standar Sistem',
                'updated_by' => 'System Default',
                'steps' => [
                    [
                        'step_no' => 1,
                        'title' => 'Item #1 — Penawaran Antigores / Tempered Glass (ATG)',
                        'pic' => 'Admin Sosmed -> PIC & Kasir Store',
                        'instruction' => 'Tawarkan tepat setelah tipe HP deal. Tekankan 2 alasan kuat: layar HP baru masih mulus 100% di hari pertama dan di Gadgetmart langsung dipasangkan rapi oleh tim toko tanpa gelembung.',
                        'script' => 'Biar pas ambil nanti layar HP barunya langsung aman dari goresan hari pertama, mau sekalian kita siapkan Antigores-nya juga Kak? Khusus customer keep ada promo spesial & langsung dipasangkan rapi oleh tim toko kita ✨',
                        'output' => 'Tercatat di kolom Catatan Format Keep (misal: sdh ditawarkan ATG 10%) dan disiapkan fisik di cabang.',
                    ],
                    [
                        'step_no' => 2,
                        'title' => 'Item #2 — Penawaran Case HP (Softcase / Anti-Shock / MagSafe)',
                        'pic' => 'Admin Sosmed -> PIC & Kasir Store',
                        'instruction' => 'Fokus pada perlindungan modul kamera yang menonjol & bodi licin. Di cabang, bawa 2-3 contoh model case langsung ke meja unboxing agar customer bisa memegang dan mencoba pas-tidaknya.',
                        'script' => 'Sekalian nanti pas di store mau disiapkan pilihan Case pelindungnya juga Kak? Tipe ini kameranya agak menonjol jadi lebih aman pakai case dari awal — nanti boleh pegang & coba model bening atau matte langsung saat ambil unit 🙌',
                        'output' => 'Customer melihat/memegang fisik case saat unboxing dan memilih paket bundling dengan ATG.',
                    ],
                    [
                        'step_no' => 3,
                        'title' => 'Item #3 — Penawaran Kartu Perdana & Paket Data Siap Pakai',
                        'pic' => 'Admin Sosmed -> Kasir / Teknisi Setup',
                        'instruction' => 'Tawarkan saat konfirmasi atau ketika tim toko membantu pindah data WhatsApp & download aplikasi awal. Jika customer sudah punya nomor lama, arahkan sebagai SIM-2 khusus kuota data.',
                        'script' => 'Btw untuk HP barunya nanti apakah butuh sekalian Kartu Perdana / paket kuota baru Kak? Di store ready perdana kuota & langsung kami bantu registrasi saat setup/pindah data, jadi keluar toko HP sudah langsung aktif internetan 📶',
                        'output' => 'Kartu Perdana aktif di HP baru dan terinput di faktur transaksi bersama unit HP.',
                    ],
                    [
                        'step_no' => 4,
                        'title' => 'Strategi Bundling Bertingkat (Down-Sell Paket Saat Di Store)',
                        'pic' => 'Frontliner / Kasir Store',
                        'instruction' => 'Selalu tawarkan Tier 1 (Paket Komplit: ATG + Case + Perdana). Jika keberatan, turunkan ke Tier 2 (Paket Aman: ATG + Case). Jika budget ketat, amankan Tier 3 (Antigores saja) agar tetap ada Cross-Selling di faktur AR.',
                        'script' => 'Kalau mau langsung lengkap tinggal pakai ada paket ATG + Case + Perdana harga spesial Kak. Atau kalau perdana sudah aman, minimal ambil paket proteksi ATG + Case biar bodi & layar langsung terlindungi dari hari pertama ya.',
                        'output' => 'Item Cross-Selling masuk faktur AR WIN dan otomatis terdeteksi saat upload Excel Cross-Selling di DCMS.',
                    ],
                ],
            ],
            [
                'id' => 'mod_objection_dcms',
                'order' => 4,
                'category' => 'Objection & Audit',
                'title' => 'Modul 4: Handling Objection Customer & Audit Catatan di DCMS',
                'role_target' => 'Seluruh Admin Sosmed, PIC Cabang & Kasir',
                'items_badge' => 'Anti Penolakan • Cek Status AR • Attach Rate',
                'summary' => 'Cara menjawab keberatan umum konsumen secara halus serta standar pencatatan Format Keep hingga validasi faktur Cross-Selling di menu Cek Status AR.',
                'catatan_template' => 'Sdh ditawarkan ATG/Case/Perdana (customer cek fisik di store) — mohon re-offer saat unboxing.',
                'updated_at' => 'Standar Sistem',
                'updated_by' => 'System Default',
                'steps' => [
                    [
                        'step_no' => 1,
                        'title' => 'Atasi Penolakan: "Nanti aja belinya / Di online lebih murah"',
                        'pic' => 'Admin Sosmed / Kasir Store',
                        'instruction' => 'Jangan berdebat soal harga online. Akui pilihan online, lalu soroti risiko salah ukuran, retak di pengiriman, dan biaya/kesulitan pasang sendiri dibanding jaminan presisi + gratis pasang teknisi toko.',
                        'script' => 'Betul Kak di online banyak pilihan, tapi risiko salah ukuran atau bergelembung pas pasang sendiri sering kejadian. Di Gadgetmart Kakak bisa pegang bahannya dulu, dijamin presisi tipe HP-nya, plus langsung dipasang rapi oleh teknisi kami.',
                        'output' => 'Keberatan teredam tanpa merusak kenyamanan customer; peluang closing saat lihat fisik tetap terbuka.',
                    ],
                    [
                        'step_no' => 2,
                        'title' => 'Wajib Tulis Hasil Penawaran di Catatan Format Keep & Audit AR',
                        'pic' => 'Admin Sosmed & Superadmin',
                        'instruction' => 'Setiap Format Keep wajib mencantumkan catatan status penawaran cross-selling agar PIC toko tahu item mana yang perlu di-re-offer. Setelah closing WIN, masukkan No. AR dan unggah file Cross-Selling di menu Cek Status AR.',
                        'script' => 'Contoh Catatan Format Keep: "sdh ditawarkan ATG 10% dan kartu perdana — customer cek model case di cabang."',
                        'output' => 'Data tersinkronisasi antara Format Keep, Tim FU cabang, dan KPI Total Omset Cross-Selling di DCMS.',
                    ],
                ],
            ],
        ];
    }
}
