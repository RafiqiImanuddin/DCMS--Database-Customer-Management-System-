<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SosmedKeep extends Model
{
    use HasFactory;

    protected $table = 'sosmed_keeps';

    protected $guarded = ['id'];

    /** @var array<int, string> */
    public const DELETED_STATUSES = [
        'DIHAPUS GRUP',
        'HAPUS GRUP',
        'DELETED_IN_GROUP',
        'HAPUS',
    ];

    protected $casts = [
        'keep_timestamp' => 'datetime',
        'timestamp_fu' => 'datetime',
        'tanggal_input_ar' => 'datetime',
        'fu_h1_sent_at' => 'datetime',
        'omzet_ar' => 'float',
        'reaction_queue' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (SosmedKeep $keep): void {
            $keep->status = self::resolveAutoStatus(
                $keep->status,
                $keep->report_ar,
                $keep->nama_tim_follow_up,
                $keep->nomor_fu,
                $keep->nomor_follow_up
            );

            if (Schema::hasColumn($keep->getTable(), 'omzet_ar') && ! self::hasValidReportAr($keep->report_ar)) {
                $keep->omzet_ar = null;
            }

            if (Schema::hasColumn($keep->getTable(), 'timestamp_fu')) {
                $hasFu = self::hasAssignedFollowUpData(
                    $keep->nama_tim_follow_up,
                    $keep->nomor_fu,
                    $keep->nomor_follow_up
                );
                if ($hasFu && empty($keep->timestamp_fu)) {
                    $keep->timestamp_fu = now('Asia/Makassar');
                } elseif (! $hasFu) {
                    $keep->timestamp_fu = null;
                }
            }

            if (! Schema::hasColumn($keep->getTable(), 'kode_sosmed_norm')) {
                return;
            }

            $norm = User::normalizeKodeSosmed($keep->kode_sosmed ?: $keep->remarks);
            $keep->kode_sosmed_norm = $norm !== '' ? $norm : null;
        });
    }

    /**
     * Pastikan nilai Report AR benar-benar berisi nomor dokumen yang valid (bukan placeholder).
     */
    public static function hasValidReportAr(?string $reportAr): bool
    {
        $clean = trim((string) $reportAr);
        if ($clean === '') {
            return false;
        }

        return ! in_array(strtoupper($clean), ['-', '—', '--', '""', 'NULL', 'N/A', 'NA'], true);
    }

    /**
     * Otomatis selesaikan status Format Keep menjadi WIN jika Report AR valid tersedia,
     * dengan tetap menghormati status eksplisit seperti DIHAPUS GRUP, NEED TO CHECK, atau LOSE.
     */
    public static function resolveAutoStatusFromReportAr(?string $currentStatus, ?string $reportAr, bool $forceManualAr = false): string
    {
        $normStatus = strtoupper(trim((string) $currentStatus));
        $deletedStatuses = self::DELETED_STATUSES;

        if (! self::hasValidReportAr($reportAr)) {
            return $normStatus !== '' ? $normStatus : 'PENDING';
        }

        if (in_array($normStatus, $deletedStatuses, true)) {
            return $normStatus;
        }

        if (
            ! $forceManualAr &&
            (
                $normStatus === 'NEED TO CHECK' ||
                $normStatus === 'LOSE' ||
                $normStatus === 'TAKE OUT' ||
                str_contains($normStatus, 'CANCEL') ||
                str_contains($normStatus, 'BATAL')
            )
        ) {
            return $normStatus;
        }

        return 'WIN';
    }

    /**
     * Cek apakah data Tim Follow Up (nama atau nomor WA minimal 8 digit) sudah terisi valid.
     */
    public static function hasAssignedFollowUpData(?string $namaTimFu, ?string $nomorFu = null, ?string $nomorFollowUp = null): bool
    {
        $name = trim((string) $namaTimFu);
        if ($name !== '' && ! in_array(strtoupper($name), ['-', '—', '--', '""', 'NULL', 'N/A', 'NA'], true)) {
            return true;
        }

        foreach ([$nomorFu, $nomorFollowUp] as $rawPhone) {
            $digits = preg_replace('/\D/', '', (string) $rawPhone) ?: '';
            if (strlen($digits) >= 8) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cek apakah status masih berstatus menunggu / belum diproses.
     */
    public static function isPendingUnprocessedStatus(?string $status): bool
    {
        $norm = strtoupper(trim((string) $status));

        return $norm === ''
            || in_array($norm, ['PENDING', 'BELUM DIINPUT', 'BELUM DI-CLAIM', 'NEW', 'UNASSIGN'], true);
    }

    /**
     * Resolusi status otomatis terpadu:
     * - Report AR valid -> WIN (tetap hormati status final/khusus)
     * - Tim Follow Up terisi pada status PENDING/kosong -> ON PROGRESS
     */
    public static function resolveAutoStatus(
        ?string $currentStatus,
        ?string $reportAr = null,
        ?string $namaTimFu = null,
        ?string $nomorFu = null,
        ?string $nomorFollowUp = null,
        bool $forceManualAr = false
    ): string {
        $resolved = self::resolveAutoStatusFromReportAr($currentStatus, $reportAr, $forceManualAr);
        if (self::isPendingUnprocessedStatus($resolved) && self::hasAssignedFollowUpData($namaTimFu, $nomorFu, $nomorFollowUp)) {
            return 'ON PROGRESS';
        }

        return $resolved;
    }

    /**
     * Scope visibilitas data Format Keep berdasarkan role & kode admin sosmed user login.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user || $user->canViewAllOperationalData()) {
            return $query;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return $query;
        }

        if (Schema::hasColumn($this->getTable(), 'kode_sosmed_norm')) {
            return $query->where('kode_sosmed_norm', $userNorm);
        }

        return $query->whereRaw('UPPER(TRIM(COALESCE(kode_sosmed, ""))) LIKE ?', ['%' . $userNorm . '%']);
    }

    /**
     * Cek apakah akun berhak membaca/mengubah baris Format Keep ini.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->canViewAllOperationalData()) {
            return true;
        }

        $userNorm = $user->normalizedKodeSosmed();
        if ($userNorm === '') {
            return false;
        }

        $rowNorm = User::normalizeKodeSosmed($this->kode_sosmed_norm ?: ($this->kode_sosmed ?: $this->remarks));

        return $rowNorm !== '' && $rowNorm === $userNorm;
    }
}
