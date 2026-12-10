@if(isset($pausedBatches) && $pausedBatches->isNotEmpty())
<div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 shadow-2xs">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-3">
            <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white shadow-xs">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25v13.5m-7.5-13.5v13.5"/>
                </svg>
            </div>
            <div>
                <p class="text-xs font-black text-amber-950">Broadcast Dijeda — Siap Dilanjutkan Kapan Saja</p>
                <p class="mt-0.5 text-[11px] text-amber-800">Anda memiliki {{ $pausedBatches->count() }} batch broadcast yang terjeda. Sisa penerima belum terkirim masih tersimpan aman.</p>
            </div>
        </div>
        <a href="{{ route('broadcasts.index', ['status' => 'paused']) }}" class="text-[11px] font-bold text-amber-800 hover:text-amber-950 underline shrink-0">Lihat di Laporan Broadcast &rarr;</a>
    </div>

    <div class="mt-3 divide-y divide-amber-200/70 rounded-xl border border-amber-200/80 bg-white/90">
        @foreach($pausedBatches as $pausedBatch)
            @php
                $processedCount = (int) $pausedBatch->total_sent + (int) $pausedBatch->total_failed;
                $remainingCount = max(0, (int) $pausedBatch->total_recipients - $processedCount);
                $canResume = !empty($pausedBatch->target_prediction_ids) && $remainingCount > 0;
            @endphp
            <div class="flex flex-col gap-2 px-3.5 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-bold text-slate-900 uppercase truncate">{{ $pausedBatch->title }}</span>
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                            {{ $pausedBatch->total_sent }}/{{ $pausedBatch->total_recipients }} terkirim &middot; Sisa {{ $remainingCount }}
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5 truncate">{{ Str::limit($pausedBatch->message, 90) }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if($canResume)
                        <button type="button" onclick="resumeBroadcastBatch({{ $pausedBatch->id }})" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-emerald-500 transition">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z"/></svg>
                            Lanjutkan
                        </button>
                    @endif
                    <a href="{{ route('broadcasts.batches.show', $pausedBatch) }}" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Detail</a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif
