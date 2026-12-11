<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sosmed_keeps') && ! Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
            Schema::table('sosmed_keeps', function (Blueprint $table) {
                $table->string('kode_sosmed_norm', 40)->nullable()->index()->after('kode_sosmed');
            });

            DB::table('sosmed_keeps')
                ->select(['id', 'kode_sosmed', 'remarks'])
                ->orderBy('id')
                ->chunkById(500, function ($rows): void {
                    foreach ($rows as $row) {
                        $norm = User::normalizeKodeSosmed($row->kode_sosmed ?: $row->remarks);
                        if ($norm !== '') {
                            DB::table('sosmed_keeps')
                                ->where('id', $row->id)
                                ->update(['kode_sosmed_norm' => $norm]);
                        }
                    }
                });
        }

        if (Schema::hasTable('repeat_order_predictions')) {
            Schema::table('repeat_order_predictions', function (Blueprint $table) {
                if (! Schema::hasColumn('repeat_order_predictions', 'kode_sosmed')) {
                    $table->string('kode_sosmed', 80)->nullable()->after('cabang');
                }
                if (! Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm')) {
                    $table->string('kode_sosmed_norm', 40)->nullable()->index()->after('kode_sosmed');
                }
            });

            try {
                app(\App\Services\RepeatOrderPredictor::class)->backfillSosmedCodes();
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sosmed_keeps') && Schema::hasColumn('sosmed_keeps', 'kode_sosmed_norm')) {
            Schema::table('sosmed_keeps', function (Blueprint $table) {
                $table->dropIndex(['kode_sosmed_norm']);
                $table->dropColumn('kode_sosmed_norm');
            });
        }

        if (Schema::hasTable('repeat_order_predictions')) {
            Schema::table('repeat_order_predictions', function (Blueprint $table) {
                if (Schema::hasColumn('repeat_order_predictions', 'kode_sosmed_norm')) {
                    $table->dropIndex(['kode_sosmed_norm']);
                    $table->dropColumn('kode_sosmed_norm');
                }
                if (Schema::hasColumn('repeat_order_predictions', 'kode_sosmed')) {
                    $table->dropColumn('kode_sosmed');
                }
            });
        }
    }
};
