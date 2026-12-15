@extends('layouts.app')

@section('content')
<div x-data="batchProductExportPage()" x-init="init()" class="bg-white dark:bg-slate-900 rounded-3xl shadow-sm border border-slate-100 dark:border-slate-800 overflow-hidden theme-transition mb-6">
    <!-- Header -->
    <div class="p-6 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/50 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex items-center gap-3">
                <div class="p-2.5 bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 rounded-2xl border border-indigo-100 dark:border-indigo-900/50">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 flex items-center gap-3">
                        Batch Export Model / Produk Mobil
                        <span x-show="selectedModels.length > 0" x-cloak class="text-xs font-semibold px-2.5 py-1 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                            <span x-text="selectedModels.length"></span> Model Terpilih
                        </span>
                    </h1>
                    <p class="text-slate-500 dark:text-slate-400 text-sm mt-0.5">Export data riwayat maintenance berdasarkan model / lot serial produk mobil (Excel & PDF)</p>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('partials.last-sync-badge')
            <a href="{{ route('maintenance.batch.export') }}" class="px-4 py-2 text-sm font-medium text-slate-600 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl transition-colors shadow-sm flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
                Ke Batch Kendaraan
            </a>
            <a href="{{ route('maintenance.vehicle.transactions') }}" class="px-4 py-2 text-sm font-medium text-slate-600 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl transition-colors shadow-sm flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Ke Maintenance History
            </a>
        </div>
    </div>

    <div class="p-6">
        <!-- Filter Card -->
        <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-4 md:p-6 mb-6 shadow-sm">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                <!-- Select2 Multi-Model Search (Recommendation Bar) -->
                <div class="md:col-span-2 lg:col-span-2">
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                        <label for="batch_model_select" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                            Pilih Model / Produk Mobil (Ketik untuk rekomendasi)
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="showBulkInput = !showBulkInput" class="text-indigo-600 dark:text-indigo-400 hover:underline normal-case font-medium text-xs flex items-center gap-1">
                                <span x-text="showBulkInput ? 'Tutup Tempel' : '+ Tempel Model'"></span>
                            </button>
                        </div>
                    </div>
                    <div class="w-full">
                        <select id="batch_model_select" class="w-full select2-batch-model" multiple="multiple" style="width: 100%;">
                        </select>
                    </div>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-1.5">
                        Ketik model (contoh: <span class="font-mono text-indigo-500">BV</span>, <span class="font-mono text-indigo-500">AVZ</span>, <span class="font-mono text-indigo-500">GRAN MAX</span>), klik saran yang muncul untuk menambahkannya.
                    </p>

                    <!-- Collapsible Quick Paste Area -->
                    <div x-show="showBulkInput" x-cloak x-transition class="mt-3 p-4 bg-slate-50 dark:bg-slate-900 border-2 border-slate-200 dark:border-slate-700 rounded-xl">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Tempel beberapa model sekaligus (pisahkan dengan koma atau baris baru):
                        </label>
                        <textarea x-model="bulkInputText" rows="2" class="w-full text-xs font-mono p-2.5 rounded-lg border-2 border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500" placeholder="[TYT-AVZG15-AT-B] TOYOTA ALL NEW AVANZA, [DHT-GMAXMB13-MT-B] DAIHATSU GRAN MAX"></textarea>
                        <div class="flex justify-end gap-2 mt-2">
                            <button type="button" @click="applyBulkInput()" class="px-3.5 py-1.5 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors shadow-sm">
                                Tambahkan ke Pilihan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Date Range Filters -->
                <div>
                    <label for="batch_start_date" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-2 uppercase tracking-wider">Start Date (Opsional)</label>
                    <div class="relative w-full">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        </div>
                        <input type="text" x-model="startDateDisplay" id="batch_start_date" class="pl-9 w-full text-sm border-2 border-slate-300 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors h-11 shadow-sm" autocomplete="off" placeholder="DD-MM-YYYY">
                    </div>
                </div>

                <div>
                    <label for="batch_end_date" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-2 uppercase tracking-wider">End Date (Opsional)</label>
                    <div class="relative w-full">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        </div>
                        <input type="text" x-model="endDateDisplay" id="batch_end_date" class="pl-9 w-full text-sm border-2 border-slate-300 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors h-11 shadow-sm" autocomplete="off" placeholder="DD-MM-YYYY">
                    </div>
                </div>
            </div>

            <!-- Options & Action Buttons -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                <div class="flex items-center gap-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-600 dark:text-slate-300">
                        <input type="checkbox" x-model="withTanggalUpdate" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                        <span>Sertakan Tanggal Update Spareparts (khusus Detail Excel)</span>
                    </label>
                </div>
                <div class="flex items-center gap-3 w-full sm:w-auto justify-end">
                    <button type="button" @click="clearAll()" 
                            :disabled="selectedModels.length === 0 && !startDate && !endDate"
                            class="h-[40px] px-5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 border-2 border-slate-300 dark:border-slate-600 rounded-xl font-bold uppercase tracking-wider text-xs transition-colors flex items-center gap-2 shadow-sm disabled:opacity-40 disabled:cursor-not-allowed">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- KPI Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm">
                <div class="text-xs font-bold text-slate-400 dark:text-slate-400 uppercase tracking-wider mb-1">Total Model Dipilih</div>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 font-mono" x-text="selectedModels.length"></div>
                <div class="text-[11px] text-slate-400 mt-1">Varian produk mobil terpilih</div>
            </div>

            <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm">
                <div class="text-xs font-bold text-slate-400 dark:text-slate-400 uppercase tracking-wider mb-1">Unit Ada Maintenance</div>
                <div class="text-2xl font-black text-slate-800 dark:text-slate-100 flex items-baseline gap-1.5 font-mono">
                    <span x-text="previewData?.totalVehiclesWithJobs ?? 0"></span>
                    <span class="text-xs font-normal text-slate-400 font-sans" x-show="previewData?.totalVehicles">/ <span x-text="previewData?.totalVehicles"></span> unit armada</span>
                </div>
                <div class="text-[11px] text-slate-400 mt-1">Kendaraan yang memiliki riwayat service</div>
            </div>

            <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm">
                <div class="text-xs font-bold text-slate-400 dark:text-slate-400 uppercase tracking-wider mb-1">Total Transaksi Job</div>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 font-mono" x-text="previewData?.totalTransactions ?? 0"></div>
                <div class="text-[11px] text-slate-400 mt-1">Riwayat perawatan selesai</div>
            </div>

            <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-5 shadow-sm">
                <div class="text-xs font-bold text-slate-400 dark:text-slate-400 uppercase tracking-wider mb-1">Estimasi Total Biaya</div>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 font-mono whitespace-nowrap" x-text="previewData?.grandTotalFormatted ?? 'Rp 0'"></div>
                <div class="text-[11px] text-slate-400 mt-1" x-text="'Subtotal: ' + (previewData?.subtotalCostFormatted ?? 'Rp 0') + ' | PPN: ' + (previewData?.totalTaxFormatted ?? 'Rp 0')"></div>
            </div>
        </div>

        <!-- Export Action Bar -->
        <div class="bg-slate-50 dark:bg-slate-800/80 border-2 border-slate-200 dark:border-slate-700 rounded-2xl p-4 mb-6 flex flex-wrap items-center justify-between gap-3 shadow-xs">
            <div class="flex items-center gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Download Report:</span>
                <span class="text-xs text-slate-400" x-show="selectedModels.length === 0">(Pilih minimal 1 model untuk mengunduh)</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Matrix Cost Analysis (Item per Column & Asuransi Separation) -->
                <button type="button" @click="exportMatrixXLSX()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 border border-amber-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download Matrix Biaya Per Kolom Item (Ban, Oli, Rem, dll) & Pisah Asuransi Mandiri (Excel 3 Sheet)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Matrix Analisis Item (Excel)
                </button>

                <span class="w-[1px] h-6 bg-slate-300 dark:bg-slate-600 mx-1"></span>

                <!-- Summary Exports -->
                <button type="button" @click="exportSummaryXLSX()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-indigo-600 hover:bg-indigo-700 border border-indigo-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download Ringkasan 1 Baris Per Model (Excel)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Summary XLSX
                </button>

                <button type="button" @click="exportSummaryPDF()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-purple-600 hover:bg-purple-700 border border-purple-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download Ringkasan Model (PDF)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                    Summary PDF
                </button>

                <span class="w-[1px] h-6 bg-slate-300 dark:bg-slate-600 mx-1"></span>

                <!-- Detail Exports -->
                <button type="button" @click="exportXLSX()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 border border-emerald-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download Semua Transaksi (Excel)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Detail XLSX
                </button>

                <button type="button" @click="exportCSV()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-teal-600 hover:bg-teal-700 border border-teal-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    CSV
                </button>

                <button type="button" @click="exportPDF(true)" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-rose-600 hover:bg-rose-700 border border-rose-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                    Detail PDF
                </button>

                <button type="button" @click="exportPDF(false)" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-slate-700 dark:text-slate-200 bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 border border-slate-300 dark:border-slate-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="PDF untuk bengkel (tanpa kolom harga)">
                    PDF Tanpa Harga
                </button>
            </div>
        </div>

        <!-- Preview Table -->
        <div class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden shadow-sm">
            <div class="p-4 border-b-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 flex justify-between items-center">
                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider flex items-center gap-2">
                    Daftar Model / Produk Terpilih
                    <span x-show="selectedModels.length > 0" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400" x-text="'(' + selectedModels.length + ' model)'"></span>
                </h3>
                <span x-show="loading" class="text-xs text-indigo-500 flex items-center gap-1.5 font-bold">
                    <svg class="animate-spin h-3.5 w-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Memuat metrik...
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-200 font-bold uppercase tracking-wider text-[11px] border-b-2 border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-3.5 px-3 w-12 text-center">No</th>
                            <th class="py-3.5 px-4 min-w-[260px]">Model / Produk Mobil</th>
                            <th class="py-3.5 px-4 text-center whitespace-nowrap min-w-[120px]">Unit Kendaraan</th>
                            <th class="py-3.5 px-4 min-w-[180px]">Sampel Plat Nomor</th>
                            <th class="py-3.5 px-4 text-center whitespace-nowrap min-w-[100px]">Transaksi Job</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap min-w-[150px]">Subtotal Biaya</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap min-w-[130px]">Estimasi PPN</th>
                            <th class="py-3.5 px-4 text-right whitespace-nowrap min-w-[160px]">Grand Total</th>
                            <th class="py-3.5 px-3 text-center w-14">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/60">
                        <template x-for="(item, index) in previewData?.models || []" :key="item.model">
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="py-3.5 px-3 text-center text-slate-400 font-bold" x-text="index + 1"></td>
                                <td class="py-3.5 px-4">
                                    <span class="font-bold text-slate-800 dark:text-slate-100" x-text="item.model"></span>
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span class="font-bold px-2.5 py-1 rounded-full bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800" x-text="(item.vehicles_with_jobs ?? 0) + ' unit'"></span>
                                    <div class="text-[10px] text-slate-400 mt-0.5" x-text="'dari ' + item.vehicle_count + ' armada'"></div>
                                </td>
                                <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400 font-mono text-[11px] truncate max-w-xs" x-text="item.sample_plates || '-'"></td>
                                <td class="py-3.5 px-4 text-center font-bold text-slate-800 dark:text-slate-200 whitespace-nowrap" x-text="item.transaction_count"></td>
                                <td class="py-3.5 px-4 text-right font-medium text-slate-700 dark:text-slate-300 whitespace-nowrap font-mono tabular-nums" x-text="item.total_cost_formatted"></td>
                                <td class="py-3.5 px-4 text-right text-slate-500 dark:text-slate-400 whitespace-nowrap font-mono tabular-nums" x-text="item.total_tax_formatted"></td>
                                <td class="py-3.5 px-4 text-right font-black text-rose-600 dark:text-rose-400 whitespace-nowrap font-mono tabular-nums" x-text="item.grand_total_formatted"></td>
                                <td class="py-3.5 px-3 text-center">
                                    <button type="button" @click="removeModel(item.model)" 
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors"
                                            title="Hapus dari daftar">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>
                                </td>
                            </tr>
                        </template>

                        <tr x-show="!previewData || (previewData.models && previewData.models.length === 0)">
                            <td colspan="9" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <svg class="w-8 h-8 text-slate-300 dark:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                    <span>Belum ada model/produk mobil yang dipilih. Ketik kata kunci di kotak atas untuk memilih model.</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot x-show="previewData && previewData.models && previewData.models.length > 0" class="bg-slate-100 dark:bg-slate-900 font-bold text-slate-800 dark:text-slate-100 border-t-2 border-slate-300 dark:border-slate-700">
                        <tr>
                            <td colspan="2" class="py-4 px-4 uppercase tracking-wider text-xs font-black text-slate-700 dark:text-slate-200 whitespace-nowrap">Total Keseluruhan</td>
                            <td class="py-4 px-4 text-center font-bold whitespace-nowrap" x-text="(previewData?.totalVehiclesWithJobs ?? 0) + ' unit'"></td>
                            <td class="py-4 px-4"></td>
                            <td class="py-4 px-4 text-center font-bold whitespace-nowrap" x-text="previewData?.totalTransactions ?? 0"></td>
                            <td class="py-4 px-4 text-right font-mono font-bold text-xs whitespace-nowrap tabular-nums text-slate-700 dark:text-slate-300" x-text="previewData?.subtotalCostFormatted ?? 'Rp 0'"></td>
                            <td class="py-4 px-4 text-right font-mono font-bold text-xs whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400" x-text="previewData?.totalTaxFormatted ?? 'Rp 0'"></td>
                            <td class="py-4 px-4 text-right font-mono font-black text-sm whitespace-nowrap tabular-nums text-rose-600 dark:text-rose-400" x-text="previewData?.grandTotalFormatted ?? 'Rp 0'"></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    <!-- Select2 CSS & JS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- DateRangePicker CSS & JS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    <script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>

    <!-- pdfMake -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

    <style>
        [x-cloak] { display: none !important; }

        /* Select2 Full Width & High Contrast Border */
        .select2-container {
            width: 100% !important;
        }

        .select2-container--default .select2-selection--multiple {
            border: 2px solid #94a3b8 !important;
            background-color: #ffffff !important;
            min-height: 3rem !important;
            border-radius: 0.75rem !important;
            padding: 0.35rem 0.5rem !important;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.08) !important;
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 0.35rem !important;
            cursor: text !important;
            transition: all 0.2s ease-in-out !important;
        }

        .select2-container--default.select2-container--focus .select2-selection--multiple,
        .select2-container--default.select2-container--open .select2-selection--multiple {
            border-color: #6366f1 !important;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.3) !important;
            outline: none !important;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #e0e7ff !important;
            border: 1px solid #c7d2fe !important;
            color: #3730a3 !important;
            font-weight: 700 !important;
            font-family: inherit !important;
            font-size: 0.75rem !important;
            border-radius: 0.5rem !important;
            padding: 0.25rem 0.6rem !important;
            margin: 2px !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.25rem !important;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #4f46e5 !important;
            font-weight: bold !important;
            margin-right: 0.35rem !important;
            border: none !important;
            background: transparent !important;
            cursor: pointer !important;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #dc2626 !important;
        }

        .select2-container--default .select2-search--inline .select2-search__field {
            font-size: 0.875rem !important;
            margin-top: 0 !important;
            color: #1e293b !important;
            min-width: 180px !important;
        }

        /* Dark Mode High Contrast Overrides */
        .dark .select2-container--default .select2-selection--multiple {
            border: 2px solid #64748b !important;
            background-color: #0f172a !important;
            color: #f8fafc !important;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.4) !important;
        }

        .dark .select2-container--default.select2-container--focus .select2-selection--multiple,
        .dark .select2-container--default.select2-container--open .select2-selection--multiple {
            border-color: #818cf8 !important;
            box-shadow: 0 0 0 3px rgba(129, 140, 248, 0.45) !important;
        }

        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background-color: #312e81 !important;
            border: 1px solid #818cf8 !important;
            color: #e0e7ff !important;
        }

        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #a5b4fc !important;
        }

        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #f87171 !important;
        }

        .dark .select2-container--default .select2-search--inline .select2-search__field {
            color: #f8fafc !important;
        }

        .select2-dropdown {
            border: 2px solid #6366f1 !important;
            border-radius: 0.75rem !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3) !important;
            background-color: #ffffff !important;
            font-size: 0.8125rem !important;
            overflow: hidden !important;
            z-index: 99999 !important;
        }

        .dark .select2-dropdown {
            border-color: #818cf8 !important;
            background-color: #1e293b !important;
        }

        .select2-results__option {
            padding: 0.65rem 1rem !important;
            color: #1e293b !important;
            border-bottom: 1px solid #f1f5f9;
        }

        .dark .select2-results__option {
            color: #cbd5e1 !important;
            border-bottom: 1px solid #334155;
        }

        .dark .select2-results__option:hover {
            background-color: rgba(79, 70, 229, 0.3) !important;
        }

        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #4f46e5 !important;
            color: #ffffff !important;
        }

        .dark .select2-container--default .select2-results__option--selected {
            background-color: #334155 !important;
        }
    </style>

    <script>
    function batchProductExportPage() {
        return {
            selectedModels: [],
            startDate: '',
            endDate: '',
            startDateDisplay: '',
            endDateDisplay: '',
            withTanggalUpdate: false,
            showBulkInput: false,
            bulkInputText: '',
            showQuickSearch: false,
            quickSearchQuery: '',
            quickSuggestions: [],
            quickLoading: false,
            loading: false,
            exporting: false,
            previewData: null,

            init() {
                let self = this;
                window._batchProductExportInstance = self;

                const setupSelect2 = (retries = 30) => {
                    if (typeof $ !== 'undefined' && typeof $.fn.select2 !== 'undefined') {
                        const $select = $('#batch_model_select');
                        if (!$select.hasClass('select2-hidden-accessible')) {
                            $select.select2({
                                width: '100%',
                                placeholder: 'Ketik model untuk cari rekomendasi (contoh: BV, AVZ, TYT, XPANDER)...',
                                allowClear: true,
                                multiple: true,
                                ajax: {
                                    url: "{{ route('maintenance.model_mobil.search') }}",
                                    dataType: 'json',
                                    delay: 200,
                                    data: function(params) {
                                        return { q: params.term || '' };
                                    },
                                    processResults: function(data) {
                                        return { results: data };
                                    },
                                    cache: true
                                }
                            }).on('change', function() {
                                let vals = $(this).val() || [];
                                self.selectedModels = vals;
                                if (vals.length > 0) {
                                    self.fetchPreview();
                                } else {
                                    self.previewData = null;
                                }
                            });

                            // Immediate recommendations on focus/click
                            $select.on('select2:open', function () {
                                let searchField = document.querySelector('.select2-container--open .select2-search__field');
                                if (searchField && !searchField.value) {
                                    $select.data('select2').results.query({ term: '' });
                                }
                            });

                            $select.show();
                        }
                    } else if (retries > 0) {
                        setTimeout(() => setupSelect2(retries - 1), 60);
                    }
                };

                $(document).ready(function() {
                    setupSelect2();

                    // Initialize Datepickers
                    if (typeof $.fn.daterangepicker !== 'undefined') {
                        $('#batch_start_date').daterangepicker({
                            singleDatePicker: true,
                            autoUpdateInput: false,
                            locale: { format: 'DD-MM-YYYY' }
                        }).on('apply.daterangepicker', function(ev, picker) {
                            self.startDate = picker.startDate.format('YYYY-MM-DD');
                            self.startDateDisplay = picker.startDate.format('DD-MM-YYYY');
                            if (self.selectedModels.length > 0) self.fetchPreview();
                        });

                        $('#batch_end_date').daterangepicker({
                            singleDatePicker: true,
                            autoUpdateInput: false,
                            locale: { format: 'DD-MM-YYYY' }
                        }).on('apply.daterangepicker', function(ev, picker) {
                            self.endDate = picker.startDate.format('YYYY-MM-DD');
                            self.endDateDisplay = picker.startDate.format('DD-MM-YYYY');
                            if (self.selectedModels.length > 0) self.fetchPreview();
                        });
                    }
                });
            },

            fetchQuickSuggestions() {
                let q = this.quickSearchQuery.trim();
                this.quickLoading = true;
                let self = this;
                $.ajax({
                    url: "{{ route('maintenance.model_mobil.search') }}",
                    data: { q: q },
                    success: function(res) {
                        self.quickSuggestions = res || [];
                    },
                    complete: function() {
                        self.quickLoading = false;
                    }
                });
            },

            toggleModelSelection(model) {
                let current = [...this.selectedModels];
                let idx = current.indexOf(model);
                if (idx > -1) {
                    current.splice(idx, 1);
                } else {
                    current.push(model);
                }
                this.updateSelect2(current);
            },

            selectAllSuggestions() {
                let current = [...this.selectedModels];
                this.quickSuggestions.forEach(item => {
                    if (!current.includes(item.id)) {
                        current.push(item.id);
                    }
                });
                this.updateSelect2(current);
            },

            updateSelect2(newModels) {
                this.selectedModels = newModels;
                let $select = $('#batch_model_select');
                newModels.forEach(m => {
                    if ($select.find("option[value='" + m + "']").length === 0) {
                        let newOption = new Option(m, m, true, true);
                        $select.append(newOption);
                    }
                });
                $select.val(newModels).trigger('change');
            },

            applyBulkInput() {
                if (!this.bulkInputText.trim()) return;
                let lines = this.bulkInputText.split(/[\r\n,;]+/);
                let current = [...this.selectedModels];
                lines.forEach(l => {
                    let cleaned = l.trim();
                    if (cleaned && !current.includes(cleaned)) {
                        current.push(cleaned);
                    }
                });
                this.bulkInputText = '';
                this.showBulkInput = false;
                this.updateSelect2(current);
            },

            removeModel(model) {
                let current = this.selectedModels.filter(m => m !== model);
                this.updateSelect2(current);
            },

            clearAll() {
                this.selectedModels = [];
                this.startDate = '';
                this.endDate = '';
                this.startDateDisplay = '';
                this.endDateDisplay = '';
                this.quickSuggestions = [];
                this.quickSearchQuery = '';
                this.previewData = null;
                $('#batch_model_select').val(null).trigger('change');
            },

            fetchPreview() {
                if (this.selectedModels.length === 0) {
                    this.previewData = null;
                    return;
                }
                this.loading = true;
                let self = this;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.preview') }}",
                    data: {
                        models: self.selectedModels,
                        start_date: self.startDate,
                        end_date: self.endDate
                    },
                    success: function(res) {
                        if (res.success) {
                            self.previewData = res;
                        }
                    },
                    error: function(err) {
                        console.error('Preview error', err);
                    },
                    complete: function() {
                        self.loading = false;
                    }
                });
            },

            exportSummaryXLSX() {
                this.triggerDownload('xlsx', 'summary');
            },

            exportSummaryPDF() {
                if (this.selectedModels.length === 0) return;
                let self = this;
                this.exporting = true;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.download') }}",
                    data: {
                        models: self.selectedModels,
                        start_date: self.startDate,
                        end_date: self.endDate,
                        format: 'json',
                        type: 'summary'
                    },
                    success: function(res) {
                        self.generateSummaryPDFReport(res);
                    },
                    error: function(err) {
                        alert('Gagal mengambil data untuk Ringkasan PDF.');
                        console.error(err);
                    },
                    complete: function() {
                        self.exporting = false;
                    }
                });
            },

            exportMatrixXLSX() {
                this.triggerDownload('xlsx', 'matrix');
            },

            exportXLSX() {
                this.triggerDownload('xlsx', 'detail');
            },

            exportCSV() {
                this.triggerDownload('csv', 'detail');
            },

            triggerDownload(format, type = 'detail') {
                if (this.selectedModels.length === 0) return;
                let form = document.createElement('form');
                form.method = 'GET';
                form.action = "{{ route('maintenance.batch.export.product.download') }}";
                form.style.display = 'none';

                let inputModels = document.createElement('input');
                inputModels.type = 'hidden';
                inputModels.name = 'models';
                inputModels.value = this.selectedModels.join('|||');
                form.appendChild(inputModels);

                if (this.startDate) {
                    let inputStart = document.createElement('input');
                    inputStart.type = 'hidden';
                    inputStart.name = 'start_date';
                    inputStart.value = this.startDate;
                    form.appendChild(inputStart);
                }

                if (this.endDate) {
                    let inputEnd = document.createElement('input');
                    inputEnd.type = 'hidden';
                    inputEnd.name = 'end_date';
                    inputEnd.value = this.endDate;
                    form.appendChild(inputEnd);
                }

                let inputFormat = document.createElement('input');
                inputFormat.type = 'hidden';
                inputFormat.name = 'format';
                inputFormat.value = format;
                form.appendChild(inputFormat);

                let inputType = document.createElement('input');
                inputType.type = 'hidden';
                inputType.name = 'type';
                inputType.value = type;
                form.appendChild(inputType);

                if (this.withTanggalUpdate) {
                    let inputTgl = document.createElement('input');
                    inputTgl.type = 'hidden';
                    inputTgl.name = 'with_tanggal_update';
                    inputTgl.value = '1';
                    form.appendChild(inputTgl);
                }

                document.body.appendChild(form);
                form.submit();
                setTimeout(() => form.remove(), 1000);
            },

            exportPDF(includePrice = true) {
                if (this.selectedModels.length === 0) return;
                let self = this;
                this.exporting = true;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.download') }}",
                    data: {
                        models: self.selectedModels,
                        start_date: self.startDate,
                        end_date: self.endDate,
                        format: 'json',
                        type: 'detail'
                    },
                    success: function(res) {
                        self.generateDetailPDFReport(res, includePrice);
                    },
                    error: function(err) {
                        alert('Gagal mengambil data untuk Detail PDF.');
                        console.error(err);
                    },
                    complete: function() {
                        self.exporting = false;
                    }
                });
            },

            generateSummaryPDFReport(data) {
                let body = [];
                body.push([
                    { text: 'No', style: 'tableHeader', alignment: 'center' },
                    { text: 'Model / Produk Mobil', style: 'tableHeader' },
                    { text: 'Unit Kendaraan', style: 'tableHeader', alignment: 'center' },
                    { text: 'Transaksi Job', style: 'tableHeader', alignment: 'center' },
                    { text: 'Total Biaya (Rp)', style: 'tableHeader', alignment: 'right' },
                    { text: 'Total PPN (Rp)', style: 'tableHeader', alignment: 'right' },
                    { text: 'Grand Total (Rp)', style: 'tableHeader', alignment: 'right' }
                ]);

                let rows = data.summaryRows || [];
                rows.forEach((r, idx) => {
                    let bg = (idx % 2 === 1) ? '#f8fafc' : '#ffffff';
                    body.push([
                        { text: (idx + 1).toString(), alignment: 'center', fillColor: bg },
                        { text: r.model, bold: true, fillColor: bg },
                        { text: r.vehicle_count.toString() + ' unit', alignment: 'center', fillColor: bg },
                        { text: r.job_count.toString(), alignment: 'center', fillColor: bg },
                        { text: r.cost_formatted, alignment: 'right', fillColor: bg },
                        { text: r.tax_formatted, alignment: 'right', fillColor: bg },
                        { text: r.grand_total_formatted, alignment: 'right', bold: true, fillColor: bg }
                    ]);
                });

                body.push([
                    { text: 'TOTAL', colSpan: 2, bold: true, fillColor: '#e2e8f0', alignment: 'center' },
                    {},
                    { text: data.totalVehicles + ' unit', bold: true, fillColor: '#e2e8f0', alignment: 'center' },
                    { text: data.totalJobs.toString(), bold: true, fillColor: '#e2e8f0', alignment: 'center' },
                    { text: data.overallCostFormatted, bold: true, fillColor: '#e2e8f0', alignment: 'right' },
                    { text: data.overallTaxFormatted, bold: true, fillColor: '#e2e8f0', alignment: 'right' },
                    { text: data.overallGrandFormatted, bold: true, fillColor: '#e2e8f0', alignment: 'right', color: '#b91c1c' }
                ]);

                let docDefinition = {
                    pageSize: 'A4',
                    pageOrientation: 'landscape',
                    pageMargins: [25, 25, 25, 25],
                    content: [
                        { text: 'RINGKASAN BATCH MAINTENANCE MODEL MOBIL', fontSize: 15, bold: true, color: '#1e293b', alignment: 'center' },
                        { text: 'Periode: ' + (data.startDate || 'Semua') + ' s/d ' + (data.endDate || 'Semua') + ' | Dicetak: ' + data.generatedAt, fontSize: 8, color: '#64748b', alignment: 'center', margin: [0, 3, 0, 15] },
                        {
                            table: {
                                headerRows: 1,
                                widths: [25, '*', 70, 70, 95, 80, 100],
                                body: body
                            },
                            layout: {
                                hLineWidth: () => 0.5,
                                vLineWidth: () => 0.5,
                                hLineColor: () => '#cbd5e1',
                                vLineColor: () => '#cbd5e1'
                            }
                        }
                    ],
                    styles: {
                        tableHeader: {
                            bold: true,
                            fontSize: 9,
                            color: '#ffffff',
                            fillColor: '#1e293b',
                            margin: [0, 4, 0, 4]
                        }
                    },
                    defaultStyle: { fontSize: 8 }
                };

                pdfMake.createPdf(docDefinition).download('Batch_Summary_Model_' + moment().format('YYYYMMDD_HHmmss') + '.pdf');
            },

            generateDetailPDFReport(data, includePrice) {
                let content = [];
                content.push({ text: 'LAPORAN DETAIL BATCH MAINTENANCE MODEL MOBIL', fontSize: 15, bold: true, color: '#1e293b', alignment: 'center' });
                content.push({ text: 'Periode: ' + (data.startDate || 'Semua') + ' s/d ' + (data.endDate || 'Semua') + ' | Dicetak: ' + data.generatedAt, fontSize: 8, color: '#64748b', alignment: 'center', margin: [0, 3, 0, 15] });

                let models = data.modelsData || [];
                models.forEach((m, mIdx) => {
                    if (mIdx > 0) {
                        content.push({ text: '', pageBreak: 'before' });
                    }

                    content.push({
                        table: {
                            widths: ['*'],
                            body: [[
                                {
                                    fillColor: '#1e293b',
                                    margin: [8, 8, 8, 8],
                                    stack: [
                                        { text: m.model, bold: true, fontSize: 12, color: '#ffffff' },
                                        { text: 'Total Unit: ' + m.vehicle_count + ' unit | Total Transaksi: ' + m.job_count + (includePrice ? ' | Subtotal: ' + m.cost_formatted + ' | Grand Total: ' + m.grand_total_formatted : ''), fontSize: 9, color: '#94a3b8', margin: [0, 2, 0, 0] }
                                    ]
                                }
                            ]]
                        },
                        layout: 'noBorders',
                        margin: [0, 0, 0, 10]
                    });

                    let body = [];
                    let headers = [
                        { text: 'No Job', style: 'tableHeader' },
                        { text: 'Tanggal', style: 'tableHeader', alignment: 'center' },
                        { text: 'No Polisi', style: 'tableHeader', alignment: 'center' },
                        { text: 'KM', style: 'tableHeader', alignment: 'center' },
                        { text: 'Tipe', style: 'tableHeader', alignment: 'center' },
                        { text: 'Supplier', style: 'tableHeader' }
                    ];

                    if (includePrice) {
                        headers.push({ text: 'Biaya (Rp)', style: 'tableHeader', alignment: 'right' });
                        headers.push({ text: 'PPN (Rp)', style: 'tableHeader', alignment: 'right' });
                        headers.push({ text: 'Total (Rp)', style: 'tableHeader', alignment: 'right' });
                    }

                    body.push(headers);

                    (m.jobs || []).forEach((j, jIdx) => {
                        let bg = (jIdx % 2 === 1) ? '#f8fafc' : '#ffffff';
                        let row = [
                            { text: j.nomor_job, bold: true, fillColor: bg },
                            { text: j.tanggal_job, alignment: 'center', fillColor: bg },
                            { text: j.nomor_polisi, alignment: 'center', bold: true, fillColor: bg },
                            { text: j.posisi_km, alignment: 'center', fillColor: bg },
                            { text: j.tipe, alignment: 'center', fillColor: bg },
                            { text: j.supplier, fillColor: bg }
                        ];

                        if (includePrice) {
                            row.push({ text: j.harga_total_formatted, alignment: 'right', fillColor: bg });
                            row.push({ text: j.harga_pajak_formatted, alignment: 'right', fillColor: bg });
                            row.push({ text: j.grand_total_formatted, alignment: 'right', bold: true, fillColor: bg });
                        }

                        body.push(row);
                    });

                    let widths = includePrice ? [110, 55, 60, 45, 45, '*', 65, 55, 75] : [130, 65, 75, 55, 55, '*'];

                    content.push({
                        table: {
                            headerRows: 1,
                            widths: widths,
                            body: body
                        },
                        layout: {
                            hLineWidth: () => 0.5,
                            vLineWidth: () => 0.5,
                            hLineColor: () => '#cbd5e1',
                            vLineColor: () => '#cbd5e1'
                        },
                        margin: [0, 0, 0, 15]
                    });
                });

                let docDefinition = {
                    pageSize: 'A4',
                    pageOrientation: 'landscape',
                    pageMargins: [25, 25, 25, 25],
                    content: content,
                    styles: {
                        tableHeader: {
                            bold: true,
                            fontSize: 8,
                            color: '#ffffff',
                            fillColor: '#334155',
                            margin: [0, 3, 0, 3]
                        }
                    },
                    defaultStyle: { fontSize: 8 }
                };

                let filename = includePrice ? 'Batch_Detail_Model_' : 'Batch_Detail_Model_Tanpa_Harga_';
                pdfMake.createPdf(docDefinition).download(filename + moment().format('YYYYMMDD_HHmmss') + '.pdf');
            }
        };
    }
    </script>
@endsection
