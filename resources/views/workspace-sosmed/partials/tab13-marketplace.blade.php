<section id="tabContent13" class="tab-content mb-16 {{ (int) ($activeTab ?? 1) === 13 ? 'active' : '' }}">
    <div class="w-full space-y-5">
        <!-- 1. Header -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-orange-500/10 px-2.5 py-0.5 text-xs font-bold text-orange-700">
                        <span class="size-2 rounded-full bg-orange-500"></span>
                        Dashboard Marketplace
                    </span>
                    <span class="text-xs text-slate-400">&bull;</span>
                    <span class="text-xs font-medium text-slate-500">Rekap Terpisah Format Keep Cabang ONLINE (Shopee, Tokopedia &amp; TikTok)</span>
                    @if (auth()->check() && ! auth()->user()->canViewAllOperationalData())
                        @php($userKodeMp = auth()->user()->normalizedKodeSosmed())
                        @if ($userKodeMp !== '')
                            <span class="inline-flex items-center rounded-full bg-sky-50 border border-sky-200 px-2.5 py-0.5 text-[11px] font-bold text-sky-700">Mode Admin: {{ $userKodeMp }}</span>
                        @endif
                    @endif
                </div>
                <h1 class="mt-1 text-2xl font-black text-slate-900">Format Keep Marketplace (Online)</h1>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                @if(auth()->user()?->canAccessFeature('workspace_format_keep'))
                <button type="button"
                        onclick="if(window.switchWorkspaceTab){window.switchWorkspaceTab(4);}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 active:scale-95 text-slate-700 px-3.5 py-2 text-xs font-bold shadow-2xs transition cursor-pointer"
                        title="Kembali ke Format Keep Cabang Reguler">
                    <span>📋</span>
                    <span>Format Keep Reguler</span>
                </button>
                @endif

                @if(!\App\Support\DataMasker::isGuest())
                <button type="button"
                        onclick="openGoogleSheetKeepSyncModal()"
                        class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 active:scale-95 text-indigo-700 px-3.5 py-2 text-xs font-bold shadow-2xs transition cursor-pointer"
                        title="Sync data terbaru dari Google Spreadsheet">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span>Sync Sheet Keep</span>
                </button>
                @endif

                <button type="button"
                        onclick="if(window.exportMarketplaceDataXlsx){window.exportMarketplaceDataXlsx();}"
                        id="btnExportMarketplaceXlsx"
                        class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white px-4 py-2 text-xs font-bold shadow-sm shadow-emerald-600/20 transition cursor-pointer"
                        title="Export data Format Keep Marketplace yang tampil ke Excel (.xlsx)">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                    <span>Export Marketplace (.xlsx)</span>
                </button>
            </div>
        </div>

        <!-- 2. 8 KPI Summary Cards (Clickable Filters) -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-4">
            <div class="dcms-card p-4 border-l-4 border-l-orange-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('ALL', 'ALL')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Online</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-slate-900" id="mpTotalCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-orange-50 border border-orange-200 px-1.5 py-0.5 text-[11px] font-bold text-orange-700" id="mpTotalRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500">Order cabang ONLINE</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-amber-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('SHOPEE', 'ALL')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-orange-700">Shopee</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-orange-600" id="mpShopeeCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-amber-50 border border-amber-200 px-1.5 py-0.5 text-[11px] font-bold text-amber-700" id="mpShopeeRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-orange-600/90 font-semibold">Order via Shopee</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-emerald-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('TOKOPEDIA', 'ALL')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Tokopedia</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-emerald-600" id="mpTokopediaCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700" id="mpTokopediaRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-emerald-600/90 font-semibold">Order via Tokopedia</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-slate-700 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('TIKTOK', 'ALL')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-700">TikTok Shop</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-slate-800" id="mpTiktokCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-slate-100 border border-slate-200 px-1.5 py-0.5 text-[11px] font-bold text-slate-700" id="mpTiktokRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500 font-semibold">Order via TikTok</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-sky-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('ALL', 'ON PROGRESS')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-sky-700">On Progress</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-sky-600" id="mpProgressCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-sky-50 border border-sky-200 px-1.5 py-0.5 text-[11px] font-bold text-sky-700" id="mpProgressRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500">Sedang diproses</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-green-600 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('ALL', 'WIN')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-green-700">Closing WIN</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-green-700" id="mpWinCount">0</div>
                    <span class="inline-flex items-center rounded-md bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700" id="mpWinRatio">0.00%</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500">Order selesai / cair</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-purple-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('ALL', 'WIN')">
                <div class="text-[11px] font-bold uppercase tracking-wider text-purple-800">Closing Rate</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-2xl font-black text-purple-700" id="mpClosingRate">0.00%</div>
                    <span class="inline-flex items-center rounded-md bg-purple-50 border border-purple-200 px-1.5 py-0.5 text-[11px] font-bold text-purple-700" id="mpClosingRateFraction">0/0</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="mpUnassignSub">Unassign: 0</div>
            </div>

            <div class="dcms-card p-4 border-l-4 border-l-teal-500 cursor-pointer hover:shadow-md transition select-none" onclick="filterMarketplaceByQuick('ALL', 'WIN')" title="Total omset WIN Marketplace yang faktur AR-nya tercatat di file Cross-Selling">
                <div class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Total Omset</div>
                <div class="mt-2 flex items-baseline gap-2 flex-wrap">
                    <div class="text-xl font-black text-teal-700 leading-tight" id="mpTotalOmzet">Rp 0</div>
                    <span class="inline-flex items-center rounded-md bg-teal-50 border border-teal-200 px-1.5 py-0.5 text-[11px] font-bold text-teal-700" id="mpTotalOmzetBadge">0 AR</span>
                </div>
                <div class="mt-0.5 text-[11px] text-slate-500" id="mpTotalOmzetSub">Sumber: File Cross-Selling</div>
            </div>
        </div>

        <!-- 3. Filter Bar -->
        <div class="dcms-card p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12 items-center">
                <div class="sm:col-span-2 lg:col-span-3">
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                        <input type="search" id="mpSearchInput" class="dcms-input pl-10 pr-3 py-2.5 text-xs" placeholder="Cari customer, no. pesanan, barang..." autocomplete="off" aria-autocomplete="none" data-lpignore="true" data-1p-ignore="true" data-form-type="other" autocorrect="off" autocapitalize="off" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')" oninput="if(window.dcmsDebounce){dcmsDebounce('mp-search', applyMarketplaceFilters, 180)}else{applyMarketplaceFilters()}">
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <select id="mpFilterChannel" class="dcms-input py-2.5 text-xs font-semibold text-slate-700" onchange="applyMarketplaceFilters()">
                        <option value="ALL">Semua Channel</option>
                        <option value="SHOPEE">Shopee</option>
                        <option value="TOKOPEDIA">Tokopedia</option>
                        <option value="TIKTOK">TikTok Shop</option>
                        <option value="OTHER">Online Lainnya</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select id="mpFilterPeriode" class="dcms-input py-2.5 text-xs font-semibold text-slate-700" onchange="this.dataset.userPicked='1'; applyMarketplaceFilters()">
                        <option value="ALL" selected>Semua Periode</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <input type="date" id="mpFilterTanggal" class="dcms-input py-2.5 text-xs font-semibold text-slate-700" onchange="applyMarketplaceFilters()" title="Filter tanggal order marketplace">
                </div>

                @if (! auth()->check() || auth()->user()->canViewAllOperationalData())
                <div class="lg:col-span-1">
                    <select id="mpFilterSosmed" class="dcms-input py-2.5 text-xs font-semibold text-slate-700" onchange="applyMarketplaceFilters()">
                        <option value="ALL">Sosmed</option>
                    </select>
                </div>
                @else
                <div class="lg:col-span-1">
                    <div class="dcms-input py-2.5 px-2 text-xs font-mono font-bold text-sky-700 bg-sky-50/70 border-sky-200 truncate text-center">
                        {{ auth()->user()->normalizedKodeSosmed() ?: '-' }}
                    </div>
                </div>
                @endif

                <div class="lg:col-span-2 flex items-center gap-2">
                    <select id="mpFilterStatus" class="dcms-input py-2.5 text-xs font-semibold text-slate-700 flex-1" onchange="applyMarketplaceFilters()">
                        <option value="ALL">Semua Status</option>
                        <option value="UNASSIGN">⏳ Unassign</option>
                        <option value="WIN">WIN (Closing)</option>
                        <option value="NEED TO CHECK">⚠️ NEED TO CHECK</option>
                        <option value="ON PROGRESS">On Progress (Semua)</option>
                        <option value="LOSE">Lose / Take Out / Cancel</option>
                        <option value="DIHAPUS GRUP">🗑️ Dihapus dari Grup</option>
                    </select>
                    <button type="button" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-600 shadow-sm transition hover:bg-slate-50 hover:text-slate-900 shrink-0 cursor-pointer" onclick="if(window.resetMarketplaceFilters){window.resetMarketplaceFilters();}" title="Reset &amp; Muat Ulang">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- 4. Marketplace Table -->
        <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1360px] text-left text-sm" id="mpTable">
                    <thead class="border-b border-slate-200 bg-slate-50/90 text-xs font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5 text-left" style="width: 13%;">Customer</th>
                            <th class="px-3 py-3.5 text-center" style="width: 9%;">Channel / No. Pesanan</th>
                            <th class="px-3 py-3.5 text-center" style="width: 6%;">Tanggal</th>
                            <th class="px-3 py-3.5 text-center" style="width: 7%;">Timestamp</th>
                            <th class="px-4 py-3.5 text-left" style="width: 12%;">Barang Keep</th>
                            <th class="px-4 py-3.5 text-left" style="width: 11%;">Catatan</th>
                            <th class="px-3 py-3.5 text-center" style="width: 6%;">Kode Sosmed</th>
                            <th class="px-3 py-3.5 text-center" style="width: 7%;">Report AR</th>
                            <th class="px-4 py-3.5 text-left" style="width: 11%;">Tim Follow Up</th>
                            <th class="px-3 py-3.5 text-center" style="width: 7%;">Status</th>
                            <th class="px-4 py-3.5 text-left" style="width: 14%;">Feedback Tim FU</th>
                            <th class="px-3 py-3.5 text-center" style="width: 4%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="mpTableBody" class="divide-y divide-slate-100 text-xs"></tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-100 bg-slate-50/60 text-xs text-slate-500 font-medium">
                <div id="mpPaginationInfo" class="font-medium text-slate-600">Menampilkan 0 dari 0 Data Marketplace</div>
                <div class="flex items-center gap-2">
                    <button class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer" id="btnMpPrev" onclick="changeMarketplacePage(-1)">&laquo; Sebelumnya</button>
                    <span id="mpCurrentPageText" class="px-3 py-1.5 font-bold text-slate-700 bg-white border border-slate-200 rounded-xl shadow-xs">Halaman 1 / 1</span>
                    <button class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer" id="btnMpNext" onclick="changeMarketplacePage(1)">Selanjutnya &raquo;</button>
                </div>
            </div>
        </section>
    </div>
</section>
