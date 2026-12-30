<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SosmedDefaultAccountsSeeder extends Seeder
{
    /**
     * Daftar nomor Admin Sosmed default aktif.
     *
     * @var array<int, int>
     */
    public const DEFAULT_NUMBERS = [5, 15, 17, 18, 22, 23, 24];

    public const DEFAULT_PASSWORD = 'admin123';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        self::seedAccounts(self::DEFAULT_PASSWORD, self::DEFAULT_NUMBERS, true, false);
    }

    /**
     * Buat akun Admin Sosmed secara idempoten berdasarkan daftar nomor Sales ID.
     *
     * @param  array<int, int>  $numbers
     * @return array{created: int, skipped: int, accounts: array<int, array{kode_sosmed: string, username: string, email: string}>}
     */
    public static function seedAccounts(
        string $defaultPassword = self::DEFAULT_PASSWORD,
        array $numbers = self::DEFAULT_NUMBERS,
        bool $markFirstLogin = false,
        bool $markExistingForFirstLogin = false
    ): array {
        $passwordHash = Hash::make($defaultPassword);
        $defaultPerms = User::defaultSosmedAdminPermissions();
        $hasUsername = Schema::hasColumn('users', 'username');
        $hasKode = Schema::hasColumn('users', 'kode_sosmed');
        $hasKodeNorm = Schema::hasColumn('users', 'kode_sosmed_norm');
        $hasPerms = Schema::hasColumn('users', 'permissions');

        $created = 0;
        $skipped = 0;
        $accounts = [];

        foreach ($numbers as $num) {
            $num = (int) $num;
            if ($num <= 0) {
                continue;
            }

            $kodeNorm = "SOSMED {$num}";
            $username = "sosmed {$num}";
            $email = "sosmed{$num}@dcms.local";

            $existing = User::query()
                ->where(function ($q) use ($username, $email, $kodeNorm, $hasUsername, $hasKodeNorm): void {
                    $q->where('email', $email);
                    if ($hasUsername) {
                        $q->orWhereRaw('LOWER(TRIM(COALESCE(username, ""))) = ?', [$username]);
                    }
                    if ($hasKodeNorm) {
                        $q->orWhere(function ($sub) use ($kodeNorm): void {
                            $sub->where('kode_sosmed_norm', $kodeNorm)->where('role', 'admin');
                        });
                    }
                })
                ->first();

            $accounts[] = [
                'kode_sosmed' => $kodeNorm,
                'username' => $username,
                'email' => $email,
            ];

            if ($existing) {
                if ($markExistingForFirstLogin) {
                    $existing->setFirstLoginPending(true);
                }
                $skipped++;
                continue;
            }

            $payload = [
                'name' => "Admin {$kodeNorm}",
                'email' => $email,
                'password' => $passwordHash,
                'role' => 'admin',
            ];
            if ($hasUsername) {
                $payload['username'] = $username;
            }
            if ($hasKode) {
                $payload['kode_sosmed'] = $kodeNorm;
            }
            if ($hasKodeNorm) {
                $payload['kode_sosmed_norm'] = $kodeNorm;
            }
            if ($hasPerms) {
                $payload['permissions'] = $defaultPerms;
            }

            $newUser = User::create($payload);
            if ($markFirstLogin) {
                $newUser->setFirstLoginPending(true);
            }
            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'accounts' => $accounts,
        ];
    }
}
