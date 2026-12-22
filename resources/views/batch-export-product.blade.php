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
                    <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 flex items-center gap-3 flex-wrap">
                        Batch SVC — Export Model &amp; Kendaraan
                        <span x-show="activeSelectionCount() > 0" x-cloak class="text-xs font-semibold px-2.5 py-1 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                            <span x-text="activeSelectionCount()"></span>
                            <span x-text="mode === 'nopol' ? 'Kendaraan Terpilih' : 'Model Terpilih'"></span>
                        </span>
                    </h1>
                    <p class="text-slate-500 dark:text-slate-400 text-sm mt-0.5">Export analisis maintenance &amp; profil kendaraan SVC berdasarkan Model / Produk Mobil atau Nomor Polisi (Excel &amp; PDF)</p>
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
            <!-- Mode Switcher -->
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4 mb-4 border-b border-slate-200 dark:border-slate-700">
                <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-900 p-1 border border-slate-200 dark:border-slate-700">
                    <button type="button" @click="switchMode('model')"
                            :class="mode === 'model' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400'"
                            class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                        By Model / Produk
                        <span x-show="selectedModels.length > 0" x-cloak class="px-1.5 py-0.5 text-[10px] rounded-full bg-white/20" x-text="selectedModels.length"></span>
                    </button>
                    <button type="button" @click="switchMode('nopol')"
                            :class="mode === 'nopol' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400'"
                            class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0"></path></svg>
                        By Nomor Polisi (Search &amp; Import Excel)
                        <span x-show="selectedPlates.length > 0" x-cloak class="px-1.5 py-0.5 text-[10px] rounded-full bg-white/20" x-text="selectedPlates.length"></span>
                    </button>
                </div>
                <span class="text-[11px] text-slate-400 dark:text-slate-400">
                    <span x-show="mode === 'model'">Pilih 1 atau lebih model/produk mobil untuk melihat ringkasan, profil unit, dan matrix biaya.</span>
                    <span x-show="mode === 'nopol'" x-cloak>Cari nopol, tempel daftar, atau Import Excel (otomatis mendeteksi kolom Nopol / Lot Serial).</span>
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                <!-- MODE 1: Select2 Multi-Model Search -->
                <div class="md:col-span-2 lg:col-span-2" x-show="mode === 'model'">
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

                    <!-- Collapsible Quick Paste Area (Models) -->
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

                <!-- MODE 2: Select2 Multi-Nopol Search + Import Excel -->
                <div class="md:col-span-2 lg:col-span-2" x-show="mode === 'nopol'" x-cloak>
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                        <label for="batch_svc_nopol_select" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                            Pilih Nomor Polisi / Lot Serial (Ketik untuk rekomendasi)
                        </label>
                        <div class="flex items-center gap-2">
                            <input type="file" id="batch_svc_excel_input" accept=".xlsx,.xls,.csv" @change="handleExcelUpload($event)" class="hidden">
                            <button type="button" @click="$('#batch_svc_excel_input').click()"
                                    class="text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 font-semibold text-xs flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 transition-colors shadow-xs"
                                    title="Upload Excel/CSV (otomatis mendeteksi kolom Nopol / Lot Serial)">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path></svg>
                                <span>Import Excel</span>
                            </button>
                            <button type="button" @click="showPlateBulkInput = !showPlateBulkInput" class="text-indigo-600 dark:text-indigo-400 hover:underline normal-case font-medium text-xs flex items-center gap-1">
                                <span x-text="showPlateBulkInput ? 'Tutup Tempel' : '+ Tempel Nopol'"></span>
                            </button>
                        </div>
                    </div>
                    <div class="w-full">
                        <select id="batch_svc_nopol_select" class="w-full select2-batch-nopol" multiple="multiple" style="width: 100%;">
                        </select>
                    </div>
                    <!-- Notification Banner for Excel Import / Bulk Paste -->
                    <div x-show="uploadStatusMessage" x-cloak class="mt-2.5 p-3 text-xs rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-200 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between shadow-xs">
                        <div class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span x-text="uploadStatusMessage"></span>
                        </div>
                        <button type="button" @click="uploadStatusMessage = ''" class="text-emerald-600 hover:text-emerald-800 dark:hover:text-emerald-100 font-bold ml-2">&times;</button>
                    </div>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-1.5">
                        Ketik nopol (contoh: <span class="font-mono text-indigo-500">B1104HZR</span>, <span class="font-mono text-indigo-500">L 1022</span>) atau klik <span class="font-semibold text-emerald-500">Import Excel</span> untuk unggah daftar nopol sekaligus.
                    </p>

                    <!-- Collapsible Quick Paste Area (Plates) -->
                    <div x-show="showPlateBulkInput" x-cloak x-transition class="mt-3 p-4 bg-slate-50 dark:bg-slate-900 border-2 border-slate-200 dark:border-slate-700 rounded-xl">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Tempel beberapa nomor polisi sekaligus (pisahkan dengan koma, titik koma, atau baris baru):
                        </label>
                        <textarea x-model="plateBulkInputText" rows="2" class="w-full text-xs font-mono p-2.5 rounded-lg border-2 border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500" placeholder="B1104HZR, B1546HFB, B7969BDB"></textarea>
                        <div class="flex justify-end gap-2 mt-2">
                            <button type="button" @click="applyPlateBulkInput()" class="px-3.5 py-1.5 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors shadow-sm">
                                Tambahkan Nopol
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
                    <label x-show="mode === 'model'" class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-600 dark:text-slate-300">
                        <input type="checkbox" x-model="withTanggalUpdate" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                        <span>Sertakan Tanggal Update Spareparts (khusus Detail Excel)</span>
                    </label>
                    <span x-show="mode === 'nopol'" x-cloak class="text-xs text-slate-400 dark:text-slate-400">
                        Total Biaya Maintenance dihitung dari seluruh customer (kosongkan tanggal untuk All-Time).
                    </span>
                </div>
                <div class="flex items-center gap-3 w-full sm:w-auto justify-end">
                    <button type="button" @click="clearAll()"
                            :disabled="activeSelectionCount() === 0 && !startDate && !endDate"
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
                <div class="text-xs font-bold text-slate-400 dark:text-slate-400 uppercase tracking-wider mb-1"
                     x-text="mode === 'nopol' ? 'Total Kendaraan Dipilih' : 'Total Model Dipilih'"></div>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 font-mono" x-text="activeSelectionCount()"></div>
                <div class="text-[11px] text-slate-400 mt-1"
                     x-text="mode === 'nopol' ? 'Nomor polisi unik terpilih' : 'Varian produk mobil terpilih'"></div>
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
                <div class="text-[11px] text-slate-400 mt-1">Riwayat perawatan (seluruh customer)</div>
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
                <span class="text-xs text-slate-400" x-show="activeSelectionCount() === 0"
                      x-text="mode === 'nopol' ? '(Pilih minimal 1 nomor polisi untuk mengunduh)' : '(Pilih minimal 1 model untuk mengunduh)'"></span>
            </div>

            <!-- MODE 2 (BY NOPOL): Clean 2 buttons ONLY — Vehicle Profile & Cost Excel + PDF -->
            <div x-show="mode === 'nopol'" x-cloak class="flex flex-wrap items-center gap-2">
                <button type="button" @click="exportVehicleProfileXLSX()" :disabled="selectedPlates.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 border border-emerald-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download 12-Kolom Vehicle Profile & Total Biaya Maintenance (Excel)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Vehicle Profile &amp; Cost (Excel)
                </button>

                <button type="button" @click="exportSummaryPDF()" :disabled="selectedPlates.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-rose-600 hover:bg-rose-700 border border-rose-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download 12-Kolom Vehicle Profile & Total Biaya Maintenance (PDF)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                    Vehicle Profile &amp; Cost (PDF)
                </button>
            </div>

            <!-- MODE 1 (BY MODEL): Clean primary buttons + neat dropdown for extra formats -->
            <div x-show="mode === 'model'" class="flex flex-wrap items-center gap-2">
                <button type="button" @click="exportMatrixXLSX()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 border border-amber-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download Matrix Biaya Per Kolom Item (Ban, Oli, Rem, dll) & Pisah Asuransi Mandiri (Excel 6 Sheet)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Matrix Analisis Item (Excel)
                </button>

                <button type="button" @click="exportVehicleProfileXLSX()" :disabled="selectedModels.length === 0 || exporting"
                        class="h-[38px] px-4 text-xs font-bold rounded-xl text-white bg-sky-600 hover:bg-sky-700 border border-sky-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                        title="Download 12-Kolom Profil Kendaraan & Total Biaya per Unit untuk model terpilih (Excel)">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Vehicle Profile &amp; Cost (Excel)
                </button>

                <div class="relative" @click.outside="showMoreExports = false">
                    <button type="button" @click="showMoreExports = !showMoreExports" :disabled="selectedModels.length === 0 || exporting"
                            class="h-[38px] px-4 text-xs font-bold rounded-xl text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-700 hover:bg-slate-100 dark:hover:bg-slate-600 border border-slate-300 dark:border-slate-600 transition-colors shadow-sm flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed">
                        <span>Export Lainnya</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </button>
                    <div x-show="showMoreExports" x-cloak x-transition
                         class="absolute right-0 mt-2 w-48 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-xl py-1.5 z-40 text-xs">
                        <button type="button" @click="showMoreExports = false; exportSummaryXLSX()" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Summary Model (Excel)</button>
                        <button type="button" @click="showMoreExports = false; exportSummaryPDF()" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Summary Model (PDF)</button>
                        <div class="my-1 border-t border-slate-200 dark:border-slate-700"></div>
                        <button type="button" @click="showMoreExports = false; exportXLSX()" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Detail Transaksi (Excel)</button>
                        <button type="button" @click="showMoreExports = false; exportCSV()" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Detail Transaksi (CSV)</button>
                        <button type="button" @click="showMoreExports = false; exportPDF(true)" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Detail Transaksi (PDF)</button>
                        <button type="button" @click="showMoreExports = false; exportPDF(false)" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-medium">Detail PDF Tanpa Harga</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- PREVIEW TABLE: MODE 1 (BY MODEL — 100% PRESERVED) -->
        <div x-show="mode === 'model'" class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden shadow-sm">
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

                        <tr x-show="!previewData || !previewData.models || previewData.models.length === 0">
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

        <!-- PREVIEW TABLE: MODE 2 (BY NOPOL — 12-COLUMN VEHICLE PROFILE & ALL-CUSTOMER COST) -->
        <div x-show="mode === 'nopol'" x-cloak class="bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden shadow-sm">
            <div class="p-4 border-b-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 flex justify-between items-center">
                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider flex items-center gap-2">
                    Daftar Kendaraan Terpilih (Profil &amp; Total Biaya Maintenance)
                    <span x-show="selectedPlates.length > 0" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400" x-text="'(' + selectedPlates.length + ' kendaraan)'"></span>
                </h3>
                <span x-show="loading" class="text-xs text-indigo-500 flex items-center gap-1.5 font-bold">
                    <svg class="animate-spin h-3.5 w-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    Memuat data kendaraan...
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-200 font-bold uppercase tracking-wider text-[10px] border-b-2 border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-3 px-2.5 text-center w-10">No</th>
                            <th class="py-3 px-3 whitespace-nowrap">Lot Serial</th>
                            <th class="py-3 px-3 whitespace-nowrap">Internal Reference</th>
                            <th class="py-3 px-3 min-w-[200px]">Product (Jenis Mobil)</th>
                            <th class="py-3 px-2.5 text-center whitespace-nowrap">Tahun</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Tgl Penyerahan / Beli</th>
                            <th class="py-3 px-3 min-w-[180px]">Customer Latest</th>
                            <th class="py-3 px-3 min-w-[150px]">Sales Team</th>
                            <th class="py-3 px-3 min-w-[140px]">Lokasi Pemakaian</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Start Sewa</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">End Sewa</th>
                            <th class="py-3 px-3 text-right whitespace-nowrap">KM Start</th>
                            <th class="py-3 px-3 text-right whitespace-nowrap">Last KM</th>
                            <th class="py-3 px-3 text-center whitespace-nowrap">Tgl Last KM</th>
                            <th class="py-3 px-2.5 text-center whitespace-nowrap">Job</th>
                            <th class="py-3 px-3 text-right whitespace-nowrap">Biaya (DPP)</th>
                            <th class="py-3 px-3 text-right whitespace-nowrap">PPN</th>
                            <th class="py-3 px-3 text-right whitespace-nowrap">Grand Total</th>
                            <th class="py-3 px-2.5 text-center w-10">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/60">
                        <template x-for="(v, idx) in previewData?.vehicles || []" :key="v.input_plate + '_' + idx">
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/80 transition-colors">
                                <td class="py-3 px-2.5 text-center text-slate-400 font-bold" x-text="idx + 1"></td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="font-mono font-bold text-slate-800 dark:text-slate-100" x-text="v.lot_serial"></span>
                                    <span x-show="!v.exists" class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-300 font-semibold">Not Found</span>
                                </td>
                                <td class="py-3 px-3 font-mono text-[11px] whitespace-nowrap text-slate-500 dark:text-slate-400" x-text="v.internal_reference"></td>
                                <td class="py-3 px-3 text-[11px] font-medium text-slate-700 dark:text-slate-200" x-text="v.product"></td>
                                <td class="py-3 px-2.5 text-center font-mono whitespace-nowrap" x-text="v.tahun_mobil"></td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <span class="font-mono text-[11px]" x-text="v.tanggal_penyerahan_display"></span>
                                    <span x-show="v.tanggal_penyerahan_is_fallback" class="block text-[9px] text-amber-600 dark:text-amber-400" title="Tanggal Penyerahan kosong, otomatis menggunakan Tanggal Pembelian">(Tgl Beli)</span>
                                </td>
                                <td class="py-3 px-3 text-[11px] text-slate-700 dark:text-slate-200" x-text="v.customer_latest"></td>
                                <td class="py-3 px-3 text-[11px] text-slate-600 dark:text-slate-300" x-text="v.sales_team || '-'"></td>
                                <td class="py-3 px-3 text-[11px] text-slate-600 dark:text-slate-300" x-text="v.lokasi_pemakaian || '-'"></td>
                                <td class="py-3 px-3 text-center font-mono text-[11px] whitespace-nowrap" x-text="v.tgl_start_sewa_display"></td>
                                <td class="py-3 px-3 text-center font-mono text-[11px] whitespace-nowrap" x-text="v.tgl_end_sewa_display"></td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] whitespace-nowrap tabular-nums" x-text="v.km_start_sewa_formatted"></td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] font-semibold whitespace-nowrap tabular-nums text-indigo-600 dark:text-indigo-400" x-text="v.last_km_formatted"></td>
                                <td class="py-3 px-3 text-center font-mono text-[11px] whitespace-nowrap" x-text="v.tanggal_last_km_display"></td>
                                <td class="py-3 px-2.5 text-center font-bold whitespace-nowrap" x-text="v.transaction_count"></td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] whitespace-nowrap tabular-nums" x-text="v.total_cost_formatted"></td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400" x-text="v.total_tax_formatted"></td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] font-black whitespace-nowrap tabular-nums text-rose-600 dark:text-rose-400" x-text="v.grand_total_formatted"></td>
                                <td class="py-3 px-2.5 text-center">
                                    <button type="button" @click="removePlate(v.input_plate)"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors"
                                            title="Hapus dari daftar">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </button>
                                </td>
                            </tr>
                        </template>

                        <tr x-show="!previewData || !previewData.vehicles || previewData.vehicles.length === 0">
                            <td colspan="19" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <svg class="w-8 h-8 text-slate-300 dark:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path></svg>
                                    <span>Belum ada nomor polisi yang dipilih. Ketik nopol di kotak atas, tempel daftar, atau klik <strong>Import Excel</strong>.</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot x-show="previewData && previewData.vehicles && previewData.vehicles.length > 0" class="bg-slate-100 dark:bg-slate-900 font-bold text-slate-800 dark:text-slate-100 border-t-2 border-slate-300 dark:border-slate-700">
                        <tr>
                            <td colspan="14" class="py-4 px-4 uppercase tracking-wider text-xs font-black text-slate-700 dark:text-slate-200 whitespace-nowrap">
                                Total Keseluruhan (<span x-text="previewData?.totalVehicles ?? 0"></span> Kendaraan)
                            </td>
                            <td class="py-4 px-2.5 text-center font-bold whitespace-nowrap" x-text="previewData?.totalTransactions ?? 0"></td>
                            <td class="py-4 px-3 text-right font-mono font-bold text-xs whitespace-nowrap tabular-nums" x-text="previewData?.subtotalCostFormatted ?? 'Rp 0'"></td>
                            <td class="py-4 px-3 text-right font-mono font-bold text-xs whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400" x-text="previewData?.totalTaxFormatted ?? 'Rp 0'"></td>
                            <td class="py-4 px-3 text-right font-mono font-black text-sm whitespace-nowrap tabular-nums text-rose-600 dark:text-rose-400" x-text="previewData?.grandTotalFormatted ?? 'Rp 0'"></td>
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

    <!-- SheetJS (Excel Import) -->
    <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>

    <!-- DateRangePicker CSS & JS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
    <script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>

    <!-- pdfMake -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

    <style>
        [x-cloak] { display: none !important; }

        .select2-container { width: 100% !important; }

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

        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover { color: #dc2626 !important; }
        .select2-container--default .select2-search--inline .select2-search__field { font-size: 0.875rem !important; margin-top: 0 !important; color: #1e293b !important; min-width: 180px !important; }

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
        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove { color: #a5b4fc !important; }
        .dark .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover { color: #f87171 !important; }
        .dark .select2-container--default .select2-search--inline .select2-search__field { color: #f8fafc !important; }

        .select2-dropdown {
            border: 2px solid #6366f1 !important;
            border-radius: 0.75rem !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3) !important;
            background-color: #ffffff !important;
            font-size: 0.8125rem !important;
            overflow: hidden !important;
            z-index: 99999 !important;
        }
        .dark .select2-dropdown { border-color: #818cf8 !important; background-color: #1e293b !important; }
        .select2-results__option { padding: 0.65rem 1rem !important; color: #1e293b !important; border-bottom: 1px solid #f1f5f9; }
        .dark .select2-results__option { color: #cbd5e1 !important; border-bottom: 1px solid #334155; }
        .dark .select2-results__option:hover { background-color: rgba(79, 70, 229, 0.3) !important; }
        .select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #4f46e5 !important; color: #ffffff !important; }
        .dark .select2-container--default .select2-results__option--selected { background-color: #334155 !important; }

        /* Dark Mode DateRangePicker overrides */
        .dark .daterangepicker {
            background-color: #0f172a !important;
            border: 1px solid #334155 !important;
            color: #e2e8f0 !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5) !important;
        }
        .dark .daterangepicker:before { border-bottom-color: #334155 !important; }
        .dark .daterangepicker:after { border-bottom-color: #0f172a !important; }
        .dark .daterangepicker .calendar-table { background-color: #0f172a !important; border-color: #1e293b !important; }
        .dark .daterangepicker .calendar-table th,
        .dark .daterangepicker .calendar-table td { color: #e2e8f0 !important; }
        .dark .daterangepicker td.off,
        .dark .daterangepicker td.off.in-range,
        .dark .daterangepicker td.off.start-date,
        .dark .daterangepicker td.off.end-date { background-color: #0f172a !important; color: #475569 !important; }
        .dark .daterangepicker td.available:hover,
        .dark .daterangepicker th.available:hover { background-color: #1e293b !important; color: #ffffff !important; }
        .dark .daterangepicker td.active,
        .dark .daterangepicker td.active:hover { background-color: #4f46e5 !important; color: #ffffff !important; }
        .dark .daterangepicker select.monthselect,
        .dark .daterangepicker select.yearselect { background-color: #1e293b !important; color: #f1f5f9 !important; border: 1px solid #475569 !important; border-radius: 0.375rem; }
        .dark .daterangepicker .drp-buttons { border-top-color: #334155 !important; }
        .dark .daterangepicker .drp-buttons .btn { color: #e2e8f0 !important; }
    </style>

    <script>
    function batchProductExportPage() {
        return {
            mode: 'model', // 'model' or 'nopol'
            selectedModels: [],
            selectedPlates: [],
            startDate: '',
            endDate: '',
            startDateDisplay: '',
            endDateDisplay: '',
            withTanggalUpdate: false,
            showBulkInput: false,
            bulkInputText: '',
            showPlateBulkInput: false,
            plateBulkInputText: '',
            showMoreExports: false,
            uploadStatusMessage: '',
            loading: false,
            exporting: false,
            previewData: null,

            activeSelectionCount() {
                return this.mode === 'nopol' ? this.selectedPlates.length : this.selectedModels.length;
            },

            switchMode(newMode) {
                if (this.mode === newMode) return;
                this.mode = newMode;
                this.previewData = null;
                this.$nextTick(() => {
                    if (newMode === 'nopol') {
                        this.setupNopolSelect2();
                        if (this.selectedPlates.length > 0) this.fetchPreview();
                    } else {
                        if (this.selectedModels.length > 0) this.fetchPreview();
                    }
                });
            },

            setupNopolSelect2() {
                let self = this;
                if (typeof $ === 'undefined' || typeof $.fn.select2 === 'undefined') return;
                const $nopol = $('#batch_svc_nopol_select');
                if (!$nopol.hasClass('select2-hidden-accessible')) {
                    $nopol.select2({
                        width: '100%',
                        placeholder: 'Ketik nopol untuk cari rekomendasi (contoh: B1104HZR, L 1022)...',
                        allowClear: true,
                        multiple: true,
                        ajax: {
                            url: "{{ route('maintenance.nomor_polisi.search') }}",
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
                        self.selectedPlates = vals;
                        if (self.mode === 'nopol') {
                            if (vals.length > 0) {
                                self.fetchPreview();
                            } else {
                                self.previewData = null;
                            }
                        }
                    });
                }
            },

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
                                if (self.mode === 'model') {
                                    if (vals.length > 0) {
                                        self.fetchPreview();
                                    } else {
                                        self.previewData = null;
                                    }
                                }
                            });

                            $select.on('select2:open', function () {
                                let searchField = document.querySelector('.select2-container--open .select2-search__field');
                                if (searchField && !searchField.value) {
                                    $select.data('select2').results.query({ term: '' });
                                }
                            });
                        }

                        self.setupNopolSelect2();
                    } else if (retries > 0) {
                        setTimeout(() => setupSelect2(retries - 1), 60);
                    }
                };

                $(document).ready(function() {
                    setupSelect2();

                    if (typeof $.fn.daterangepicker !== 'undefined') {
                        $('#batch_start_date').daterangepicker({
                            singleDatePicker: true,
                            autoUpdateInput: false,
                            showDropdowns: true,
                            locale: { cancelLabel: 'Clear', format: 'DD-MM-YYYY' }
                        }).on('apply.daterangepicker', function(ev, picker) {
                            self.startDate = picker.startDate.format('YYYY-MM-DD');
                            self.startDateDisplay = picker.startDate.format('DD-MM-YYYY');
                            if (self.activeSelectionCount() > 0) self.fetchPreview();
                        }).on('cancel.daterangepicker', function() {
                            self.startDate = '';
                            self.startDateDisplay = '';
                            if (self.activeSelectionCount() > 0) self.fetchPreview();
                        });

                        $('#batch_end_date').daterangepicker({
                            singleDatePicker: true,
                            autoUpdateInput: false,
                            showDropdowns: true,
                            locale: { cancelLabel: 'Clear', format: 'DD-MM-YYYY' }
                        }).on('apply.daterangepicker', function(ev, picker) {
                            self.endDate = picker.startDate.format('YYYY-MM-DD');
                            self.endDateDisplay = picker.startDate.format('DD-MM-YYYY');
                            if (self.activeSelectionCount() > 0) self.fetchPreview();
                        }).on('cancel.daterangepicker', function() {
                            self.endDate = '';
                            self.endDateDisplay = '';
                            if (self.activeSelectionCount() > 0) self.fetchPreview();
                        });
                    }
                });
            },

            updateSelect2(newModels) {
                this.selectedModels = newModels;
                let $select = $('#batch_model_select');
                let existing = new Set($select.find('option').map(function() { return $(this).val(); }).get());
                newModels.forEach(m => {
                    if (!existing.has(m)) {
                        $select.append(new Option(m, m, true, true));
                    }
                });
                $select.val(newModels).trigger('change');
            },

            syncPlatesToSelect2(merged) {
                this.setupNopolSelect2();
                let $select = $('#batch_svc_nopol_select');
                let selectEl = $select[0];
                if (selectEl) {
                    let existing = new Set(Array.from(selectEl.options, opt => opt.value));
                    let fragment = document.createDocumentFragment();
                    merged.forEach(val => {
                        if (!existing.has(val)) {
                            fragment.appendChild(new Option(val, val, true, true));
                        }
                    });
                    if (fragment.childNodes.length > 0) {
                        selectEl.appendChild(fragment);
                    }
                }
                $select.val(merged).trigger('change');
            },

            handleExcelUpload(event) {
                let file = event.target.files[0];
                if (!file) return;

                let self = this;
                let reader = new FileReader();

                reader.onload = function(e) {
                    try {
                        let data = new Uint8Array(e.target.result);
                        let workbook = XLSX.read(data, { type: 'array' });

                        if (!workbook.SheetNames || workbook.SheetNames.length === 0) {
                            alert('File Excel kosong atau tidak terbaca.');
                            return;
                        }

                        let firstSheet = workbook.Sheets[workbook.SheetNames[0]];
                        let rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, defval: '' });

                        if (!rows || rows.length === 0) {
                            alert('Tidak ada data yang ditemukan di sheet pertama.');
                            return;
                        }

                        let headerKeywords = ['lot serial', 'lot_serial', 'nopol', 'no_polisi', 'nomor_polisi', 'no polisi', 'nomor polisi', 'plat', 'plate', 'no_plat', 'no plat', 'police', 'kendaraan', 'vehicle'];
                        let ignoreKeywords = ['LOT SERIAL', 'LOT_SERIAL', 'NOPOL', 'NO POLISI', 'NOMOR POLISI', 'NO_POLISI', 'NOMOR_POLISI', 'PLAT', 'PLATE', 'NO', 'NO.', 'KENDARAAN', 'VEHICLE'];

                        let detectedColIdx = -1;
                        let startRowIdx = 1;

                        for (let r = 0; r < Math.min(rows.length, 5); r++) {
                            let row = rows[r];
                            for (let c = 0; c < row.length; c++) {
                                let cellVal = String(row[c] || '').trim().toLowerCase();
                                if (headerKeywords.some(k => cellVal === k || cellVal.includes(k))) {
                                    detectedColIdx = c;
                                    startRowIdx = r + 1;
                                    break;
                                }
                            }
                            if (detectedColIdx !== -1) break;
                        }

                        if (detectedColIdx === -1) {
                            detectedColIdx = 0;
                            let firstCell = String(rows[0][0] || '').trim().toUpperCase();
                            startRowIdx = ignoreKeywords.includes(firstCell) ? 1 : 0;
                        }

                        let extracted = [];
                        for (let r = startRowIdx; r < rows.length; r++) {
                            let rawVal = String(rows[r][detectedColIdx] || '').trim().toUpperCase();
                            let cleanVal = rawVal.replace(/\s+/g, '');
                            if (rawVal && !ignoreKeywords.includes(rawVal) && !ignoreKeywords.includes(cleanVal) && rawVal.length >= 3) {
                                extracted.push(rawVal);
                            }
                        }

                        if (extracted.length === 0) {
                            alert('Tidak ditemukan nomor polisi pada kolom yang terdeteksi.');
                            return;
                        }

                        let current = new Set(self.selectedPlates);
                        extracted.forEach(p => current.add(p));
                        let merged = Array.from(current);
                        self.selectedPlates = merged;

                        self.syncPlatesToSelect2(merged);
                        self.uploadStatusMessage = 'Berhasil mendeteksi ' + extracted.length + ' nomor polisi dari file (' + file.name + ')!';
                        event.target.value = '';
                    } catch (err) {
                        console.error('Excel parse error:', err);
                        alert('Gagal membaca file Excel: ' + err.message);
                    }
                };

                reader.readAsArrayBuffer(file);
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

            applyPlateBulkInput() {
                if (!this.plateBulkInputText.trim()) return;
                let ignoreKeywords = ['LOT SERIAL', 'NOPOL', 'NO POLISI', 'NOMOR POLISI', 'NO_POLISI', 'NOMOR_POLISI', 'PLAT', 'PLATE', 'NO', 'NO.', 'KENDARAAN', 'VEHICLE'];
                let items = this.plateBulkInputText.split(/[\r\n,;]+/)
                    .map(s => s.trim().toUpperCase())
                    .filter(s => s && !ignoreKeywords.includes(s) && !ignoreKeywords.includes(s.replace(/\s+/g, '')) && s.length >= 3);

                if (items.length === 0) {
                    alert('Tidak ada nomor polisi yang valid ditemukan.');
                    return;
                }

                let current = new Set(this.selectedPlates);
                items.forEach(item => current.add(item));
                let merged = Array.from(current);
                this.selectedPlates = merged;

                this.syncPlatesToSelect2(merged);
                this.uploadStatusMessage = 'Berhasil menambahkan ' + items.length + ' nomor polisi dari teks!';
                this.plateBulkInputText = '';
                this.showPlateBulkInput = false;
            },

            removeModel(model) {
                let current = this.selectedModels.filter(m => m !== model);
                this.updateSelect2(current);
            },

            removePlate(plate) {
                let current = this.selectedPlates.filter(p => p !== plate);
                this.selectedPlates = current;
                $('#batch_svc_nopol_select').val(current).trigger('change');
            },

            clearAll() {
                if (this.mode === 'nopol') {
                    this.selectedPlates = [];
                    this.uploadStatusMessage = '';
                    $('#batch_svc_nopol_select').val(null).trigger('change');
                } else {
                    this.selectedModels = [];
                    $('#batch_model_select').val(null).trigger('change');
                }
                this.startDate = '';
                this.endDate = '';
                this.startDateDisplay = '';
                this.endDateDisplay = '';
                this.previewData = null;
                $('#batch_start_date, #batch_end_date').val('');
            },

            buildRequestPayload(extra = {}) {
                let payload = {
                    _token: "{{ csrf_token() }}",
                    mode: this.mode,
                    start_date: this.startDate,
                    end_date: this.endDate,
                    ...extra
                };
                if (this.mode === 'nopol') {
                    payload.nomor_polisi = this.selectedPlates.join('|||');
                } else {
                    payload.models = this.selectedModels.join('|||');
                }
                return payload;
            },

            fetchPreview() {
                if (this.activeSelectionCount() === 0) {
                    this.previewData = null;
                    return;
                }
                this.loading = true;
                let self = this;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.preview') }}",
                    method: 'POST',
                    data: this.buildRequestPayload(),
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

            exportVehicleProfileXLSX() {
                this.triggerDownload('xlsx', 'vehicle_profile');
            },

            exportSummaryXLSX() {
                this.triggerDownload('xlsx', 'summary');
            },

            exportSummaryPDF() {
                if (this.activeSelectionCount() === 0) return;
                let self = this;
                this.exporting = true;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.download') }}",
                    method: 'POST',
                    data: this.buildRequestPayload({
                        format: 'json',
                        type: self.mode === 'nopol' ? 'vehicle_profile' : 'summary'
                    }),
                    success: function(res) {
                        if (self.mode === 'nopol') {
                            self.generateVehicleProfilePDFReport(res);
                        } else {
                            self.generateSummaryPDFReport(res);
                        }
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
                if (this.activeSelectionCount() === 0) return;
                let form = document.createElement('form');
                form.method = 'POST';
                form.action = "{{ route('maintenance.batch.export.product.download') }}";
                form.style.display = 'none';

                const addField = (name, value) => {
                    let input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    form.appendChild(input);
                };

                addField('_token', "{{ csrf_token() }}");
                addField('mode', this.mode);
                if (this.mode === 'nopol') {
                    addField('nomor_polisi', this.selectedPlates.join('|||'));
                } else {
                    addField('models', this.selectedModels.join('|||'));
                }
                if (this.startDate) addField('start_date', this.startDate);
                if (this.endDate) addField('end_date', this.endDate);
                addField('format', format);
                addField('type', type);
                if (this.withTanggalUpdate) addField('with_tanggal_update', '1');

                document.body.appendChild(form);
                form.submit();
                setTimeout(() => form.remove(), 1000);
            },

            exportPDF(includePrice = true) {
                if (this.activeSelectionCount() === 0) return;
                let self = this;
                this.exporting = true;
                $.ajax({
                    url: "{{ route('maintenance.batch.export.product.download') }}",
                    method: 'POST',
                    data: this.buildRequestPayload({ format: 'json', type: 'detail' }),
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

            generateVehicleProfilePDFReport(data) {
                let body = [[
                    { text: 'No', style: 'tableHeader', alignment: 'center' },
                    { text: 'Lot Serial', style: 'tableHeader' },
                    { text: 'Chassis', style: 'tableHeader' },
                    { text: 'Product', style: 'tableHeader' },
                    { text: 'Thn', style: 'tableHeader', alignment: 'center' },
                    { text: 'Tgl Serah/Beli', style: 'tableHeader', alignment: 'center' },
                    { text: 'Customer Latest', style: 'tableHeader' },
                    { text: 'Sales Team', style: 'tableHeader' },
                    { text: 'Lokasi Pemakaian', style: 'tableHeader' },
                    { text: 'Start Sewa', style: 'tableHeader', alignment: 'center' },
                    { text: 'End Sewa', style: 'tableHeader', alignment: 'center' },
                    { text: 'KM Start', style: 'tableHeader', alignment: 'right' },
                    { text: 'Last KM', style: 'tableHeader', alignment: 'right' },
                    { text: 'Tgl Last KM', style: 'tableHeader', alignment: 'center' },
                    { text: 'Total Biaya (DPP)', style: 'tableHeader', alignment: 'right' },
                    { text: 'Grand Total', style: 'tableHeader', alignment: 'right' }
                ]];

                (data.profileRows || []).forEach((r, idx) => {
                    let bg = (idx % 2 === 1) ? '#f8fafc' : '#ffffff';
                    body.push([
                        { text: String(idx + 1), alignment: 'center', fillColor: bg },
                        { text: r.lot_serial || '-', bold: true, fillColor: bg },
                        { text: r.internal_reference || '-', fillColor: bg },
                        { text: r.product || '-', fillColor: bg },
                        { text: r.tahun_mobil || '-', alignment: 'center', fillColor: bg },
                        { text: r.tanggal_penyerahan_display || '-', alignment: 'center', fillColor: bg },
                        { text: r.customer_latest || '-', fillColor: bg },
                        { text: r.sales_team || '-', fillColor: bg },
                        { text: r.lokasi_pemakaian || '-', fillColor: bg },
                        { text: r.tgl_start_sewa_display || '-', alignment: 'center', fillColor: bg },
                        { text: r.tgl_end_sewa_display || '-', alignment: 'center', fillColor: bg },
                        { text: r.km_start_sewa_formatted || '-', alignment: 'right', fillColor: bg },
                        { text: r.last_km_formatted || '-', alignment: 'right', fillColor: bg },
                        { text: r.tanggal_last_km_display || '-', alignment: 'center', fillColor: bg },
                        { text: r.total_cost_formatted || 'Rp 0', alignment: 'right', fillColor: bg },
                        { text: r.grand_total_formatted || 'Rp 0', alignment: 'right', bold: true, fillColor: bg }
                    ]);
                });

                body.push([
                    { text: 'TOTAL (' + (data.totalVehicles || 0) + ' UNIT)', colSpan: 14, bold: true, fillColor: '#e2e8f0', alignment: 'right' },
                    {}, {}, {}, {}, {}, {}, {}, {}, {}, {}, {}, {}, {},
                    { text: data.overallCostFormatted || 'Rp 0', bold: true, fillColor: '#e2e8f0', alignment: 'right' },
                    { text: data.overallGrandFormatted || 'Rp 0', bold: true, fillColor: '#e2e8f0', alignment: 'right', color: '#b91c1c' }
                ]);

                let docDefinition = {
                    pageSize: 'A4',
                    pageOrientation: 'landscape',
                    pageMargins: [12, 18, 12, 18],
                    content: [
                        { text: 'BATCH SVC — VEHICLE PROFILE & TOTAL BIAYA MAINTENANCE', fontSize: 12, bold: true, color: '#1e293b', alignment: 'center' },
                        { text: 'Periode Biaya: ' + (data.startDate || 'Semua') + ' s/d ' + (data.endDate || 'Semua') + ' | Dicetak: ' + data.generatedAt, fontSize: 7, color: '#64748b', alignment: 'center', margin: [0, 3, 0, 8] },
                        {
                            table: {
                                headerRows: 1,
                                dontBreakRows: true,
                                widths: [14, 38, 54, '*', 20, 38, 58, 52, 48, 36, 36, 30, 30, 36, 48, 50],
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
                        tableHeader: { bold: true, fontSize: 6, color: '#ffffff', fillColor: '#1e293b', margin: [0, 3, 0, 3] }
                    },
                    defaultStyle: { fontSize: 6 }
                };

                let filename = data.suggestedFilename || ('Batch_SVC_Profile_' + moment().format('YYYYMMDD') + '.pdf');
                pdfMake.createPdf(docDefinition).download(filename);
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
                        { text: 'RINGKASAN BATCH SVC — MODEL MOBIL', fontSize: 15, bold: true, color: '#1e293b', alignment: 'center' },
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
                        tableHeader: { bold: true, fontSize: 9, color: '#ffffff', fillColor: '#1e293b', margin: [0, 4, 0, 4] }
                    },
                    defaultStyle: { fontSize: 8 }
                };

                let filename = data.suggestedFilename || ('Batch_SVC_Summary_' + moment().format('YYYYMMDD') + '.pdf');
                pdfMake.createPdf(docDefinition).download(filename);
            },

            generateDetailPDFReport(data, includePrice) {
                let content = [];
                content.push({ text: 'LAPORAN DETAIL BATCH SVC MAINTENANCE', fontSize: 15, bold: true, color: '#1e293b', alignment: 'center' });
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
                        tableHeader: { bold: true, fontSize: 8, color: '#ffffff', fillColor: '#334155', margin: [0, 3, 0, 3] }
                    },
                    defaultStyle: { fontSize: 8 }
                };

                let filename = includePrice
                    ? (data.suggestedFilename || ('Batch_SVC_Detail_' + moment().format('YYYYMMDD') + '.pdf'))
                    : (data.suggestedFilenameNoPrice || ('Batch_SVC_Detail_NoPrice_' + moment().format('YYYYMMDD') + '.pdf'));
                pdfMake.createPdf(docDefinition).download(filename);
            }
        };
    }
    </script>
@endsection
