@extends('layouts.app')

@section('title', $pageTitle . ' - SDP Maintenance')

@section('content')
<div x-data="tireBatteryPage()" x-init="initTable()">
<div class="bg-white dark:bg-slate-900 rounded-3xl shadow-sm border border-slate-100 dark:border-slate-800 overflow-hidden theme-transition mb-6">
    {{-- Page Header --}}
    <div class="p-6 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/50 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100">{{ $pageTitle }}</h1>
            <p class="text-slate-500 dark:text-slate-400 text-sm mt-1">{{ $pageSubtitle }}</p>
        </div>
        <div class="flex items-center gap-2">
            @include('partials.last-sync-badge')
        </div>
    </div>

    <div class="p-6">
        {{-- Filter Config UI --}}
        <div class="bg-slate-50/70 dark:bg-slate-800/50 p-4 md:p-6 rounded-2xl border border-slate-100 dark:border-slate-700/50 mb-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-4">
                <div class="lg:col-span-2">
                    <label for="tbh_nopol_select" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 uppercase tracking-wider">Nomor Polisi (Bisa pilih banyak)</label>
                    <select id="tbh_nopol_select" multiple="multiple" class="w-full select2-tbh-nopol"></select>
                </div>

                <div>
                    <label for="tbh_chassis_input" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 uppercase tracking-wider">Nomor Chassis</label>
                    <input type="text" id="tbh_chassis_input" x-model="chassisFilter" @keydown.enter.prevent="reloadTable()"
                           placeholder="Cari nomor chassis..."
                           class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                </div>

                <div>
                    <label for="tbh_brand_select" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 uppercase tracking-wider">Brand</label>
                    <select id="tbh_brand_select" x-model="brandFilter" @change="reloadTable()"
                            class="w-full h-10 px-3 text-sm border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm">
                        <option value="">Semua Brand</option>
                        @foreach($brands as $b)
                            <option value="{{ $b }}">{{ $b }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="tbh_start_date" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 uppercase tracking-wider">Date From</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none">
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            </div>
                            <input type="text" id="tbh_start_date" x-model="startDateDisplay" readonly
                                   class="pl-8 pr-2 w-full h-10 text-xs border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm"
                                   placeholder="DD-MM-YYYY">
                        </div>
                    </div>
                    <div>
                        <label for="tbh_end_date" class="block text-xs font-semibold text-slate-500 dark:text-slate-400 mb-2 uppercase tracking-wider">Date Till</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none">
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            </div>
                            <input type="text" id="tbh_end_date" x-model="endDateDisplay" readonly
                                   class="pl-8 pr-2 w-full h-10 text-xs border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors shadow-sm"
                                   placeholder="DD-MM-YYYY">
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" @click="resetFilters()"
                        class="px-5 py-2.5 bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl font-semibold hover:bg-slate-300 dark:hover:bg-slate-600 transition-all shadow-sm flex items-center justify-center gap-2 text-sm whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Reset
                </button>
                <button type="button" @click="reloadTable()"
                        class="px-5 py-2.5 bg-indigo-600 text-white rounded-xl font-semibold hover:bg-indigo-700 transition-all shadow-sm flex items-center justify-center gap-2 text-sm whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    Search
                </button>
            </div>
        </div>

        {{-- Source KPI Cards (clickable source filter) --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <button type="button" @click="sourceFilter = 'all'; reloadTable()"
                    :class="sourceFilter === 'all' ? 'ring-2 ring-indigo-500 border-indigo-400 dark:border-indigo-500' : 'border-slate-200 dark:border-slate-700 hover:border-indigo-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Total Records</div>
                <div class="text-xl font-bold text-slate-800 dark:text-slate-100">{{ number_format($totalRecords) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Gabungan Legacy &amp; Odoo</div>
            </button>

            <button type="button" @click="sourceFilter = 'odoo'; reloadTable()"
                    :class="sourceFilter === 'odoo' ? 'ring-2 ring-emerald-500 border-emerald-400 dark:border-emerald-500' : 'border-slate-200 dark:border-slate-700 hover:border-emerald-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Odoo Live (&ge; Mei 2025)</div>
                <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($odooRecords) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">{{ $isBan ? 'historical.tire' : 'historical.accumulator' }}</div>
            </button>

            <button type="button" @click="sourceFilter = 'legacy'; reloadTable()"
                    :class="sourceFilter === 'legacy' ? 'ring-2 ring-amber-500 border-amber-400 dark:border-amber-500' : 'border-slate-200 dark:border-slate-700 hover:border-amber-300'"
                    class="bg-white dark:bg-slate-800 border rounded-xl p-3.5 shadow-sm transition-all text-left cursor-pointer">
                <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Legacy Rentcar (&lt; Mei 2025)</div>
                <div class="text-xl font-bold text-amber-600 dark:text-amber-400">{{ number_format($legacyRecords) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Data historis Rentcar</div>
            </button>

            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-3.5 shadow-sm text-left">
                <div class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Total Kendaraan</div>
                <div class="text-xl font-bold text-indigo-600 dark:text-indigo-400">{{ number_format($uniqueVehicles) }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">Nomor Polisi unik tercatat</div>
            </div>
        </div>

        {{-- Data Table --}}
        <div class="overflow-x-auto">
            <table id="tireBatteryTable" class="w-full text-sm text-left" style="width: 100%">
                <thead class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-400 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Tanggal</th>
                        <th class="px-4 py-3 font-semibold">Nomor Polisi</th>
                        <th class="px-4 py-3 font-semibold">Nomor Chassis</th>
                        <th class="px-4 py-3 font-semibold">Model</th>
                        <th class="px-4 py-3 font-semibold text-right">KM</th>
                        <th class="px-4 py-3 font-semibold">{{ $isBan ? 'Posisi / Produk Ban' : 'Posisi / Produk Aki' }}</th>
                        <th class="px-4 py-3 font-semibold">Brand</th>
                        <th class="px-4 py-3 font-semibold">Code</th>
                        <th class="px-4 py-3 font-semibold">Keterangan</th>
                        <th class="px-4 py-3 font-semibold text-center">Source</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"></tbody>
            </table>
        </div>
    </div>
</div>
</div>
@endsection

@section('scripts')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
<script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<style>
    .select2-container--default .select2-selection--single,
    .select2-container--default .select2-selection--multiple {
        border: 1px solid #e2e8f0;
        background-color: #ffffff;
        min-height: 2.5rem !important;
        border-radius: 0.75rem;
        padding: 0.15rem 0.5rem;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #e0e7ff;
        border: 1px solid #c7d2fe;
        color: #3730a3;
        border-radius: 0.5rem;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.15rem 0.45rem;
        margin-top: 0.25rem;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #4f46e5;
        margin-right: 0.25rem;
        border-right: none;
    }
    .dark .select2-container--default .select2-selection--single,
    .dark .select2-container--default .select2-selection--multiple {
        border-color: #475569;
        background-color: #1e293b;
        color: #e2e8f0;
    }
    .dark .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: rgba(79, 70, 229, 0.35);
        border-color: #6366f1;
        color: #e0e7ff;
    }
    .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #c7d2fe;
    }
    .dark .select2-container--default .select2-search--inline .select2-search__field {
        color: #e2e8f0;
    }
    .dark .select2-dropdown {
        border-color: #475569;
        background-color: #1e293b;
    }
    .dark .select2-search--dropdown .select2-search__field {
        border-color: #475569;
        background-color: #0f172a;
        color: #e2e8f0;
    }
    .dark .select2-results__option { color: #cbd5e1; }
    .dark .select2-results__option:hover { background-color: rgba(49, 46, 129, 0.4); }
    .dark .select2-container--default .select2-results__option--selected { background-color: #475569; }

    /* DateRangePicker Dark Mode overrides */
    .dark .daterangepicker {
        background-color: #1e293b;
        border-color: #475569;
        color: #e2e8f0;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.25), 0 4px 6px -2px rgba(0, 0, 0, 0.15);
    }
    .dark .daterangepicker .calendar-table {
        background-color: #1e293b;
        border-color: #1e293b;
    }
    .dark .daterangepicker .calendar-table th,
    .dark .daterangepicker .calendar-table td {
        color: #e2e8f0;
    }
    .dark .daterangepicker .calendar-table .next span,
    .dark .daterangepicker .calendar-table .prev span {
        border-color: #cbd5e1;
    }
    .dark .daterangepicker td.off,
    .dark .daterangepicker td.off.in-range,
    .dark .daterangepicker td.off.start-date,
    .dark .daterangepicker td.off.end-date {
        background-color: #0f172a;
        border-color: transparent;
        color: #475569;
    }
    .dark .daterangepicker td.available:hover,
    .dark .daterangepicker th.available:hover {
        background-color: #334155;
        color: #f8fafc;
    }
    .dark .daterangepicker td.in-range {
        background-color: rgba(79, 70, 229, 0.2);
        color: #e2e8f0;
    }
    .dark .daterangepicker td.active,
    .dark .daterangepicker td.active:hover {
        background-color: #4f46e5;
        color: #ffffff;
    }
    .dark .daterangepicker .drp-buttons {
        border-top-color: #475569;
    }
    .dark .daterangepicker .drp-buttons .btn {
        font-weight: 500;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
    }
    .dark .daterangepicker .drp-buttons .btn-primary {
        background-color: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }
    .dark .daterangepicker .drp-buttons .btn-default {
        background-color: #334155;
        border-color: #475569;
        color: #e2e8f0;
    }
    .dark .daterangepicker select.monthselect,
    .dark .daterangepicker select.yearselect {
        background-color: #334155;
        border-color: #475569;
        color: #e2e8f0;
        border-radius: 0.375rem;
        padding: 2px 4px;
    }
    .dark .daterangepicker:before { border-bottom-color: #475569 !important; }
    .dark .daterangepicker:after { border-bottom-color: #1e293b !important; }
    .dark .daterangepicker.drop-up:before { border-bottom-color: transparent !important; border-top-color: #475569 !important; }
    .dark .daterangepicker.drop-up:after { border-bottom-color: transparent !important; border-top-color: #1e293b !important; }

    .dark .dt-button-collection {
        background-color: #1e293b !important;
        border-color: #475569 !important;
    }
    .dark .dt-button-collection .dt-button { color: #e2e8f0 !important; }

    .dt-buttons .btn-export {
        background-color: #64748b !important;
        border-color: #475569 !important;
        color: #ffffff !important;
        padding: 0.45rem 0.9rem !important;
        border-radius: 0.5rem !important;
        font-size: 0.8rem !important;
        margin-right: 0.4rem !important;
    }
    .dt-buttons .btn-export:hover { background-color: #475569 !important; }
</style>

<script>
function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function tireBatteryPage() {
    return {
        type: @js($type),
        isBan: @js($isBan),
        sourceFilter: 'all',
        nomorPolisiFilters: [],
        chassisFilter: '',
        brandFilter: '',
        startDate: '',
        endDate: '',
        startDateDisplay: '',
        endDateDisplay: '',
        table: null,

        initTable() {
            const self = this;
            this.table = $('#tireBatteryTable').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ route('maintenance.history.tire_battery.data') }}",
                    data: function(d) {
                        d.type = self.type;
                        d.source = self.sourceFilter;
                        d.nomor_polisi = (self.nomorPolisiFilters || []).join(',');
                        d.nomor_chassis = self.chassisFilter;
                        d.brand = self.brandFilter;
                        d.start_date = self.startDate;
                        d.end_date = self.endDate;
                    }
                },
                columns: [
                    { data: 'transaction_date', render: d => '<span class="whitespace-nowrap text-slate-700 dark:text-slate-300">' + escapeHtml(d) + '</span>' },
                    {
                        data: 'nomor_polisi',
                        render: d => '<a href="javascript:void(0)" data-plate="' + escapeHtml(d) + '" onclick="window.filterTbhByPlate(this.dataset.plate)" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap">' + escapeHtml(d) + '</a>'
                    },
                    { data: 'nomor_chassis', render: d => '<span class="font-mono text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">' + escapeHtml(d) + '</span>' },
                    { data: 'model', render: d => '<span class="text-xs text-slate-600 dark:text-slate-300">' + escapeHtml(d) + '</span>' },
                    { data: 'posisi_km', className: 'text-right', render: (d, t, row) => '<span class="font-mono font-medium text-slate-800 dark:text-slate-200 whitespace-nowrap">' + escapeHtml(row.posisi_km_formatted) + '</span>' },
                    { data: 'position_or_product', render: d => '<span class="text-slate-700 dark:text-slate-200">' + escapeHtml(d) + '</span>' },
                    { data: 'brand', render: d => '<span class="font-medium text-slate-700 dark:text-slate-200 whitespace-nowrap">' + escapeHtml(d) + '</span>' },
                    { data: 'code', render: d => '<span class="font-mono text-sm font-bold text-slate-900 dark:text-white tracking-wide whitespace-nowrap">' + escapeHtml(d) + '</span>' },
                    { data: 'note', render: d => '<span class="text-xs text-slate-500 dark:text-slate-400">' + escapeHtml(d) + '</span>' },
                    {
                        data: 'source',
                        className: 'text-center',
                        render: function(d, type, row) {
                            if (d === 'odoo') {
                                return '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 whitespace-nowrap">Odoo</span>';
                            }
                            return '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300 whitespace-nowrap">Legacy</span>';
                        }
                    }
                ],
                order: [[0, 'desc']],
                pageLength: 25,
                lengthMenu: [[25, 50, 100, 250], [25, 50, 100, 250]],
                language: {
                    processing: 'Loading...',
                    emptyTable: 'Belum ada data tercatat. Jalankan Sync Ban & Aki atau Import Legacy SQL di Maintenance Config.',
                    info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                    lengthMenu: '_MENU_ entries',
                    search: '',
                    searchPlaceholder: 'Cari nopol, chassis, brand, code...'
                },
                dom: '<"flex flex-wrap items-center justify-between gap-4 mb-4"B<"flex items-center gap-4"lf>>rt<"flex flex-wrap items-center justify-between gap-4 mt-4"ip>',
                buttons: [
                    { extend: 'colvis', className: 'btn-export', text: 'Columns' },
                    {
                        text: 'Export XLSX',
                        className: 'btn-export',
                        action: function() { self.triggerDownload('xlsx'); }
                    },
                    {
                        text: 'Export CSV',
                        className: 'btn-export',
                        action: function() { self.triggerDownload('csv'); }
                    },
                    {
                        text: 'Print / PDF',
                        className: 'btn-export',
                        action: function() { self.exportPdf(); }
                    }
                ],
                drawCallback: function() {
                    $('#tireBatteryTable_filter input').addClass('px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm focus:ring-2 focus:ring-indigo-500');
                    $('#tireBatteryTable_length select').addClass('px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm mx-2');
                }
            });
        },

        reloadTable() {
            if (this.table) {
                this.table.ajax.reload();
            }
        },

        resetFilters() {
            this.sourceFilter = 'all';
            this.nomorPolisiFilters = [];
            this.chassisFilter = '';
            this.brandFilter = '';
            this.startDate = '';
            this.endDate = '';
            this.startDateDisplay = '';
            this.endDateDisplay = '';
            $('#tbh_nopol_select').val(null).trigger('change');
            $('#tbh_start_date').val('');
            $('#tbh_end_date').val('');
            if (this.table) {
                this.table.search('').ajax.reload();
            }
        },

        buildQueryParams(format) {
            const params = new URLSearchParams();
            params.set('type', this.type);
            params.set('format', format);
            if (this.sourceFilter && this.sourceFilter !== 'all') params.set('source', this.sourceFilter);
            if (this.nomorPolisiFilters && this.nomorPolisiFilters.length > 0) params.set('nomor_polisi', this.nomorPolisiFilters.join(','));
            if (this.chassisFilter) params.set('nomor_chassis', this.chassisFilter);
            if (this.brandFilter) params.set('brand', this.brandFilter);
            if (this.startDate) params.set('start_date', this.startDate);
            if (this.endDate) params.set('end_date', this.endDate);
            const dtSearch = this.table ? this.table.search() : '';
            if (dtSearch) params.set('search', dtSearch);
            return params;
        },

        triggerDownload(format) {
            const url = "{{ route('maintenance.history.tire_battery.export') }}?" + this.buildQueryParams(format).toString();
            window.location.href = url;
        },

        exportPdf() {
            const url = "{{ route('maintenance.history.tire_battery.export') }}?" + this.buildQueryParams('json').toString();
            const isBan = this.isBan;
            const filename = (isBan ? 'BAN_' : 'AKI_') + new Date().toISOString().slice(0, 10) + '.pdf';

            $.getJSON(url, function(res) {
                const posHeader = isBan ? 'Position / Product' : 'Position / Product';
                const body = [
                    [
                        { text: 'No', style: 'th', alignment: 'center' },
                        { text: 'Date', style: 'th', alignment: 'center' },
                        { text: 'Chasis No', style: 'th', alignment: 'center' },
                        { text: 'Model', style: 'th', alignment: 'center' },
                        { text: 'Police No', style: 'th', alignment: 'center' },
                        { text: 'KM', style: 'th', alignment: 'center' },
                        { text: posHeader, style: 'th', alignment: 'center' },
                        { text: 'Brand', style: 'th', alignment: 'center' },
                        { text: 'Code', style: 'th', alignment: 'center' }
                    ]
                ];

                (res.data || []).forEach(function(row, idx) {
                    const posText = row.note
                        ? (row.position_or_product && row.position_or_product !== '-' ? (row.position_or_product + ' (' + row.note + ')') : row.note)
                        : (row.position_or_product || '-');
                    body.push([
                        { text: String(idx + 1), alignment: 'center' },
                        { text: row.transaction_date || '-', alignment: 'center', noWrap: true },
                        { text: row.nomor_chassis || '-', noWrap: true },
                        { text: row.model || '-' },
                        { text: row.nomor_polisi || '-', noWrap: true },
                        { text: row.posisi_km || '0', alignment: 'right', margin: [0, 0, 4, 0], noWrap: true },
                        { text: posText },
                        { text: row.brand || '-' },
                        { text: row.code || '-', bold: true }
                    ]);
                });

                const filterExtras = [];
                const plates = (res.filters && Array.isArray(res.filters.nomor_polisi)) ? res.filters.nomor_polisi : [];
                if (plates.length > 0 && plates.length <= 4) {
                    filterExtras.push('Police No: ' + plates.join(', '));
                } else if (plates.length > 4) {
                    filterExtras.push('Police No: ' + plates.slice(0, 3).join(', ') + ' (+' + (plates.length - 3) + ' more)');
                }
                if (res.filters && res.filters.nomor_chassis) filterExtras.push('Chasis No: ' + res.filters.nomor_chassis);
                if (res.filters && res.filters.brand) filterExtras.push('Brand: ' + res.filters.brand);
                const subLine = (res.date_range_label || 'Period: All Dates') + (filterExtras.length ? '   |   ' + filterExtras.join('   |   ') : '');

                const docDef = {
                    pageOrientation: 'landscape',
                    pageSize: 'A4',
                    pageMargins: [16, 94, 16, 26],
                    header: function(currentPage, pageCount) {
                        const logoCol = res.logo_base64
                            ? { width: 108, image: res.logo_base64, fit: [96, 30], margin: [0, 2, 0, 0] }
                            : { width: 108, text: 'HARENT', bold: true, fontSize: 16, color: '#0b1d78' };

                        return {
                            margin: [16, 12, 16, 0],
                            stack: [
                                {
                                    columns: [
                                        logoCol,
                                        {
                                            width: '*',
                                            margin: [10, 0, 0, 0],
                                            stack: [
                                                { text: 'PT. SURYA DARMA PERKASA', bold: true, fontSize: 9, color: '#000000' },
                                                { text: 'Jl. Daan Mogot KM 1 No. 99, Jakarta Barat', fontSize: 8, color: '#000000', margin: [0, 1.5, 0, 1.5] },
                                                { text: 'JAKARTA', fontSize: 8, decoration: 'underline', color: '#000000' }
                                            ]
                                        },
                                        {
                                            width: 90,
                                            text: 'Page :  ' + currentPage + ' / ' + pageCount,
                                            fontSize: 8,
                                            alignment: 'right',
                                            color: '#000000',
                                            margin: [0, 2, 0, 0]
                                        }
                                    ]
                                },
                                {
                                    text: res.title || (isBan ? 'List of Transaction(Tires)' : 'List of Transaction(Accu)'),
                                    bold: true,
                                    fontSize: 12,
                                    alignment: 'center',
                                    color: '#000000',
                                    margin: [0, 4, 0, 4]
                                },
                                {
                                    text: subLine,
                                    bold: true,
                                    fontSize: 8.5,
                                    color: '#000000',
                                    margin: [0, 2, 0, 0]
                                }
                            ]
                        };
                    },
                    footer: function() {
                        return {
                            margin: [16, 4, 16, 0],
                            text: 'Date Print  ' + (res.date_print || ''),
                            fontSize: 7.5,
                            color: '#000000'
                        };
                    },
                    content: [
                        {
                            table: {
                                headerRows: 1,
                                dontBreakRows: true,
                                widths: [24, 52, 92, 146, 58, 46, '*', 64, 96],
                                body: body
                            },
                            layout: {
                                hLineWidth: function(i) { return (i === 0 || i === 1) ? 0.8 : 0.25; },
                                vLineWidth: function() { return 0.8; },
                                hLineColor: function(i) { return (i === 0 || i === 1) ? '#000000' : '#E2E8F0'; },
                                vLineColor: function() { return '#000000'; },
                                fillColor: function(rowIndex) { return rowIndex === 0 ? '#D9D9D9' : null; },
                                paddingLeft: function() { return 3.5; },
                                paddingRight: function() { return 3.5; },
                                paddingTop: function(i) { return i === 0 ? 4.5 : 3; },
                                paddingBottom: function(i) { return i === 0 ? 4.5 : 3; }
                            }
                        }
                    ],
                    styles: {
                        th: { bold: true, fontSize: 8, color: '#000000', fillColor: '#D9D9D9' }
                    },
                    defaultStyle: { fontSize: 7.5, color: '#000000' }
                };

                // Full black box borders on header row; subtle bottom row divider only on body rows
                docDef.content[0].table.body[0] = docDef.content[0].table.body[0].map(function(cell) {
                    return Object.assign({}, cell, { border: [true, true, true, true] });
                });
                for (let r = 1; r < docDef.content[0].table.body.length; r++) {
                    docDef.content[0].table.body[r] = docDef.content[0].table.body[r].map(function(cell) {
                        return Object.assign({}, cell, { border: [false, false, false, true] });
                    });
                }

                pdfMake.createPdf(docDef).download(res.filename || filename);
            }).fail(function() {
                Toast.fire({ icon: 'error', title: 'Gagal membuat PDF. Silakan coba lagi.' });
            });
        }
    };
}

window.filterTbhByPlate = function(plate) {
    $('#tireBatteryTable').DataTable().search(plate).draw();
};

$(document).ready(function() {
    const typeVal = @js($type);

    $('.select2-tbh-nopol').select2({
        placeholder: 'Pilih 1 atau banyak nomor polisi...',
        allowClear: true,
        closeOnSelect: false,
        ajax: {
            url: "{{ route('maintenance.history.tire_battery.plates') }}",
            dataType: 'json',
            delay: 250,
            data: function(params) {
                return { q: params.term || '', type: typeVal };
            },
            processResults: function(data) {
                return { results: data };
            },
            cache: true
        }
    }).on('change', function() {
        const vals = $(this).val() || [];
        const alpineData = Alpine.$data(document.querySelector('[x-data="tireBatteryPage()"]'));
        alpineData.nomorPolisiFilters = Array.isArray(vals) ? vals : (vals ? [vals] : []);
        alpineData.reloadTable();
    });

    $('#tbh_start_date').daterangepicker({
        singleDatePicker: true,
        autoUpdateInput: false,
        showDropdowns: true,
        locale: { cancelLabel: 'Clear', format: 'DD-MM-YYYY' }
    }, function(start) {
        const alpineData = Alpine.$data(document.querySelector('[x-data="tireBatteryPage()"]'));
        alpineData.startDate = start.format('YYYY-MM-DD');
        alpineData.startDateDisplay = start.format('DD-MM-YYYY');
    });

    $('#tbh_end_date').daterangepicker({
        singleDatePicker: true,
        autoUpdateInput: false,
        showDropdowns: true,
        locale: { cancelLabel: 'Clear', format: 'DD-MM-YYYY' }
    }, function(start) {
        const alpineData = Alpine.$data(document.querySelector('[x-data="tireBatteryPage()"]'));
        alpineData.endDate = start.format('YYYY-MM-DD');
        alpineData.endDateDisplay = start.format('DD-MM-YYYY');
    });

    $('#tbh_start_date, #tbh_end_date').on('apply.daterangepicker', function(ev, picker) {
        $(this).val(picker.startDate.format('DD-MM-YYYY'));
        const alpineData = Alpine.$data(document.querySelector('[x-data="tireBatteryPage()"]'));
        if (ev.target.id === 'tbh_start_date') {
            alpineData.startDate = picker.startDate.format('YYYY-MM-DD');
            alpineData.startDateDisplay = picker.startDate.format('DD-MM-YYYY');
        } else {
            alpineData.endDate = picker.startDate.format('YYYY-MM-DD');
            alpineData.endDateDisplay = picker.startDate.format('DD-MM-YYYY');
        }
    }).on('cancel.daterangepicker', function(ev) {
        $(this).val('');
        const alpineData = Alpine.$data(document.querySelector('[x-data="tireBatteryPage()"]'));
        if (ev.target.id === 'tbh_start_date') {
            alpineData.startDate = '';
            alpineData.startDateDisplay = '';
        } else {
            alpineData.endDate = '';
            alpineData.endDateDisplay = '';
        }
    });
});
</script>
@endsection
