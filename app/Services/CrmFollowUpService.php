<?php

namespace App\Services;

use App\Models\BroadcastReport;
use App\Models\CrmFollowUp;
use App\Models\RepeatOrderPrediction;
use App\Models\SosmedKeep;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CrmFollowUpService
{
    /**
     * Catat atau perbarui tiket CRM dari pengiriman broadcast yang berhasil terkirim.
     */
    public function recordFromBroadcastReport(
        BroadcastReport $report,
        ?string $senderDisplay = null,
        ?string $campaignTitle = null
    ): ?CrmFollowUp {
        if (! Schema::hasTable('crm_follow_ups')) {
            return null;
        }

        if (! in_array($report->status, ['sent', 'delivered', 'read'], true)) {
            return null;
        }

        $report->loadMissing(['prediction', 'batch', 'user']);
        $prediction = $report->prediction;
        $batch = $report->batch;

        $resolvedSender = trim((string) $senderDisplay);
        if ($resolvedSender === '') {
            $resolvedSender = $report->resolveSenderInfo()['display'];
        }

        $resolvedCampaign = trim((string) $campaignTitle);
        if ($resolvedCampaign === '') {
            $resolvedCampaign = trim((string) ($batch?->title ?: 'Broadcast WhatsApp'));
        }

        $kodeInfo = $this->resolveKodeSosmedForReport($report, $prediction);
        $cleanPhone = $this->normalizePhone((string) $report->phone_number);
        $itemName = trim((string) ($prediction?->dscription ?: $prediction?->item_code ?: '-'));
        $customerName = trim((string) ($prediction?->customer_vendor_name ?: 'Pelanggan'));

        $existing = CrmFollowUp::where('broadcast_report_id', $report->id)->first();
        if ($existing) {
            $updates = [];
            if ($existing->kode_sosmed_norm === null || $existing->kode_sosmed_norm === '') {
                if ($kodeInfo['norm'] !== '') {
                    $updates['kode_sosmed'] = $kodeInfo['raw'];
                    $updates['kode_sosmed_norm'] = $kodeInfo['norm'];
                }
            }
            if ($resolvedSender !== '' && $existing->sender_display === null) {
                $updates['sender_display'] = $resolvedSender;
            }
            if (! empty($updates)) {
                $existing->update($updates);
            }

            return $existing;
        }

        return CrmFollowUp::create([
            'broadcast_report_id' => $report->id,
            'broadcast_batch_id' => $report->broadcast_batch_id,
            'repeat_order_prediction_id' => $report->repeat_order_prediction_id,
            'user_id' => $report->user_id,
            'kode_sosmed' => $kodeInfo['raw'] !== '' ? $kodeInfo['raw'] : null,
            'kode_sosmed_norm' => $kodeInfo['norm'] !== '' ? $kodeInfo['norm'] : null,
            'customer_code' => $report->customer_vendor_code ?: $prediction?->customer_vendor_code,
            'customer_name' => Str::limit($customerName, 150, ''),
            'phone_number' => $cleanPhone !== '' ? $cleanPhone : (string) $report->phone_number,
            'cabang' => $prediction?->cabang ?: $this->resolveCabangFromPhone($cleanPhone),
            'item_name' => Str::limit($itemName, 255, ''),
            'campaign_title' => Str::limit($resolvedCampaign, 180, ''),
            'sender_display' => Str::limit($resolvedSender, 120, ''),
            'broadcast_message' => $report->message,
            'broadcasted_at' => $report->sent_at ?? $report->created_at ?? now(),
            'broadcast_delivery_status' => $report->delivery_status ?: 'sent',
            'broadcast_read_at' => $report->read_at,
            'status' => 'NEW',
        ]);
    }

    /**
     * Perbarui status delivery/read broadcast (sent -> delivered -> read) dari event ACK Baileys/WAHA
     * ke BroadcastReport & tiket CRM Follow-Up terkait secara monotonik (tidak pernah turun status).
     *
     * @return array{reports_updated: int, crm_updated: int}
     */
    public function recordBroadcastStatusUpdate(string $messageId, string $deliveryStatus, ?string $rawPhone = null): array
    {
        $normStatus = strtolower(trim($deliveryStatus));
        $rankMap = ['sent' => 1, 'delivered' => 2, 'read' => 3];
        if (! isset($rankMap[$normStatus])) {
            return ['reports_updated' => 0, 'crm_updated' => 0];
        }

        $incomingRank = $rankMap[$normStatus];
        $now = now();
        $reportsUpdated = 0;
        $crmUpdated = 0;
        $matchedReportIds = [];

        if (Schema::hasTable('broadcast_reports') && Schema::hasColumn('broadcast_reports', 'delivery_status')) {
            $reports = collect();
            $cleanMsgId = trim($messageId);
            if ($cleanMsgId !== '' && Schema::hasColumn('broadcast_reports', 'external_message_id')) {
                $reports = BroadcastReport::query()
                    ->where('external_message_id', $cleanMsgId)
                    ->where('status', 'sent')
                    ->get();
            }

            if ($reports->isEmpty() && $rawPhone) {
                $digits = preg_replace('/\D/', '', $rawPhone) ?? '';
                if (strlen($digits) >= 9) {
                    $last9 = substr($digits, -9);
                    $latestReport = BroadcastReport::query()
                        ->where('status', 'sent')
                        ->where(function ($q) use ($digits, $last9): void {
                            $q->where('phone_number', $digits)
                                ->orWhere('phone_number', 'like', '%' . $last9);
                        })
                        ->where('created_at', '>=', now()->subHours(72))
                        ->latest('id')
                        ->first();
                    if ($latestReport) {
                        $reports = collect([$latestReport]);
                    }
                }
            }

            foreach ($reports as $report) {
                $matchedReportIds[] = $report->id;
                $currentStatus = strtolower(trim((string) ($report->delivery_status ?? 'sent')));
                $currentRank = $rankMap[$currentStatus] ?? 0;

                if ($incomingRank <= $currentRank) {
                    continue;
                }

                $updates = ['delivery_status' => $normStatus];
                if (($normStatus === 'delivered' || $normStatus === 'read') && $report->delivered_at === null) {
                    $updates['delivered_at'] = $now;
                }
                if ($normStatus === 'read' && $report->read_at === null) {
                    $updates['read_at'] = $now;
                }

                $report->update($updates);
                $reportsUpdated++;
            }
        }

        if (Schema::hasTable('crm_follow_ups') && Schema::hasColumn('crm_follow_ups', 'broadcast_delivery_status')) {
            $tickets = collect();
            if (! empty($matchedReportIds)) {
                $tickets = CrmFollowUp::query()
                    ->whereIn('broadcast_report_id', $matchedReportIds)
                    ->get();
            } elseif ($rawPhone) {
                $digits = preg_replace('/\D/', '', $rawPhone) ?? '';
                if (strlen($digits) >= 9) {
                    $last9 = substr($digits, -9);
                    $latestTicket = CrmFollowUp::query()
                        ->where(function ($q) use ($digits, $last9): void {
                            $q->where('phone_number', $digits)
                                ->orWhere('phone_number', 'like', '%' . $last9);
                        })
                        ->where('created_at', '>=', now()->subHours(72))
                        ->latest('id')
                        ->first();
                    if ($latestTicket) {
                        $tickets = collect([$latestTicket]);
                    }
                }
            }

            foreach ($tickets as $ticket) {
                $currentStatus = strtolower(trim((string) ($ticket->broadcast_delivery_status ?? 'sent')));
                $currentRank = $rankMap[$currentStatus] ?? 0;
                $ticketUpdates = [];

                if ($incomingRank > $currentRank) {
                    $ticketUpdates['broadcast_delivery_status'] = $normStatus;
                }
                if ($normStatus === 'read' && $ticket->broadcast_read_at === null) {
                    $ticketUpdates['broadcast_read_at'] = $now;
                }

                if (! empty($ticketUpdates)) {
                    $ticket->update($ticketUpdates);
                    $crmUpdated++;
                }
            }
        }

        return [
            'reports_updated' => $reportsUpdated,
            'crm_updated' => $crmUpdated,
        ];
    }

    /**
     * Tandai tiket CRM aktif ketika customer membalas pesan WhatsApp (Auto-Detect Balasan -> RESPONDED).
     */
    public function markCustomerReplied(string $rawPhone, string $snippet = ''): int
    {
        if (! Schema::hasTable('crm_follow_ups')) {
            return 0;
        }

        $digits = preg_replace('/\D/', '', $rawPhone) ?? '';
        if (strlen($digits) < 9) {
            return 0;
        }

        $last9 = substr($digits, -9);
        $cleanSnippet = trim((string) preg_replace('/\s+/', ' ', $snippet));
        if ($cleanSnippet === '') {
            return 0;
        }
        $limitedSnippet = Str::limit($cleanSnippet, 250);

        $tickets = CrmFollowUp::query()
            ->where(function ($q) use ($digits, $last9): void {
                $q->where('phone_number', $digits)
                    ->orWhere('phone_number', 'like', '%' . $last9);
            })
            ->whereNotIn('status', ['WIN', 'LOSE'])
            ->get();

        $hasCrmReadCol = Schema::hasColumn('crm_follow_ups', 'broadcast_delivery_status');
        $hasReportReadCol = Schema::hasTable('broadcast_reports') && Schema::hasColumn('broadcast_reports', 'delivery_status');
        $now = now();

        $updated = 0;
        foreach ($tickets as $ticket) {
            $payload = [
                'last_reply_at' => $now,
                'last_reply_snippet' => $limitedSnippet,
            ];
            if (strtoupper((string) $ticket->status) === 'NEW') {
                $payload['status'] = 'RESPONDED';
            }
            if ($hasCrmReadCol) {
                $payload['broadcast_delivery_status'] = 'read';
                if ($ticket->broadcast_read_at === null) {
                    $payload['broadcast_read_at'] = $now;
                }
            }

            $ticket->update($payload);

            if ($hasReportReadCol && $ticket->broadcast_report_id) {
                BroadcastReport::query()
                    ->where('id', $ticket->broadcast_report_id)
                    ->where('status', 'sent')
                    ->whereIn('delivery_status', ['sent', 'delivered'])
                    ->update([
                        'delivery_status' => 'read',
                        'delivered_at' => DB::raw('COALESCE(delivered_at, CURRENT_TIMESTAMP)'),
                        'read_at' => DB::raw('COALESCE(read_at, CURRENT_TIMESTAMP)'),
                    ]);
            }

            $updated++;
        }

        return $updated;
    }

    /**
     * Backfill riwayat pengiriman BroadcastReport berstatus terkirim yang belum masuk ke CRM.
     *
     * @return array{imported: int, total_checked: int}
     */
    public function syncBackfillFromSentReports(User $actor): array
    {
        if (! Schema::hasTable('crm_follow_ups') || ! Schema::hasTable('broadcast_reports')) {
            return ['imported' => 0, 'total_checked' => 0];
        }

        $query = BroadcastReport::query()
            ->with(['prediction', 'batch', 'user'])
            ->whereIn('status', ['sent', 'delivered', 'read'])
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('crm_follow_ups')
                    ->whereColumn('crm_follow_ups.broadcast_report_id', 'broadcast_reports.id');
            })
            ->latest('id')
            ->limit(1500);

        if (! $actor->canViewAllCrm()) {
            $actorNorm = User::normalizeKodeSosmed($actor->kode_sosmed_norm ?: $actor->kode_sosmed);
            if ($actorNorm !== '') {
                $query->where(function ($q) use ($actor, $actorNorm): void {
                    $q->where('user_id', $actor->id)
                        ->orWhereHas('user', function ($uq) use ($actorNorm): void {
                            $uq->where('kode_sosmed_norm', $actorNorm);
                        });
                });
            } else {
                $query->where('user_id', $actor->id);
            }
        }

        $reports = $query->get();
        $imported = 0;

        foreach ($reports as $report) {
            if ($this->recordFromBroadcastReport($report) !== null) {
                $imported++;
            }
        }

        return [
            'imported' => $imported,
            'total_checked' => $reports->count(),
        ];
    }

    /**
     * Tentukan kode admin sosmed untuk tiket CRM berdasarkan pengirim dan histori keep customer.
     *
     * @return array{raw: string, norm: string}
     */
    private function resolveKodeSosmedForReport(BroadcastReport $report, ?RepeatOrderPrediction $prediction): array
    {
        $senderRaw = trim((string) ($report->user?->kode_sosmed ?? ''));
        $senderNorm = User::normalizeKodeSosmed($report->user?->kode_sosmed_norm ?: $senderRaw);
        if ($senderNorm !== '') {
            return [
                'raw' => $senderRaw !== '' ? $senderRaw : $senderNorm,
                'norm' => $senderNorm,
            ];
        }

        $digits = preg_replace('/\D/', '', (string) $report->phone_number) ?? '';
        if (strlen($digits) >= 9 && Schema::hasTable('sosmed_keeps')) {
            $last9 = substr($digits, -9);
            $keep = SosmedKeep::query()
                ->where(function ($q) use ($digits, $last9): void {
                    $q->where('nomor_wa', $digits)
                        ->orWhere('nomor_wa', 'like', '%' . $last9);
                })
                ->where(function ($q): void {
                    $q->whereNotNull('kode_sosmed')
                        ->orWhereNotNull('remarks');
                })
                ->latest('id')
                ->first(['kode_sosmed', 'remarks']);

            if ($keep) {
                $raw = trim((string) ($keep->kode_sosmed ?: $keep->remarks ?: ''));
                $norm = User::normalizeKodeSosmed($raw);
                if ($norm !== '') {
                    return ['raw' => $raw, 'norm' => $norm];
                }
            }
        }

        return ['raw' => '', 'norm' => ''];
    }

    private function resolveCabangFromPhone(string $cleanPhone): ?string
    {
        if (strlen($cleanPhone) < 9 || ! Schema::hasTable('sosmed_keeps')) {
            return null;
        }

        $last9 = substr($cleanPhone, -9);
        $keep = SosmedKeep::query()
            ->where(function ($q) use ($cleanPhone, $last9): void {
                $q->where('nomor_wa', $cleanPhone)->orWhere('nomor_wa', 'like', '%' . $last9);
            })
            ->whereNotNull('cabang')
            ->where('cabang', '!=', '')
            ->latest('id')
            ->first(['cabang']);

        return $keep?->cabang ?: null;
    }

    private function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8') && strlen($digits) >= 8 && strlen($digits) <= 13) {
            return '62' . $digits;
        }

        return $digits;
    }
}
