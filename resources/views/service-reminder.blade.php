@extends('layouts.app')

@section('title', 'Reminder Service - SDP Maintenance')

@section('content')
<div x-data="serviceReminderPage()" x-init="initTable()">
<div class="bg-white dark:bg-slate-900 rounded-3xl shadow-sm border border-slate-100 dark:border-slate-800 overflow-hidden theme-transition mb-6">
    {{-- Page Header --}}
    <div class="p-6 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/50 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100">Reminder Service Berkala</h1>
                <span x-show="!showAllScope" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                    Active SDP Fleet Only
                </span>
                <span x-show="showAllScope" x-cloak class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                    Semua Unit (Incl. Terjual / Vendor)
                </span>
            </div>
            <p class="text-slate-500 dark:text-slate-400 text-sm mt-1">
                Perhitungan jadwal reminder service berbasis utilisasi KM bulanan &amp; JO Maintenance terakhir
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('partials.last-sync-badge')
            <button type="button" @click="exportFile('xlsx')"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl shadow-sm transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                Export Excel
            </button>
            <button type="button" @click="exportFile('csv')"
                    class="px-3.5 py-2 bg-slate-700 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-semibold rounded-xl shadow-sm transition-all flex items-center gap-1.5">
                CSV
            </button>
        </div>
    </div>

    <div class="p-6">
        {{-- Formula Info Banner --}}
        <div class="mb-5 px-4 py-3 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/60 text-xs text-indigo-900 dark:text-indigo-200 flex flex-col lg:flex-row lg:items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <span><strong>Utilisasi (km/bln)</strong> = <code>(30 &times; (Last KM &minus; KM Start)) / (Tgl Last KM &minus; Tgl Start)</code></span>
                <span><strong>Reminder (bln)</strong> = <code>MIN(Interval Bln, MAX(1, FLOOR(Interval KM / Utilisasi)))</code></span>
                <span><strong>Next Service</strong> = <code>Tgl Last JO Maintenance + Reminder (bln)</code></span>
            </div>
        </div>

        {{-- Filter Config UI --}}
        <div class="bg-slate-50/70 dark:bg-slate-800/50 p-4 md:p-5 rounded-2xl border border-slate-100 dark:border-slate-700/50 mb-6 space-y-4">
            {{-- Row 1: Search & Dropdowns --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <div class="lg:col-span-2">
                    <label for="sr_search" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Cari Cepat (Nopol / User / Contact / Chassis)</label>
                    <input type="text" id="sr_search" x-model="searchCustom" @keydown.enter.prevent="reloadTable()"
                           placeholder="Contoh: B9396BXE, AMARTHA, GRAN MAX, Ikhwan..."
                           class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                </div>

                <div>
                    <label for="sr_customer" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Customer</label>
                    <select id="sr_customer" x-model="customerFilter" @change="reloadTable()"
                            class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                        <option value="">Semua Customer</option>
                        @foreach($customers as $cust)
                            <option value="{{ $cust }}">{{ $cust }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sr_model" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Jenis Mobil (Model)</label>
                    <select id="sr_model" x-model="modelFilter" @change="reloadTable()"
                            class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                        <option value="">Semua Jenis Mobil</option>
                        @foreach($models as $mdl)
                            <option value="{{ $mdl }}">{{ $mdl }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sr_lokasi" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Lokasi Unit</label>
                    <select id="sr_lokasi" x-model="lokasiFilter" @change="reloadTable()"
                            class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                        <option value="">Semua Lokasi</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc }}">{{ $loc }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sr_months" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Reminder (Bln)</label>
                    <select id="sr_months" x-model="monthsFilter" @change="reloadTable()"
                            class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                        <option value="">Semua Interval</option>
                        @foreach([1, 2, 3, 4, 5, 6, 12] as $m)
                            <option value="{{ $m }}">{{ $m }} Bulan</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Row 2: Due Date Range + Quick Presets + Multi-Nopol Toggle --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label for="sr_due_from" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Next Service Dari</label>
                    <input type="date" id="sr_due_from" x-model="dueFrom" @change="activePreset = ''; reloadTable()"
                           class="w-full h-10 px-3 text-xs border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 shadow-sm">
                </div>

                <div class="lg:col-span-2">
                    <label for="sr_due_to" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Next Service Sampai</label>
                    <input type="date" id="sr_due_to" x-model="dueTo" @change="activePreset = ''; reloadTable()"
                           class="w-full h-10 px-3 text-xs border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 shadow-sm">
                </div>

                <div class="lg:col-span-5">
                    <span class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1.5 uppercase tracking-wider">Quick Filter Jadwal</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" @click="applyQuickPreset('overdue')"
                                :class="activePreset === 'overdue' ? 'bg-rose-600 text-white border-rose-600' : 'bg-white dark:bg-slate-800 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-800 hover:bg-rose-50 dark:hover:bg-rose-950/40'"
                                class="h-10 px-3 rounded-xl border text-xs font-semibold transition-all">
                            Overdue
                        </button>
                        <button type="button" @click="applyQuickPreset('this_month')"
                                :class="activePreset === 'this_month' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                class="h-10 px-3 rounded-xl border text-xs font-semibold transition-all">
                            Bulan Ini
                        </button>
                        <button type="button" @click="applyQuickPreset('next_month')"
                                :class="activePreset === 'next_month' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                class="h-10 px-3 rounded-xl border text-xs font-semibold transition-all">
                            Bulan Depan
                        </button>
                        <button type="button" @click="applyQuickPreset('next_30d')"
                                :class="activePreset === 'next_30d' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white dark:bg-slate-800 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800 hover:bg-amber-50 dark:hover:bg-amber-950/40'"
                                class="h-10 px-3 rounded-xl border text-xs font-semibold transition-all">
                            30 Hari Kedepan
                        </button>
                    </div>
                </div>

                <div class="lg:col-span-3 flex flex-wrap justify-start lg:justify-end gap-2">
                    <input type="file" x-ref="excelNopolInput" @change="handleExcelUpload($event)" accept=".xlsx,.xls,.csv,.txt" class="hidden">
                    <button type="button" @click="showBatchNopol = !showBatchNopol"
                            :class="plateCount() > 0 ? 'bg-violet-600 text-white border-violet-600' : 'bg-white dark:bg-slate-800 text-violet-700 dark:text-violet-300 border-violet-200 dark:border-violet-800 hover:bg-violet-50 dark:hover:bg-violet-950/40'"
                            class="h-10 px-3.5 rounded-xl border text-xs font-semibold transition-all flex items-center gap-1.5 shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Batch Nopol</span>
                        <span x-show="plateCount() > 0" x-text="plateCount()" class="px-1.5 py-0.5 rounded-md bg-white/20 text-[10px] font-bold"></span>
                    </button>
                    <button type="button" @click="$refs.excelNopolInput.click()" :disabled="uploadingExcel"
                            class="h-10 px-3.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 text-xs font-semibold transition-all flex items-center gap-1.5 shadow-sm disabled:opacity-60">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                        <span x-text="uploadingExcel ? 'Membaca...' : 'Import Excel'"></span>
                    </button>
                </div>
            </div>

            {{-- Multi-Nopol Paste / Excel Import Panel --}}
            <div x-show="showBatchNopol || plateCount() > 0" x-transition
                 class="p-3.5 rounded-xl bg-white dark:bg-slate-900 border border-violet-200 dark:border-violet-800/70 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-violet-700 dark:text-violet-300 uppercase tracking-wider">Filter Multi-Nopol (Paste / Import Excel)</span>
                        <span x-show="plateCount() > 0"
                              class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-violet-100 text-violet-700 dark:bg-violet-900/50 dark:text-violet-300"
                              x-text="plateCount() + ' Nopol dipilih'"></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span x-show="uploadMessage" x-text="uploadMessage"
                              :class="uploadError ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                              class="text-[11px] font-medium"></span>
                        <button type="button" x-show="platesText.trim() !== ''" @click="clearPlates()"
                                class="px-2.5 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 hover:bg-rose-100 text-[11px] font-semibold">
                            Hapus Nopol
                        </button>
                        <button type="button" @click="reloadTable()"
                                class="px-3 py-1 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-[11px] font-semibold">
                            Terapkan Nopol
                        </button>
                    </div>
                </div>
                <textarea x-model="platesText" rows="3"
                          placeholder="Tempel daftar Nomor Polisi di sini (dipisah baris baru, koma, titik koma, atau spasi) atau klik tombol Import Excel (.xlsx/.xls/.csv) di atas...&#10;Contoh: B1755BDU, B9396BXE, B9591BXG"
                          class="w-full px-3 py-2 text-xs font-mono border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/70 text-slate-800 dark:text-slate-100 rounded-xl focus:border-violet-500 focus:ring-1 focus:ring-violet-500"></textarea>
            </div>

            {{-- Footer Row: Scope Toggle + Filter/Reset Actions --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
                    <input type="checkbox" x-model="showAllScope" @change="reloadTable()"
                           class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500">
                    <span>Tampilkan juga unit terjual / vendor rent / non-aktif</span>
                </label>

                <div class="flex gap-2">
                    <button type="button" @click="resetFilters()"
                            class="px-4 py-2 bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl font-semibold hover:bg-slate-300 dark:hover:bg-slate-600 transition-all shadow-sm text-xs">
                        Reset Semua
                    </button>
                    <button type="button" @click="reloadTable()"
                            class="px-5 py-2 bg-indigo-600 text-white rounded-xl font-semibold hover:bg-indigo-700 transition-all shadow-sm text-xs">
                        Terapkan Filter
                    </button>
                </div>
            </div>
        </div>

        {{-- Clickable Status KPI Cards --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <button type="button" @click="statusFilter = 'all'; reloadTable()"
                    :class="statusFilter === 'all' ? 'ring-2 ring-indigo-500 border-indigo-400 dark:border-indigo-500' : 'border-slate-200 dark:border-slate-700 hover:border-indigo-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Total Unit</div>
                <div class="text-xl font-bold text-slate-800 dark:text-slate-100" x-text="fmtNum(kpis.total)">{{ number_format($kpis['total']) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Semua unit sesuai filter</div>
            </button>

            <button type="button" @click="statusFilter = 'overdue'; reloadTable()"
                    :class="statusFilter === 'overdue' ? 'ring-2 ring-rose-500 border-rose-400 dark:border-rose-500' : 'border-slate-200 dark:border-slate-700 hover:border-rose-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-rose-500 uppercase tracking-wider mb-1">Overdue (Terlambat)</div>
                <div class="text-xl font-bold text-rose-600 dark:text-rose-400" x-text="fmtNum(kpis.overdue)">{{ number_format($kpis['overdue']) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Melewati Tgl Next Service</div>
            </button>

            <button type="button" @click="statusFilter = 'due_soon'; reloadTable()"
                    :class="statusFilter === 'due_soon' ? 'ring-2 ring-amber-500 border-amber-400 dark:border-amber-500' : 'border-slate-200 dark:border-slate-700 hover:border-amber-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-amber-500 uppercase tracking-wider mb-1">Due Soon (&le; 30 Hari)</div>
                <div class="text-xl font-bold text-amber-600 dark:text-amber-400" x-text="fmtNum(kpis.due_soon)">{{ number_format($kpis['due_soon']) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Segera jadwalkan service</div>
            </button>

            <button type="button" @click="statusFilter = 'scheduled'; reloadTable()"
                    :class="statusFilter === 'scheduled' ? 'ring-2 ring-emerald-500 border-emerald-400 dark:border-emerald-500' : 'border-slate-200 dark:border-slate-700 hover:border-emerald-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-emerald-500 uppercase tracking-wider mb-1">Scheduled (&gt; 30 Hari)</div>
                <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400" x-text="fmtNum(kpis.scheduled)">{{ number_format($kpis['scheduled']) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Masih aman</div>
            </button>
        </div>

        {{-- DataTable --}}
        <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-700/80">
            <table id="serviceReminderTable" class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 uppercase tracking-wider text-[11px]">
                        <th class="p-3 font-semibold whitespace-nowrap">Status</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Lot Serial (Nopol)</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Product (Jenis Mobil)</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Customer Latest</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Lokasi Unit</th>
                        <th class="p-3 font-semibold whitespace-nowrap">User &amp; Contact</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Start Sewa / Penyerahan</th>
                        <th class="p-3 font-semibold whitespace-nowrap text-right">Last KM / Tgl</th>
                        <th class="p-3 font-semibold whitespace-nowrap text-right">Utilisasi (km/bln)</th>
                        <th class="p-3 font-semibold whitespace-nowrap text-center">Interval (KM / Bln)</th>
                        <th class="p-3 font-semibold whitespace-nowrap text-center">Reminder (Bln)</th>
                        <th class="p-3 font-semibold whitespace-nowrap">Next Reminder Service</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900"></tbody>
            </table>
        </div>
    </div>
</div>
</div>

<script>
function serviceReminderPage() {
    return {
        table: null,
        statusFilter: 'all',
        lokasiFilter: '',
        customerFilter: '',
        modelFilter: '',
        monthsFilter: '',
        dueFrom: '',
        dueTo: '',
        searchCustom: '',
        platesText: '',
        showBatchNopol: false,
        uploadingExcel: false,
        uploadMessage: '',
        uploadError: false,
        activePreset: '',
        showAllScope: false,
        kpis: @json($kpis),

        fmtNum(val) {
            return Number(val || 0).toLocaleString('id-ID');
        },

        esc(s) {
            return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        },

        plateCount() {
            if (!this.platesText || !this.platesText.trim()) return 0;
            const out = new Set();
            this.platesText.split(/[\r\n,;\t|]+/).forEach(chunk => {
                const up = chunk.trim().toUpperCase();
                if (!up) return;
                const clean = up.replace(/[^A-Z0-9]/g, '');
                if (/^[A-Z]{1,2}\d{1,4}[A-Z]{0,3}$/.test(clean)) {
                    out.add(clean);
                } else {
                    up.split(/\s+/).forEach(sub => {
                        const sc = sub.replace(/[^A-Z0-9]/g, '');
                        if (sc.length >= 4) out.add(sc);
                    });
                }
            });
            return out.size;
        },

        isoDate(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        },

        applyQuickPreset(preset) {
            if (this.activePreset === preset) {
                this.activePreset = '';
                this.statusFilter = 'all';
                this.dueFrom = '';
                this.dueTo = '';
                this.reloadTable();
                return;
            }
            this.activePreset = preset;
            const now = new Date();
            if (preset === 'overdue') {
                this.statusFilter = 'overdue';
                this.dueFrom = '';
                this.dueTo = '';
            } else if (preset === 'this_month') {
                this.statusFilter = 'all';
                this.dueFrom = this.isoDate(new Date(now.getFullYear(), now.getMonth(), 1));
                this.dueTo = this.isoDate(new Date(now.getFullYear(), now.getMonth() + 1, 0));
            } else if (preset === 'next_month') {
                this.statusFilter = 'all';
                this.dueFrom = this.isoDate(new Date(now.getFullYear(), now.getMonth() + 1, 1));
                this.dueTo = this.isoDate(new Date(now.getFullYear(), now.getMonth() + 2, 0));
            } else if (preset === 'next_30d') {
                this.statusFilter = 'all';
                const end = new Date(now.getTime());
                end.setDate(end.getDate() + 30);
                this.dueFrom = this.isoDate(now);
                this.dueTo = this.isoDate(end);
            }
            this.reloadTable();
        },

        clearPlates() {
            this.platesText = '';
            this.uploadMessage = '';
            this.uploadError = false;
            this.reloadTable();
        },

        async handleExcelUpload(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            this.uploadingExcel = true;
            this.uploadMessage = '';
            this.uploadError = false;
            this.showBatchNopol = true;

            const formData = new FormData();
            formData.append('file', file);
            formData.append('_token', '{{ csrf_token() }}');

            try {
                const res = await fetch('{{ route("maintenance.reminder.service.parse_excel") }}', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: formData
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    this.uploadError = true;
                    this.uploadMessage = json.message || 'Gagal membaca file Excel.';
                } else if (!json.count) {
                    this.uploadError = true;
                    this.uploadMessage = 'Tidak ditemukan Nomor Polisi yang valid di file tersebut.';
                } else {
                    this.platesText = (json.plates || []).join('\n');
                    this.uploadError = false;
                    this.uploadMessage = `Berhasil membaca ${json.count} Nopol dari ${file.name}`;
                    this.reloadTable();
                }
            } catch (err) {
                this.uploadError = true;
                this.uploadMessage = 'Terjadi kesalahan saat mengunggah file.';
            } finally {
                this.uploadingExcel = false;
                event.target.value = '';
            }
        },

        initTable() {
            const self = this;
            this.table = $('#serviceReminderTable').DataTable({
                processing: true,
                serverSide: true,
                searching: false,
                pageLength: 25,
                lengthMenu: [[25, 50, 100, 250], [25, 50, 100, 250]],
                order: [[11, 'asc']],
                ajax: {
                    url: '{{ route("maintenance.reminder.service.data") }}',
                    type: 'POST',
                    data: function(d) {
                        d._token = '{{ csrf_token() }}';
                        d.status = self.statusFilter;
                        d.lokasi_unit = self.lokasiFilter;
                        d.customer = self.customerFilter;
                        d.model = self.modelFilter;
                        d.reminder_months = self.monthsFilter;
                        d.due_from = self.dueFrom;
                        d.due_to = self.dueTo;
                        d.search_custom = self.searchCustom;
                        d.plates = self.platesText;
                        d.scope = self.showAllScope ? 'all' : 'active';
                    },
                    dataSrc: function(json) {
                        if (json.kpis) {
                            self.kpis = json.kpis;
                        }
                        return json.data || [];
                    }
                },
                columns: [
                    {
                        data: 'status',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data, type, row) {
                            const d = row.days_until_due;
                            if (data === 'overdue') {
                                return `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">Overdue ${Math.abs(d)}h</span>`;
                            }
                            if (data === 'due_soon') {
                                const lbl = d === 0 ? 'Hari Ini' : `${d}h lagi`;
                                return `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Due Soon (${lbl})</span>`;
                            }
                            if (data === 'scheduled') {
                                return `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Scheduled (${d}h)</span>`;
                            }
                            return `<span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">Belum Lengkap</span>`;
                        }
                    },
                    {
                        data: 'nomor_polisi',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data, type, row) {
                            const url = '{{ route("maintenance.vehicle.transactions") }}?nomor_polisi=' + encodeURIComponent(data);
                            return `<a href="${url}" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">${self.esc(data)}</a>
                                    <div class="text-[10px] text-slate-400 font-mono">${self.esc(row.nomor_chassis)}</div>`;
                        }
                    },
                    {
                        data: 'model',
                        className: 'p-3 max-w-[230px]',
                        render: function(data) {
                            return `<div class="font-medium text-slate-700 dark:text-slate-200 truncate" title="${self.esc(data)}">${self.esc(data)}</div>`;
                        }
                    },
                    {
                        data: 'customer_latest',
                        className: 'p-3 max-w-[210px]',
                        render: function(data) {
                            return `<div class="text-slate-700 dark:text-slate-300 truncate" title="${self.esc(data)}">${self.esc(data)}</div>`;
                        }
                    },
                    {
                        data: 'lokasi_unit',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data) {
                            return data
                                ? `<span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-medium">${self.esc(data)}</span>`
                                : '<span class="text-slate-400">-</span>';
                        }
                    },
                    {
                        data: 'user_name',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data, type, row) {
                            const name = data ? self.esc(data) : '<span class="text-slate-400">-</span>';
                            const phone = row.user_contact ? `<div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">${self.esc(row.user_contact)}</div>` : '';
                            return `<div class="font-medium text-slate-700 dark:text-slate-200">${name}</div>${phone}`;
                        }
                    },
                    {
                        data: 'tanggal_start_sewa',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data, type, row) {
                            return `<div class="font-medium text-slate-700 dark:text-slate-200">${self.esc(row.tanggal_start_sewa_fmt)}</div>
                                    <div class="text-[10px] text-slate-400">KM Start: ${self.esc(row.km_start_sewa_fmt)} | Serah: ${self.esc(row.tanggal_penyerahan_fmt)}</div>`;
                        }
                    },
                    {
                        data: 'last_km',
                        className: 'p-3 whitespace-nowrap text-right',
                        render: function(data, type, row) {
                            return `<div class="font-bold text-slate-800 dark:text-slate-100">${self.esc(row.last_km_fmt)}</div>
                                    <div class="text-[10px] text-slate-400">${self.esc(row.tanggal_last_km_fmt)}</div>`;
                        }
                    },
                    {
                        data: 'utilisasi_km_bln',
                        className: 'p-3 whitespace-nowrap text-right',
                        render: function(data, type, row) {
                            if (data === null || data === undefined) {
                                return '<span class="text-slate-400">-</span>';
                            }
                            const hi = Number(data) >= 3500 ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-slate-800 dark:text-slate-100 font-semibold';
                            return `<span class="${hi}">${self.esc(row.utilisasi_fmt)}</span> <span class="text-[10px] text-slate-400">km/bln</span>`;
                        }
                    },
                    {
                        data: 'interval_service_km',
                        className: 'p-3 whitespace-nowrap text-center',
                        render: function(data, type, row) {
                            return `<span class="font-semibold text-slate-700 dark:text-slate-200">${self.esc(row.interval_km_fmt)} km</span>
                                    <div class="text-[10px] text-slate-400">${row.interval_service_months} bln</div>`;
                        }
                    },
                    {
                        data: 'reminder_service_months',
                        className: 'p-3 whitespace-nowrap text-center',
                        render: function(data, type, row) {
                            const badgeCls = data <= 2
                                ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                                : (data <= 4 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300');
                            const sub = row.reminder_source === 'default' ? '<div class="text-[9px] text-slate-400 mt-0.5">default</div>' : '';
                            return `<span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-bold ${badgeCls}">${data} Bln</span>${sub}`;
                        }
                    },
                    {
                        data: 'next_service_date',
                        className: 'p-3 whitespace-nowrap',
                        render: function(data, type, row) {
                            const nextCls = row.status === 'overdue'
                                ? 'text-rose-600 dark:text-rose-400 font-bold'
                                : (row.status === 'due_soon' ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-slate-800 dark:text-slate-100 font-semibold');
                            const lastInfo = row.last_service_jo
                                ? `Last JO: ${self.esc(row.last_service_date_fmt)} (${self.esc(row.last_service_jo)})`
                                : `Basis: ${self.esc(row.base_source)} (${self.esc(row.tanggal_start_sewa_fmt !== '-' ? row.tanggal_start_sewa_fmt : row.tanggal_penyerahan_fmt)})`;
                            return `<div class="${nextCls}">${self.esc(row.next_service_date_fmt)}</div>
                                    <div class="text-[10px] text-slate-400">${lastInfo}</div>`;
                        }
                    }
                ]
            });
        },

        reloadTable() {
            if (this.table) {
                this.table.ajax.reload();
            }
        },

        resetFilters() {
            this.statusFilter = 'all';
            this.lokasiFilter = '';
            this.customerFilter = '';
            this.modelFilter = '';
            this.monthsFilter = '';
            this.dueFrom = '';
            this.dueTo = '';
            this.searchCustom = '';
            this.platesText = '';
            this.uploadMessage = '';
            this.uploadError = false;
            this.activePreset = '';
            this.showAllScope = false;
            this.reloadTable();
        },

        exportFile(format) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '{{ route("maintenance.reminder.service.export") }}';
            form.style.display = 'none';

            const fields = {
                _token: '{{ csrf_token() }}',
                format: format,
                status: this.statusFilter,
                lokasi_unit: this.lokasiFilter,
                customer: this.customerFilter,
                model: this.modelFilter,
                reminder_months: this.monthsFilter,
                due_from: this.dueFrom,
                due_to: this.dueTo,
                search_custom: this.searchCustom,
                plates: this.platesText,
                scope: this.showAllScope ? 'all' : 'active',
            };

            Object.entries(fields).forEach(([k, v]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = k;
                input.value = v ?? '';
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }
    };
}
</script>
@endsection
