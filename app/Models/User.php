<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'username', 'phone', 'password', 'role', 'kode_sosmed', 'kode_sosmed_norm', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    /**
     * Cek apakah akun memiliki hak akses Superadmin.
     */
    public function isSuperAdmin(): bool
    {
        return ($this->role ?? 'admin') === 'superadmin';
    }

    /**
     * Cek apakah akun merupakan Manager (akses lihat seluruh data CRM & operasional).
     */
    public function isManager(): bool
    {
        return in_array($this->role, ['superadmin', 'manager'], true);
    }

    /**
     * Cek apakah akun memiliki hak akses Admin (Superadmin, Manager, atau Admin).
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['superadmin', 'manager', 'admin'], true);
    }

    /**
     * Cek apakah akun berhak mengakses seluruh data operasional (CRM, Format Keep, Master Customer) lintas kode admin sosmed.
     */
    public function canViewAllOperationalData(): bool
    {
        return $this->isSuperAdmin() || $this->isManager() || $this->isGuest();
    }

    /**
     * Alias kompatibilitas untuk cek akses global CRM.
     */
    public function canViewAllCrm(): bool
    {
        return $this->canViewAllOperationalData();
    }

    /**
     * Ambil kode admin sosmed yang telah dinormalisasi pada akun ini (mis. "SOSMED 17").
     */
    public function normalizedKodeSosmed(): string
    {
        $raw = $this->kode_sosmed_norm ?: $this->kode_sosmed;
        if (trim((string) $raw) === '' && preg_match('/(?:SOSMED\s*[-_.]*\s*0*\d+|\.SOS\.0*\d+)/i', (string) ($this->username ?? ''))) {
            $raw = $this->username;
        }

        return self::normalizeKodeSosmed($raw);
    }

    /**
     * Normalisasi kode admin sosmed menjadi bentuk kanonik (mis. "BJM.SOS.017 - SOSMED 17" -> "SOSMED 17").
     */
    public static function normalizeKodeSosmed(?string $raw): string
    {
        $val = strtoupper(trim((string) $raw));
        if ($val === '' || $val === '-') {
            return '';
        }

        if (preg_match('/\bSOSMED\s*[-_.]*\s*0*(\d+)\b/i', $val, $m)) {
            return 'SOSMED ' . (int) $m[1];
        }

        if (preg_match('/\.SOS\.0*(\d+)\b/i', $val, $m)) {
            return 'SOSMED ' . (int) $m[1];
        }

        return $val;
    }

    /**
     * Cek apakah akun merupakan user default / staff biasa.
     */
    public function isDefaultUser(): bool
    {
        return ! $this->isAdmin() && ! $this->isGuest();
    }

    /**
     * Cek apakah akun merupakan akun Tamu (Guest).
     */
    public function isGuest(): bool
    {
        return ($this->role ?? '') === 'guest';
    }

    /**
     * Definisi seluruh modul/fitur yang dapat diaktifkan/dinonaktifkan melalui checklist izin akun.
     *
     * @return array<string, array{name: string, description: string, category: string, default_roles: array<string>}>
     */
    public static function availableFeatures(): array
    {
        return [
            // Kategori 1: Customer & Outreach CRM
            'dashboard' => [
                'name' => 'Dashboard Utama',
                'description' => 'Akses ringkasan statistik, performa penjualan, dan grafik KPI.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin', 'user'],
            ],
            'predictions' => [
                'name' => 'Master Customer & Prediksi',
                'description' => 'Melihat data master customer dan prediksi repeat order AI.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin', 'user'],
            ],
            'predictions_assign' => [
                'name' => 'Assign Leads Customer',
                'description' => 'Menugaskan customer/leads ke admin sales atau CS.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin'],
            ],
            'predictions_download' => [
                'name' => 'Download Data Customer',
                'description' => 'Mengunduh / ekspor file Excel atau CSV data customer.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin'],
            ],
            'leads' => [
                'name' => 'Leads Customer',
                'description' => 'Melihat daftar calon pembeli dan memantau status interaksi leads.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['manager', 'admin', 'user'],
            ],
            'crm' => [
                'name' => 'CRM Follow-Up Broadcast',
                'description' => 'Mengelola progres follow-up hasil broadcast (New, Responded, On Progress, WIN, LOSE) sesuai hak akses Manager/Admin Sosmed.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['manager', 'admin', 'user'],
            ],
            'broadcasts' => [
                'name' => 'Laporan Broadcast WhatsApp',
                'description' => 'Melihat rekap blast WhatsApp, status terkirim, gagal, dan antrean.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin', 'user'],
            ],
            'broadcasts_create' => [
                'name' => 'Kirim Broadcast & Kelola Template',
                'description' => 'Membuat pesan blast baru dan menambah/mengubah template broadcast.',
                'category' => 'Customer & Outreach',
                'default_roles' => ['admin'],
            ],
            'pricelist' => [
                'name' => 'Pricelist Gadget & Skema',
                'description' => 'Akses katalog harga gadgetmart, skema kredit, dan sinkronisasi excel.',
                'category' => 'Customer & Outreach',
                'default_roles' => [],
            ],

            // Kategori 2: Workspace Sosmed
            'workspace_dashboard' => [
                'name' => 'Workspace: Dashboard Sosmed',
                'description' => 'Akses Tab 1: Ringkasan KPI dan grafik performa tim sosmed.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin', 'user'],
            ],
            'workspace_matrix' => [
                'name' => 'Workspace: Report Matrix',
                'description' => 'Akses Tab 2: Laporan Daily Matrix, Omzet, GP, dan Cross-Selling.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin', 'user'],
            ],
            'workspace_cek_ar' => [
                'name' => 'Workspace: Cek Status AR',
                'description' => 'Akses Tab 3: Cek status Account Receivable dan outstanding nota.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_format_keep' => [
                'name' => 'Workspace: Format Keep',
                'description' => 'Akses Tab 4: Pencatatan form keep barang / booking pelanggan cabang toko.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_marketplace' => [
                'name' => 'Workspace: Dashboard Marketplace',
                'description' => 'Akses Tab 13: Rekap terpisah Format Keep Cabang ONLINE / Marketplace (Shopee, Tokopedia, TikTok).',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_format_keep_delete' => [
                'name' => 'Workspace: Hapus Data Format Keep',
                'description' => 'Izin menghapus baris transaksi booking / keep customer di Tab 4 Format Keep.',
                'category' => 'Workspace Sosmed',
                'default_roles' => [],
            ],
            'workspace_ola_cabang' => [
                'name' => 'Workspace: Dashboard OLA Cabang',
                'description' => 'Akses Tab 10: Dashboard performa OLA / SLA kecepatan respon claim keep cabang.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_closing_rate_cabang' => [
                'name' => 'Workspace: Top Closing Rate Cabang',
                'description' => 'Akses Tab 14: Dashboard peringkat performa cabang & PIC berdasarkan Closing Rate tertinggi (non-Marketplace).',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_tracking_ar' => [
                'name' => 'Workspace: Tracking AR',
                'description' => 'Akses Tab 5: Riwayat pelacakan dan konfirmasi pelunasan piutang AR.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_klaim_ar' => [
                'name' => 'Workspace: Klaim AR',
                'description' => 'Akses Tab 6: Pengajuan dan verifikasi klaim nota/AR cabang.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_customer_segmentation' => [
                'name' => 'Workspace: Customer Segmentation',
                'description' => 'Akses Tab 11: Analisis segmentasi customer, chart item terjual based on format keep, dan komparasi kredit vs non-kredit.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin', 'user'],
            ],
            'workspace_auto_fu_h1' => [
                'name' => 'Workspace: Rekap Auto Follow Up H+1',
                'description' => 'Akses Tab 12: Rekapitulasi Auto Follow Up H+1 format keep, status broadcast WhatsApp ke PIC via Baileys Bot Gateway.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin', 'user'],
            ],
            'workspace_inbox_fu' => [
                'name' => 'Workspace: Inbox Follow-Up',
                'description' => 'Akses Tab 9: Inbox interaksi pesan WhatsApp dan tindak lanjut FU.',
                'category' => 'Workspace Sosmed',
                'default_roles' => ['admin'],
            ],
            'workspace_archives' => [
                'name' => 'Workspace: Arsip Pencapaian',
                'description' => 'Akses Tab 7: Riwayat arsip pencapaian bulanan tim admin sales.',
                'category' => 'Workspace Sosmed',
                'default_roles' => [],
            ],
            'workspace_admin_settings' => [
                'name' => 'Workspace: Pengaturan Admin',
                'description' => 'Akses Tab 8: Upload foto profil sales dan target omzet sosmed.',
                'category' => 'Workspace Sosmed',
                'default_roles' => [],
            ],

            // Kategori 3: Dashboard Manager
            'monitoring_sales' => [
                'name' => 'Monitoring Admin Sales',
                'description' => 'Evaluasi scorecard harian, sinkronisasi KPI, dan peninjauan sales.',
                'category' => 'Dashboard Manager',
                'default_roles' => ['admin'],
            ],
            'sosmed_shifts' => [
                'name' => 'Jadwal Shift Admin Sosmed',
                'description' => 'Kelola jadwal piket & shift kerja admin sosmed (Pagi, Siang, Lembur, Off).',
                'category' => 'Dashboard Manager',
                'default_roles' => ['admin', 'user'],
            ],
            'monitoring_sales_export' => [
                'name' => 'Export Rekap Monitoring',
                'description' => 'Unduh laporan rekap penilaian KPI sales ke file Excel.',
                'category' => 'Dashboard Manager',
                'default_roles' => ['admin'],
            ],
            'quotations' => [
                'name' => 'Surat Penawaran Harga',
                'description' => 'Membuat, mengedit, mencetak, dan mengelola arsip surat penawaran harga.',
                'category' => 'Dashboard Manager',
                'default_roles' => ['admin'],
            ],

            // Kategori 4: Panduan & SOP
            'guidance' => [
                'name' => 'Panduan & SOP Operasional',
                'description' => 'Dokumen SOP sales, pedoman kerja, dan rumus perhitungan potensi.',
                'category' => 'Panduan & SOP',
                'default_roles' => ['admin', 'user'],
            ],

            // Kategori 5: Pengaturan Sistem
            'imports' => [
                'name' => 'Pusat Unggah Data (SAP / Turnover)',
                'description' => 'Import file Excel transaksi cross-selling SAP dan omzet cabang.',
                'category' => 'Pengaturan Sistem',
                'default_roles' => [],
            ],
            'watzap_settings' => [
                'name' => 'Setup WhatsApp Gateway (WatZap)',
                'description' => 'Konfigurasi nomor gateway, API key WatZap, dan pendaftaran webhook.',
                'category' => 'Pengaturan Sistem',
                'default_roles' => ['admin'],
            ],
            'employee_settings' => [
                'name' => 'Data Karyawan & Bobot KPI',
                'description' => 'Kelola master data admin sales dan bobot kriteria penilaian kinerja.',
                'category' => 'Pengaturan Sistem',
                'default_roles' => [],
            ],
            'monthly_targets' => [
                'name' => 'Target Omzet Bulanan',
                'description' => 'Mengatur target omzet bulanan cabang dan evaluasi target tim.',
                'category' => 'Pengaturan Sistem',
                'default_roles' => [],
            ],
        ];
    }

    /**
     * Dapatkan daftar kategori fitur untuk pengelompokan di tampilan checklist.
     *
     * @return array<string, array<string, array{name: string, description: string, category: string, default_roles: array<string>}>>
     */
    public static function groupedFeatures(): array
    {
        $grouped = [];
        foreach (static::availableFeatures() as $key => $feature) {
            $category = $feature['category'];
            if (! isset($grouped[$category])) {
                $grouped[$category] = [];
            }
            $grouped[$category][$key] = $feature;
        }

        return $grouped;
    }

    /**
     * Dapatkan daftar default permissions untuk sebuah role.
     *
     * @return array<string>
     */
    public static function defaultPermissionsForRole(string $role): array
    {
        if ($role === 'superadmin') {
            return array_keys(static::availableFeatures());
        }

        if ($role === 'manager') {
            return array_values(array_diff(array_keys(static::availableFeatures()), [
                'imports',
                'employee_settings',
                'monthly_targets',
            ]));
        }

        if ($role === 'guest') {
            $blockedForGuest = [
                'predictions_assign',
                'predictions_download',
                'broadcasts_create',
                'monitoring_sales_export',
                'workspace_format_keep_delete',
            ];

            return array_values(array_diff(array_keys(static::availableFeatures()), $blockedForGuest));
        }

        $permissions = [];
        foreach (static::availableFeatures() as $key => $meta) {
            if (in_array($role, $meta['default_roles'], true)) {
                $permissions[] = $key;
            }
        }

        return $permissions;
    }

    /**
     * Izin standar seragam khusus akun Admin Sosmed (*@dcms.local).
     *
     * @return array<string>
     */
    public static function defaultSosmedAdminPermissions(): array
    {
        return [
            'predictions',
            'leads',
            'crm',
            'broadcasts',
            'broadcasts_create',
            'workspace_format_keep',
            'monitoring_sales',
            'guidance',
            'watzap_settings',
        ];
    }

    /**
     * Cek apakah akun ini merupakan akun Admin dengan domain internal sosmed*@dcms.local.
     */
    public function isSosmedAdminAccount(): bool
    {
        if (($this->role ?? '') !== 'admin') {
            return false;
        }

        $email = strtolower(trim((string) $this->email));

        return str_ends_with($email, '@dcms.local')
            && (str_contains($email, 'sosmed') || $this->normalizedKodeSosmed() !== '');
    }

    /**
     * Dapatkan daftar izin bawaan yang berlaku untuk instance akun ini.
     *
     * @return array<string>
     */
    public function defaultPermissions(): array
    {
        if ($this->isSosmedAdminAccount()) {
            return static::defaultSosmedAdminPermissions();
        }

        return static::defaultPermissionsForRole($this->role ?? 'user');
    }

    /**
     * Periksa apakah user berwenang mengakses fitur tertentu.
     * Superadmin selalu memiliki akses penuh (true).
     * Tamu (Guest) dapat mengakses semua menu lihat, diblokir dari aksi mutasi/download.
     * Akun selain superadmin diperiksa melalui checklist permissions (atau fallback ke default role).
     */
    public function canAccessFeature(string $feature): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->isGuest()) {
            $blockedForGuest = [
                'predictions_assign',
                'predictions_download',
                'broadcasts_create',
                'monitoring_sales_export',
                'workspace_format_keep_delete',
            ];

            return ! in_array($feature, $blockedForGuest, true);
        }

        if ($this->permissions !== null && is_array($this->permissions)) {
            if (in_array($feature, $this->permissions, true)) {
                return true;
            }

            if ($feature === 'monitoring_sales'
                && $this->isSosmedAdminAccount()
                && in_array('guidance', $this->permissions, true)
                && Setting::get("sosmed_monitoring_optout:{$this->id}") !== '1'
            ) {
                return true;
            }

            return false;
        }

        // Fallback izin bawaan jika permissions belum diatur secara eksplisit (selaras dengan defaultPermissions)
        $features = static::availableFeatures();
        if (isset($features[$feature])) {
            return in_array($feature, $this->defaultPermissions(), true);
        }

        return false;
    }

    /**
     * Dapatkan daftar key fitur aktif untuk akun ini.
     *
     * @return array<string>
     */
    public function getEffectivePermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return array_keys(static::availableFeatures());
        }

        if ($this->permissions !== null && is_array($this->permissions)) {
            $perms = $this->permissions;
            if ($this->isSosmedAdminAccount()
                && in_array('guidance', $perms, true)
                && ! in_array('monitoring_sales', $perms, true)
                && Setting::get("sosmed_monitoring_optout:{$this->id}") !== '1'
            ) {
                $perms[] = 'monitoring_sales';
            }

            return $perms;
        }

        return $this->defaultPermissions();
    }

    /**
     * Cek apakah akun masih wajib membuat password rahasia saat login pertama (First Login).
     */
    public function isFirstLoginPending(): bool
    {
        return Setting::get("first_login_pending:{$this->id}") === '1';
    }

    /**
     * Atur status First Login (wajib buat password baru saat login pertama).
     */
    public function setFirstLoginPending(bool $pending): void
    {
        if ($pending) {
            Setting::set("first_login_pending:{$this->id}", '1');
        } else {
            Setting::forget("first_login_pending:{$this->id}");
        }
    }

    /**
     * Cari akun berdasarkan Email, Username, atau Kode Admin Sosmed.
     */
    public static function findForLoginIdentifier(string $loginInput): ?self
    {
        $trimmed = trim($loginInput);
        if ($trimmed === '') {
            return null;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return static::where('email', strtolower($trimmed))->first();
        }

        $lowerLogin = strtolower($trimmed);
        $compactLogin = preg_replace('/\s+/', '', $lowerLogin) ?? $lowerLogin;
        $normSosmed = static::normalizeKodeSosmed($trimmed);

        return static::query()
            ->where(function ($q) use ($lowerLogin, $compactLogin, $normSosmed): void {
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'username')) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(username, ""))) = ?', [$lowerLogin])
                        ->orWhereRaw('REPLACE(LOWER(TRIM(COALESCE(username, ""))), " ", "") = ?', [$compactLogin]);
                }
                if ($normSosmed !== '' && \Illuminate\Support\Facades\Schema::hasColumn('users', 'kode_sosmed_norm')) {
                    $q->orWhere(function ($sub) use ($normSosmed): void {
                        $sub->where('kode_sosmed_norm', $normSosmed)
                            ->whereIn('role', ['admin', 'user']);
                    });
                }
            })
            ->first();
    }

    /**
     * Rute pertama yang dapat diakses oleh user ini saat redirect setelah login.
     */
    public function getFirstAccessibleRoute(): string
    {
        if ($this->canAccessFeature('dashboard')) {
            return route('dashboard');
        }

        if ($this->canAccessFeature('predictions')) {
            return route('predictions.index');
        }

        if ($this->canAccessFeature('workspace_dashboard') || $this->canAccessFeature('workspace_matrix') || $this->canAccessFeature('workspace_format_keep') || $this->canAccessFeature('workspace_marketplace')) {
            return route('workspace-sosmed.index');
        }

        if ($this->canAccessFeature('leads')) {
            return route('leads.index');
        }

        if ($this->canAccessFeature('crm')) {
            return route('crm.index');
        }

        if ($this->canAccessFeature('broadcasts')) {
            return route('broadcasts.index');
        }

        if ($this->canAccessFeature('guidance')) {
            return route('guidance.index');
        }

        return route('profile.edit');
    }
}
