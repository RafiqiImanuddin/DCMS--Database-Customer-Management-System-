<section id="tabContent10" class="tab-content mb-16 {{ (int) ($activeTab ?? 1) === 10 ? 'active' : '' }}">
    <div class="w-full space-y-5">
        <!-- 1. Header: Selaras dengan Desain Modern Workspace Sosmed -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/10 px-2.5 py-0.5 text-xs font-bold text-amber-700">
                        <span class="size-2 rounded-full bg-amber-500"></span>
                        SLA / OLA Cabang
                    </span>
                    <span class="text-xs text-slate-400">&bull;</span>
                    <span class="text-xs font-medium text-slate-500">Operational Level Agreement Kecepatan Respon Tim FU</span>
                </div>
                <h1 class="mt-1 text-2xl font-black text-slate-900 tracking-tight">Top Performance OLA / SLA Cabang</h1>
                <p class="mt-0.5 text-xs text-slate-500">Monitoring real-time disiplin waktu respon claim format keep (standar respon &le; 15 menit) antar cabang toko Gadgetmart.</p>
            </div>

            <!-- Quick Action Buttons -->
            <div class="flex items-center gap-2">
                <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50 hover:text-slate-900 transition cursor-pointer" onclick="switchTab(4)" title="Lihat Data Detail di Format Keep">
                    <svg class="size-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                    <span>Buka Format Keep</span>
                </button>
                <button type="button" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-brand-700 transition cursor-pointer" onclick="refreshTab10Data()" title="Muat ulang data performa OLA cabang">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span>Refresh Data</span>
                </button>
            </div>
        </div>

        <!-- 2. Filter Bar: Periode Bulan & Cakupan Hari Ini vs Bulan Berjalan -->
        <div class="dcms-card p-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Dropdown Periode Bulan -->
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-500 whitespace-nowrap">Periode:</span>
                        <select id="tab10FilterPeriode" class="dcms-input py-2 text-xs font-bold text-slate-700 w-44" onchange="this.dataset.userPicked='1'; renderTab10OLADashboard()">
                            <option value="ALL" selected>Semua Periode</option>
                        </select>
                    </div>

                    <!-- Dropdown Filter Cabang Toko -->
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-500 whitespace-nowrap">Cabang:</span>
                        <select id="tab10FilterCabang" class="dcms-input py-2 text-xs font-bold text-slate-700 w-48" onchange="renderTab10OLADashboard()">
                            <option value="ALL">Semua Cabang Toko</option>
                        </select>
                    </div>

                    <!-- Scope Switcher: Bulan Berjalan vs Hari Ini Saja -->
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold text-slate-600">
                        <button type="button" id="tab10BtnScopePeriod" class="rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer" onclick="setTab10Scope('PERIOD')">
                            🗓️ Sepanjang Periode
                        </button>
                        <button type="button" id="tab10BtnScopeToday" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer" onclick="setTab10Scope('TODAY')">
                            ⚡ Hari Ini Saja (Realtime)
                        </button>
                    </div>
                </div>

                <!-- Live Indicator Pill & Avg FU KPI Badge -->
                <div class="flex items-center gap-2 text-xs text-slate-500 flex-wrap">
                    <span id="tab10HeaderAvgFuBadge" class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 border border-slate-200 px-2.5 py-1 font-bold text-slate-600" title="Rata-rata waktu respon Timestamp FU PIC sesuai filter aktif">
                        <span>⏱️ Avg FU: -</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 border border-emerald-200/80 px-2.5 py-1 font-semibold text-emerald-700">
                        <span class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span id="tab10LiveStatusText">Standar OLA: Maksimal 15 Menit</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- 3. Banner KPI Status: Total Keep, Unassign, On Progress, Need to Check, Closing WIN, Lose, Closing Rate -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
            <!-- Total Keep -->
            <div class="dcms-card p-3.5 border-l-4 border-l-brand-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('ALL'), 200);" title="Total format keep (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Keep</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-slate-900" id="tab10KpiTotalKeep">0</div>
                    <span class="inline-flex items-center rounded-md bg-brand-50 border border-brand-200 px-1.5 py-0.5 text-[11px] font-bold text-brand-700" id="tab10KpiTotalRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Total data transaksi</div>
            </div>

            <!-- Unassign (Belum di-claim FU) -->
            <div class="dcms-card p-3.5 border-l-4 border-l-amber-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('UNASSIGN'), 200);" title="Belum ada tim follow up / belum di-claim (Klik untuk buka Format Keep)">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Unassign</span>
                    <span class="size-2 rounded-full bg-amber-500 animate-pulse"></span>
                </div>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-amber-700" id="tab10KpiUnassign">0</div>
                    <span class="inline-flex items-center rounded-md bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[11px] font-bold text-amber-700" id="tab10KpiUnassignRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-amber-600 font-semibold">Belum di-claim FU</div>
            </div>

            <!-- On Progress -->
            <div class="dcms-card p-3.5 border-l-4 border-l-sky-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('ON PROGRESS'), 200);" title="Sedang ditindaklanjuti (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-sky-800">On Progress</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-sky-600" id="tab10KpiProgress">0</div>
                    <span class="inline-flex items-center rounded-md bg-sky-50 border border-sky-200 px-1.5 py-0.5 text-[11px] font-bold text-sky-700" id="tab10KpiProgressRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Sedang diproses</div>
            </div>

            <!-- Need to Check -->
            <div class="dcms-card p-3.5 border-l-4 border-l-orange-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('NEED TO CHECK'), 200);" title="Perlu kroscek admin (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-orange-700">Need to Check</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-orange-600" id="tab10KpiNeedToCheck">0</div>
                    <span class="inline-flex items-center rounded-md bg-orange-50 border border-orange-200 px-1.5 py-0.5 text-[11px] font-bold text-orange-700" id="tab10KpiNeedToCheckRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Perlu kroscek</div>
            </div>

            <!-- Closing WIN -->
            <div class="dcms-card p-3.5 border-l-4 border-l-emerald-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('WIN'), 200);" title="Closing deal (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">Closing WIN</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-emerald-700" id="tab10KpiWin">0</div>
                    <span class="inline-flex items-center rounded-md bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700" id="tab10KpiWinRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Closing sukses</div>
            </div>

            <!-- Lose / Cancel -->
            <div class="dcms-card p-3.5 border-l-4 border-l-rose-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('LOSE'), 200);" title="Batal / tidak respon (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-rose-800">Lose / Cancel</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-rose-600" id="tab10KpiLose">0</div>
                    <span class="inline-flex items-center rounded-md bg-rose-50 border border-rose-200 px-1.5 py-0.5 text-[11px] font-bold text-rose-700" id="tab10KpiLoseRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Batal / no respon</div>
            </div>

            <!-- Closing Rate -->
            <div class="dcms-card p-3.5 border-l-4 border-l-purple-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('WIN'), 200);" title="Rasio Keberhasilan WIN (Klik untuk buka Format Keep)">
                <span class="text-[11px] font-bold uppercase tracking-wider text-purple-800">Closing Rate</span>
                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-purple-700" id="tab10KpiClosingRate">0.00%</div>
                    <span class="inline-flex items-center rounded-md bg-purple-50 border border-purple-200 px-1.5 py-0.5 text-[11px] font-bold text-purple-700" id="tab10KpiClosingRateFraction">0/0</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-400">Rasio WIN</div>
            </div>
        </div>

        <!-- 3.5. Metric KPI Cards Khusus OLA / SLA -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <!-- Card 1: Top Cabang #1 -->
            <div class="dcms-card p-4 border-l-4 border-l-amber-500">
                <div class="flex items-center justify-between text-slate-500 gap-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">🥇 Cabang Terdisiplin #1</span>
                    <span class="text-xs font-black bg-amber-100 text-amber-800 px-2 py-0.5 rounded-lg shrink-0">Rank 1</span>
                </div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-xl font-black text-slate-900 truncate" id="tab10TopBranchName">-</div>
                    <span id="tab10TopBranchAvgBadge" class="hidden inline-flex items-center rounded-md border px-1.5 py-0.5 text-[10px] font-bold font-mono">⏱️ -</span>
                </div>
                <div class="mt-0.5 text-[11px] text-amber-700 font-semibold" id="tab10TopBranchMeta">Kepatuhan OLA: 0%</div>
            </div>

            <!-- Card 2: Tingkat Kepatuhan SLA Jaringan -->
            <div class="dcms-card p-4 border-l-4 border-l-emerald-500">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-800">🎯 Kepatuhan SLA Jaringan</span>
                    <div class="grid size-7 place-items-center rounded-lg bg-emerald-50 text-emerald-600">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                    </div>
                </div>
                <div class="mt-2 text-2xl font-black text-emerald-700" id="tab10NetworkRate">0%</div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="tab10NetworkMeta">0 dari 0 lead tepat waktu (&le;15m)</div>
            </div>

            <!-- Card 3: Leads Overdue -->
            <div class="dcms-card p-4 border-l-4 border-l-rose-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('OLA_OVERDUE'), 200);" title="Klik untuk membuka lead overdue di tabel Format Keep">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-rose-800">🚨 Leads Overdue</span>
                    <div class="grid size-7 place-items-center rounded-lg bg-rose-50 text-rose-600">
                        <span class="size-2 rounded-full bg-rose-500 animate-ping"></span>
                    </div>
                </div>
                <div class="mt-2 text-2xl font-black text-rose-600" id="tab10OverdueCount">0</div>
                <div class="mt-0.5 text-[11px] text-rose-600 font-medium">&gt;15 menit belum di-claim (Klik periksa)</div>
            </div>

            <!-- Card 4: Total Closing WIN -->
            <div class="dcms-card p-4 border-l-4 border-l-indigo-500 cursor-pointer hover:shadow-md transition" onclick="switchTab(4); setTimeout(() => filterByKeepStatus('WIN'), 200);" title="Klik untuk memfilter transaksi WIN di Format Keep">
                <div class="flex items-center justify-between text-slate-500">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-800">✨ Total Closing WIN</span>
                    <div class="grid size-7 place-items-center rounded-lg bg-indigo-50 text-indigo-600">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33"/></svg>
                    </div>
                </div>
                <div class="mt-2 text-2xl font-black text-indigo-700" id="tab10TotalWin">0</div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="tab10WinMeta">Closing rate dari keep ter-claim</div>
            </div>

            <!-- Card 5: Rata-rata Waktu Timestamp FU PIC -->
            <div class="dcms-card p-4 border-l-4 border-l-teal-500 col-span-2 lg:col-span-1" title="Rata-rata selisih Timestamp FU PIC dikurangi Timestamp masuk Format Keep (0 s/d 24 jam)">
                <div class="flex items-center justify-between text-slate-500 gap-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">⏱️ Rata-rata Waktu FU</span>
                    <span id="tab10AvgFuSlaBadge" class="inline-flex items-center rounded-md bg-slate-100 border border-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600 shrink-0">-</span>
                </div>
                <div class="mt-2 text-2xl font-black text-teal-700 font-mono tracking-tight" id="tab10AvgFuTime">-</div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="tab10AvgFuMeta">Belum ada data Timestamp FU</div>
            </div>
        </div>

        <!-- 4. CHART UTAMA: Persis Desain & Style Referensi User (Card Tegas + Chart.js) -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Chart 1: Bar Chart Performa OLA Cabang (2 Kolom di Desktop) -->
            <div class="lg:col-span-2 dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-base">📈</span>
                            <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight">Trend Kepatuhan OLA &amp; Respon Cabang</h3>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">Perbandingan Lead Tepat Waktu (&le;15 Menit) vs Overdue &amp; Target SLA 90% per Cabang Toko</p>
                    </div>

                    <!-- Chart Legend Indicators -->
                    <div class="flex items-center gap-3 text-xs">
                        <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                            <span class="size-3 rounded-xs bg-[#c9182b]"></span>
                            <span>Tepat Waktu (&le;15m)</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                            <span class="size-3 rounded-xs bg-slate-400"></span>
                            <span>Overdue (&gt;15m)</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                            <span class="w-4 border-t-2 border-dashed border-slate-800"></span>
                            <span>Target SLA 90%</span>
                        </span>
                    </div>
                </div>

                <!-- Canvas Chart.js Container -->
                <div class="relative w-full" style="height: 340px;">
                    <canvas id="tab10OlaChartCanvas"></canvas>
                </div>
            </div>

            <!-- Chart 2: Donut Chart Total Format Keep & Status (1 Kolom di Desktop) -->
            <div class="dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2">
                            <span class="text-base">🍩</span>
                            <div>
                                <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight">Komposisi Format Keep</h3>
                                <p class="text-xs text-slate-500 mt-0.5" id="tab10DonutSubTitle">Total keep, unassign &amp; follow up</p>
                            </div>
                        </div>
                        <span id="tab10DonutBranchBadge" class="hidden text-[10px] font-bold px-2 py-0.5 rounded-md bg-brand-50 text-brand-700 border border-brand-200"></span>
                    </div>

                    <!-- Donut Chart Container dengan Center Text Total Keep -->
                    <div class="relative w-full flex items-center justify-center my-2" style="height: 220px;">
                        <canvas id="tab10DonutChartCanvas"></canvas>
                        <div id="tab10DonutCenterLabel" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                            <span class="text-3xl font-black text-slate-900 leading-none tracking-tight" id="tab10DonutCenterTotal">0</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mt-1">Total Keep</span>
                        </div>
                    </div>
                </div>

                <!-- Donut Legend Mini Stats (Unassign, Progress, WIN, Lose) -->
                <div class="space-y-2 pt-3 border-t border-slate-100 text-xs">
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full bg-amber-500"></span>
                            <span class="font-medium">Unassign (Belum Claim)</span>
                        </div>
                        <span class="font-bold text-amber-700" id="tab10DonutStatUnassign">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full bg-sky-500"></span>
                            <span class="font-medium">Di Follow Up (Progress)</span>
                        </div>
                        <span class="font-bold text-sky-700" id="tab10DonutStatProgress">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full bg-emerald-500"></span>
                            <span class="font-medium">Closing WIN</span>
                        </div>
                        <span class="font-bold text-emerald-700" id="tab10DonutStatWin">0</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <div class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full bg-rose-500"></span>
                            <span class="font-medium">Lose / Cancel</span>
                        </div>
                        <span class="font-bold text-rose-600" id="tab10DonutStatLose">0</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. LEADERBOARD MATRIX TABLE: View Switcher (Per Cabang vs Per PIC Sales Cabang) -->
        <div class="dcms-card p-5 border border-slate-200/90 shadow-sm rounded-2xl bg-white space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-2 border-b border-slate-100">
                <div>
                    <h3 class="text-sm sm:text-base font-black text-slate-900 tracking-tight" id="tab10LeaderboardTitle">🏆 Peringkat &amp; Evaluasi Lengkap Cabang Toko</h3>
                    <p class="text-xs text-slate-500" id="tab10LeaderboardSubtitle">Rincian performa kedisiplinan dan rasio keberhasilan closing keep per cabang toko</p>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                    <!-- Search Bar Leaderboard -->
                    <div class="relative w-full sm:w-64">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                        <input type="text"
                               id="tab10LeaderboardSearchInput"
                               value=""
                               autocomplete="off"
                               aria-autocomplete="none"
                               data-1p-ignore="true"
                               data-bwignore="true"
                               autocorrect="off"
                               autocapitalize="off"
                               spellcheck="false"
                               data-lpignore="true"
                               data-form-type="other"
                               readonly
                               onfocus="this.removeAttribute('readonly')"
                               oninput="filterTab10LeaderboardBySearch()"
                               placeholder="Cari nama PIC / cabang..."
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/80 pl-8 pr-7 py-1.5 text-xs font-medium text-slate-800 placeholder-slate-400 focus:bg-white focus:border-brand-500 focus:outline-none transition">
                        <button type="button"
                                id="tab10LeaderboardSearchClear"
                                onclick="clearTab10LeaderboardSearch()"
                                title="Reset pencarian"
                                class="hidden absolute right-2 top-1/2 -translate-y-1/2 grid size-4 place-items-center rounded-full bg-slate-200 text-[10px] font-black text-slate-600 hover:bg-slate-300 cursor-pointer">×</button>
                    </div>

                    <!-- Leaderboard Switcher Buttons -->
                    <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold text-slate-600 shrink-0">
                        <button type="button" id="tab10BtnViewBranch" class="rounded-lg px-3 py-1.5 text-xs font-bold transition bg-white text-brand-700 shadow-xs cursor-pointer" onclick="setTab10LeaderboardView('BRANCH')">
                            🏢 Peringkat per Cabang
                        </button>
                        <button type="button" id="tab10BtnViewPic" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition text-slate-500 hover:text-slate-800 cursor-pointer" onclick="setTab10LeaderboardView('PIC')">
                            👤 Leaderboard per PIC Cabang
                        </button>
                    </div>
                </div>
            </div>

            <!-- TAMPILAN 1: TABEL LEADERBOARD PER CABANG -->
            <div id="tab10BranchTableWrapper" class="overflow-x-auto rounded-xl border border-slate-200/80">
                <table class="w-full min-w-[960px] text-left text-xs" id="tab10LeaderboardTable">
                    <thead class="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center" style="width: 7%;">Rank</th>
                            <th class="px-4 py-3 text-left" style="width: 20%;">Cabang Toko</th>
                            <th class="px-3 py-3 text-center" style="width: 9%;">Total Keep</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Tepat Waktu (&le;15m)</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Overdue (&gt;15m)</th>
                            <th class="px-3 py-3 text-center" style="width: 8%;">Pending</th>
                            <th class="px-4 py-3 text-left" style="width: 14%;">Kepatuhan OLA</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Rata-rata FU</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Closing WIN</th>
                            <th class="px-3 py-3 text-center" style="width: 7%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tab10LeaderboardBody" class="divide-y divide-slate-100">
                        <tr><td colspan="10" class="px-4 py-8 text-center text-xs text-slate-400">Memuat data performa OLA cabang...</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- TAMPILAN 2: TABEL LEADERBOARD PER PIC CABANG -->
            <div id="tab10PicTableWrapper" class="overflow-x-auto rounded-xl border border-slate-200/80 hidden">
                <table class="w-full min-w-[900px] text-left text-xs" id="tab10LeaderboardPicTable">
                    <thead class="bg-slate-50/90 text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-center" style="width: 7%;">Rank</th>
                            <th class="px-4 py-3 text-left" style="width: 25%;">PIC Sales (Follow Up)</th>
                            <th class="px-3 py-3 text-center" style="width: 13%;">Cabang Toko</th>
                            <th class="px-3 py-3 text-center" style="width: 10%;">Total Keep</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Sudah React</th>
                            <th class="px-3 py-3 text-center" style="width: 12%;" title="Sisa Format Keep yang belum di-react pada cabang toko milik PIC tersebut">Belum React <span class="text-[9px] font-medium text-slate-400 normal-case block">(Cabang)</span></th>
                            <th class="px-3 py-3 text-center" style="width: 13%;">Rata-rata FU</th>
                            <th class="px-3 py-3 text-center" style="width: 11%;">Closing WIN</th>
                            <th class="px-3 py-3 text-center" style="width: 7%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tab10LeaderboardPicBody" class="divide-y divide-slate-100">
                        <tr><td colspan="9" class="px-4 py-8 text-center text-xs text-slate-400">Memuat data performa PIC sales...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
