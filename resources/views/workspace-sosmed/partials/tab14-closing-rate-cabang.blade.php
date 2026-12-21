<section id="tabContent14" class="tab-content mb-16 {{ (int) ($activeTab ?? 1) === 14 ? 'active' : '' }}">
    <div class="w-full space-y-5">
        <!-- 1. Header -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-purple-500/10 px-2.5 py-0.5 text-xs font-bold text-purple-700">
                        <span class="size-2 rounded-full bg-purple-500"></span>
                        Closing Rate Cabang
                    </span>
                    <span class="text-xs text-slate-400">&bull;</span>
                    <span class="text-xs font-medium text-slate-500">Peringkat Konversi WIN Format Keep Reguler (Non-Marketplace)</span>
                </div>
                <h1 class="mt-1 text-2xl font-black text-slate-900 tracking-tight">Top Performance Closing Rate Cabang</h1>
                <p class="mt-0.5 text-xs text-slate-500">Urutan peringkat murni berdasarkan persentase Closing Rate tertinggi (Status WIN / Report AR valid), dilanjutkan jumlah Closing WIN terbanyak. Cabang ONLINE dipisah ke Dashboard Marketplace.</p>
            </div>

            <!-- Quick Action Buttons -->
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50 hover:text-slate-900 transition cursor-pointer" onclick="switchTab(4)" title="Lihat Data Detail di Format Keep">
                    <svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                    <span>Buka Format Keep</span>
                </button>
                @if (auth()->check() && auth()->user()->canAccessFeature('workspace_ola_cabang'))
                <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50 hover:text-slate-900 transition cursor-pointer" onclick="switchTab(10)" title="Lihat Dashboard OLA / SLA Cabang">
                    <span>🏆 Dashboard OLA</span>
                </button>
                @endif
                <button type="button" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-brand-700 transition cursor-pointer" onclick="refreshTab14Data()" title="Muat ulang data Closing Rate cabang">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span>Refresh Data</span>
                </button>
            </div>
        </div>

        <!-- 2. Filter Bar -->
        <div class="dcms-card p-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-500 whitespace-nowrap">Periode:</span>
                        <select id="tab14FilterPeriode" class="dcms-input py-2 text-xs font-bold text-slate-700 w-44" onchange="this.dataset.userPicked='1'; renderTab14ClosingRateDashboard()">
                            <option value="ALL" selected>Semua Periode</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-500 whitespace-nowrap">Cabang:</span>
                        <select id="tab14FilterCabang" class="dcms-input py-2 text-xs font-bold text-slate-700 w-48" onchange="renderTab14ClosingRateDashboard()">
                            <option value="ALL">Semua Cabang Toko</option>
                        </select>
                    </div>

                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold text-slate-600">
                        <button type="button" id="tab14BtnScopePeriod" class="rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer" onclick="setTab14Scope('PERIOD')">
                            🗓️ Sepanjang Periode
                        </button>
                        <button type="button" id="tab14BtnScopeToday" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer" onclick="setTab14Scope('TODAY')">
                            ⚡ Hari Ini Saja (Realtime)
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2 text-xs text-slate-500">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-purple-50 border border-purple-200/80 px-2.5 py-1 font-semibold text-purple-700">
                        <span class="size-1.5 rounded-full bg-purple-500 animate-pulse"></span>
                        <span>Ranking: Closing Rate % Tertinggi &rarr; Closing WIN</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- 3. Banner KPI Status: Total Keep, Unassign, On Progress, Need to Check, Closing WIN, Lose, Closing Rate -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
            <div class="dcms-card p-3.5 border-l-4 border-l-brand-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('ALL'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Keep</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-slate-900" id="tab14KpiTotalKeep">0</div>
                    <span class="inline-flex items-center rounded-md bg-brand-50 border border-brand-200 px-1.5 py-0.5 text-[11px] font-bold text-brand-700" id="tab14KpiTotalRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Keep toko reguler</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-amber-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('UNASSIGN'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Unassign</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-amber-700" id="tab14KpiUnassign">0</div>
                    <span class="inline-flex items-center rounded-md bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[11px] font-bold text-amber-700" id="tab14KpiUnassignRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-amber-600 font-semibold">Belum di-claim FU</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-sky-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('ON PROGRESS'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-sky-800">On Progress</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-sky-600" id="tab14KpiProgress">0</div>
                    <span class="inline-flex items-center rounded-md bg-sky-50 border border-sky-200 px-1.5 py-0.5 text-[11px] font-bold text-sky-700" id="tab14KpiProgressRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Sedang diproses</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-orange-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('NEED TO CHECK'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-orange-700">Need to Check</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-orange-600" id="tab14KpiNeedToCheck">0</div>
                    <span class="inline-flex items-center rounded-md bg-orange-50 border border-orange-200 px-1.5 py-0.5 text-[11px] font-bold text-orange-700" id="tab14KpiNeedToCheckRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Perlu kroscek</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-emerald-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('WIN'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Closing WIN</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-emerald-700" id="tab14KpiWin">0</div>
                    <span class="inline-flex items-center rounded-md bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700" id="tab14KpiWinRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Closing sukses</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-rose-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('LOSE'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-rose-800">Lose / Cancel</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-rose-600" id="tab14KpiLose">0</div>
                    <span class="inline-flex items-center rounded-md bg-rose-50 border border-rose-200 px-1.5 py-0.5 text-[11px] font-bold text-rose-700" id="tab14KpiLoseRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Batal / no respon</div>
            </div>

            <div class="dcms-card p-3.5 border-l-4 border-l-purple-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('WIN'), 200);">
                <span class="text-[11px] font-bold uppercase tracking-wider text-purple-800">Closing Rate</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-purple-700" id="tab14KpiClosingRate">0.00%</div>
                    <span class="inline-flex items-center rounded-md bg-purple-50 border border-purple-200 px-1.5 py-0.5 text-[11px] font-bold text-purple-700" id="tab14KpiClosingRateFraction">0/0</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Rasio WIN</div>
            </div>
        </div>

        <!-- 3.5. Highlight Cards Top Closing Rate -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="dcms-card p-4 border-l-4 border-l-amber-500">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">🥇 Top Closing Rate #1</span>
                    <span class="text-xs font-black bg-amber-100 text-amber-800 px-2 py-0.5 rounded-lg">Rank 1</span>
                </div>
                <div class="mt-2 text-xl font-black text-slate-900 truncate" id="tab14TopBranchName">-</div>
                <div class="mt-0.5 text-[11px] text-amber-700 font-semibold" id="tab14TopBranchMeta">Closing Rate: 0.00% (0/0 Deal)</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-purple-500">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-purple-800">📈 Closing Rate Jaringan</span>
                    <div class="grid size-7 place-items-center rounded-lg bg-purple-50 text-purple-600">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941"/></svg>
                    </div>
                </div>
                <div class="mt-2 text-2xl font-black text-purple-700" id="tab14NetworkClosingRate">0.00%</div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="tab14NetworkClosingMeta">0 dari 0 keep menjadi Closing WIN</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-emerald-500">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">🏆 Closing WIN Terbanyak</span>
                    <span class="text-xs font-bold bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-lg">Volume</span>
                </div>
                <div class="mt-2 text-xl font-black text-slate-900 truncate" id="tab14TopWinBranchName">-</div>
                <div class="mt-0.5 text-[11px] text-emerald-700 font-semibold" id="tab14TopWinBranchMeta">0 Deal (Closing Rate 0.00%)</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-indigo-500">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-800">👤 Top PIC Closing Rate</span>
                    <span class="text-xs font-bold bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-lg">PIC #1</span>
                </div>
                <div class="mt-2 text-xl font-black text-slate-900 truncate" id="tab14TopPicName">-</div>
                <div class="mt-0.5 text-[11px] text-indigo-700 font-semibold" id="tab14TopPicMeta">Closing Rate: 0.00% (0/0 Deal)</div>
            </div>
        </div>

        <!-- 4. CHARTS -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Bar Chart Closing Rate Cabang -->
            <div class="lg:col-span-2 dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-base">📊</span>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight">Perbandingan Closing Rate (%) per Cabang Toko</h3>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">Diurutkan dari persentase Closing Rate tertinggi ke terendah dibandingkan rata-rata jaringan</p>
                    </div>
                    <div class="flex items-center gap-3 text-xs">
                        <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                            <span class="size-3 rounded-xs bg-[#7c3aed]"></span>
                            <span>Closing Rate (%)</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                            <span class="w-4 border-t-2 border-dashed border-emerald-600"></span>
                            <span>Rata-rata Jaringan</span>
                        </span>
                    </div>
                </div>
                <div class="relative w-full" style="height: 340px;">
                    <canvas id="tab14ClosingRateChartCanvas"></canvas>
                </div>
            </div>

            <!-- Donut Chart Komposisi -->
            <div class="dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="text-base">🍩</span>
                            <div>
                                <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight">Komposisi Format Keep</h3>
                                <p class="text-xs text-slate-500 mt-0.5" id="tab14DonutSubTitle">Distribusi status keep cabang reguler</p>
                            </div>
                        </div>
                        <span id="tab14DonutBranchBadge" class="hidden text-[10px] font-bold px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200"></span>
                    </div>

                    <div class="relative w-full flex items-center justify-center my-2" style="height: 220px;">
                        <canvas id="tab14DonutChartCanvas"></canvas>
                        <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                            <span class="text-3xl font-black text-slate-900 leading-none tracking-tight" id="tab14DonutCenterTotal">0</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mt-1">Total Keep</span>
                        </div>
                    </div>
                </div>

                <div class="space-y-2 pt-3 border-t border-slate-100 text-xs">
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-amber-500"></span><span class="font-medium">Unassign (Belum Claim)</span></div>
                        <span class="font-bold text-amber-700" id="tab14DonutStatUnassign">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-sky-500"></span><span class="font-medium">Di Follow Up (Progress)</span></div>
                        <span class="font-bold text-sky-700" id="tab14DonutStatProgress">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-emerald-500"></span><span class="font-medium">Closing WIN</span></div>
                        <span class="font-bold text-emerald-700" id="tab14DonutStatWin">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-rose-500"></span><span class="font-medium">Lose / Cancel</span></div>
                        <span class="font-bold text-rose-600" id="tab14DonutStatLose">0</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. LEADERBOARD MATRIX TABLE: Switcher Per Cabang vs Per PIC -->
        <div class="dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-2 border-b border-slate-100">
                <div>
                    <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight" id="tab14LeaderboardTitle">🏆 Peringkat Closing Rate Cabang Toko</h3>
                    <p class="text-xs text-slate-500" id="tab14LeaderboardSubtitle">Urutan peringkat murni berdasarkan Closing Rate tertinggi &rarr; Closing WIN terbanyak</p>
                </div>

                <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold text-slate-600">
                    <button type="button" id="tab14BtnViewBranch" class="rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer" onclick="setTab14LeaderboardView('BRANCH')">
                        🏢 Peringkat Cabang
                    </button>
                    <button type="button" id="tab14BtnViewPic" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer" onclick="setTab14LeaderboardView('PIC')">
                        👤 Closing Rate per PIC Cabang
                    </button>
                </div>
            </div>

            <!-- TABEL 1: CABANG -->
            <div id="tab14BranchTableWrapper" class="overflow-x-auto rounded-xl border border-slate-200/80">
                <table class="w-full min-w-[850px] text-left text-xs">
                    <thead class="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center" style="width: 8%;">Rank</th>
                            <th class="px-4 py-3 text-left" style="width: 22%;">Cabang Toko</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Total Keep</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Closing WIN</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">On Progress</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Lose / Cancel</th>
                            <th class="px-3 py-3 text-center" style="width: 9%;">Unassign</th>
                            <th class="px-4 py-3 text-left" style="width: 18%;">Closing Rate</th>
                            <th class="px-3 py-3 text-center" style="width: 8%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tab14LeaderboardBody" class="divide-y divide-slate-100">
                        <tr><td colspan="9" class="px-4 py-8 text-center text-xs text-slate-400">Memuat data peringkat Closing Rate cabang...</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- TABEL 2: PIC CABANG -->
            <div id="tab14PicTableWrapper" class="overflow-x-auto rounded-xl border border-slate-200/80 hidden">
                <table class="w-full min-w-[880px] text-left text-xs">
                    <thead class="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center" style="width: 7%;">Rank</th>
                            <th class="px-4 py-3 text-left" style="width: 24%;">PIC Sales (Follow Up)</th>
                            <th class="px-3 py-3 text-center" style="width: 13%;">Cabang Toko</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Total Keep</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Closing WIN</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">On Progress</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Lose / Cancel</th>
                            <th class="px-4 py-3 text-left" style="width: 16%;">Closing Rate</th>
                            <th class="px-3 py-3 text-center" style="width: 8%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tab14LeaderboardPicBody" class="divide-y divide-slate-100">
                        <tr><td colspan="9" class="px-4 py-8 text-center text-xs text-slate-400">Memuat data Closing Rate PIC sales...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
