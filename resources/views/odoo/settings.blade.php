@extends('layouts.app')

@section('content')
<div class="bg-white dark:bg-slate-900 rounded-3xl shadow-sm border border-slate-100 dark:border-slate-800 overflow-hidden theme-transition mb-6" x-data="odooConfig()">
    <div class="p-6 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/50">
        <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100 mb-6">Maintenance Odoo Config</h1>
        
        <div class="flex gap-4 border-b border-slate-200 dark:border-slate-700">
            <button @click="tab = 'api'" :class="tab === 'api' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300'" class="pb-3 border-b-2 font-medium text-sm transition-colors flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                Odoo API
            </button>
            <button @click="tab = 'history'" :class="tab === 'history' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300'" class="pb-3 border-b-2 font-medium text-sm transition-colors flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Import History
            </button>
        </div>
    </div>

    <div class="p-6">
        <!-- Odoo API Tab -->
        <div x-show="tab === 'api'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" x-cloak>
            
            @if(session('success'))
            <div class="mb-6 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex items-start gap-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div>{{ session('success') }}</div>
            </div>
            @endif

            @if(session('error'))
            <div class="mb-6 p-4 rounded-xl bg-rose-50 dark:bg-rose-900/30 text-rose-800 dark:text-rose-400 border border-rose-200 dark:border-rose-800 flex items-start gap-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div>{{ session('error') }}</div>
            </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <div class="lg:col-span-2">
                    <form action="{{ route('maintenance.odoo.settings.store') }}" method="POST" id="odooConfigForm" class="space-y-5">
                        @csrf
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="odoo_url">Odoo URL</label>
                            <input type="url" id="odoo_url" name="odoo_url" value="{{ old('odoo_url', $setting?->odoo_url ?? '') }}" class="w-full text-sm border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors py-2.5">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="database">Database</label>
                            <input type="text" id="database" name="database" value="{{ old('database', $setting?->database ?? '') }}" class="w-full text-sm border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors py-2.5">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="user_email">User Email</label>
                            <input type="email" id="user_email" name="user_email" value="{{ old('user_email', $setting?->user_email ?? '') }}" class="w-full text-sm border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors py-2.5">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="api_key">API Key / Password</label>
                            <input type="password" id="api_key" name="api_key" value="{{ old('api_key', $setting?->api_key ?? '') }}" class="w-full text-sm border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors py-2.5">
                        </div>

                        <div class="flex flex-wrap gap-3 pt-4">
                            <button type="submit" class="px-5 py-2.5 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-medium hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors shadow-sm">Save Config</button>
                            <button type="button" @click="testConnection" :disabled="isTesting" class="px-5 py-2.5 bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800 rounded-xl font-medium hover:bg-amber-200 dark:hover:bg-amber-800/50 transition-colors shadow-sm flex items-center gap-2">
                                <svg x-show="isTesting" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>Test Connection</span>
                            </button>
                            <button type="button" @click="performOdooSync(false)" :disabled="isSyncing" class="px-5 py-2.5 bg-indigo-600 text-white border border-indigo-700 rounded-xl font-medium hover:bg-indigo-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed shadow-sm shadow-indigo-200 dark:shadow-none flex items-center gap-2">
                                <svg x-show="isSyncing && !isForceSyncing" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span x-text="isSyncing && !isForceSyncing ? 'Syncing...' : 'Sync Now'">Sync Now</span>
                            </button>
                            <button type="button" @click="triggerFullOdooSync" :disabled="isSyncing" class="px-5 py-2.5 bg-rose-600 text-white border border-rose-700 rounded-xl font-medium hover:bg-rose-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed shadow-sm shadow-rose-200 dark:shadow-none flex items-center gap-2" title="Clear last sync date and fetch everything from Odoo">
                                <svg x-show="isSyncing && isForceSyncing" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span x-text="isSyncing && isForceSyncing ? 'Syncing...' : 'Force Full Sync'">Force Full Sync</span>
                            </button>
                            <button type="button" @click="syncRentalStarts" :disabled="isSyncing || isSyncingRental || isSyncingTireBattery" class="px-5 py-2.5 bg-emerald-600 text-white border border-emerald-700 rounded-xl font-medium hover:bg-emerald-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed shadow-sm shadow-emerald-200 dark:shadow-none flex items-center gap-2" title="Sync vehicle rental start dates and KM from Odoo">
                                <svg x-show="isSyncingRental" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span x-text="isSyncingRental ? 'Syncing Rentals...' : 'Sync Rental Starts'">Sync Rental Starts</span>
                            </button>
                            <button type="button" @click="syncTireBattery" :disabled="isSyncing || isSyncingRental || isSyncingTireBattery" class="px-5 py-2.5 bg-cyan-600 text-white border border-cyan-700 rounded-xl font-medium hover:bg-cyan-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed shadow-sm shadow-cyan-200 dark:shadow-none flex items-center gap-2" title="Sync Historical Ban & Historical Aki from Odoo (>= 2025-05-01)">
                                <svg x-show="isSyncingTireBattery" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span x-text="isSyncingTireBattery ? 'Syncing Ban & Aki...' : 'Sync Ban & Aki'">Sync Ban & Aki</span>
                            </button>
                        </div>

                        <!-- Progress Bar (Visible only when syncing) -->
                        <div x-show="isSyncing" x-transition class="mt-6 space-y-2">
                            <div class="flex justify-between text-xs font-bold text-slate-600 dark:text-slate-400">
                                <span x-text="syncStatusMessage"></span>
                                <span x-text="progressPercent + '%'"></span>
                            </div>
                            <div class="w-full bg-slate-200 dark:bg-slate-700 rounded-full h-2.5 overflow-hidden">
                                <div class="bg-indigo-600 h-2.5 transition-all duration-500 ease-out" :style="'width: ' + progressPercent + '%'"></div>
                            </div>
                            <div class="text-right text-[10px] text-slate-400 dark:text-slate-500 italic">
                                <span x-text="processedItems"></span> / <span x-text="totalItems"></span> records processed
                            </div>
                        </div>

                        <!-- Sync Result -->
                        <div x-show="syncResult && !isSyncing" x-transition class="mt-4">
                            <div :class="syncResult?.success ? 'bg-green-50 dark:bg-green-900/20 border-green-200 dark:border-green-800 text-green-700 dark:text-green-400' : 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800 text-red-700 dark:text-red-400'"
                                 class="p-4 rounded-xl border flex items-start gap-3">
                                <svg x-show="syncResult?.success" class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <svg x-show="!syncResult?.success" class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <div>
                                    <span x-text="syncResult?.message"></span>
                                    <span x-show="syncResult?.items" class="font-semibold" x-text="' — ' + syncResult?.items + ' records processed total'"></span>
                                    <span x-show="syncResult?.success" class="block text-xs mt-1 opacity-75">Switching to Import History tab...</span>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Legacy Rentcar Ban & Aki One-Time SQL Importer -->
                    <div class="mt-8 p-5 rounded-2xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider mb-1">
                            Import Legacy Rentcar — History Ban &amp; Aki (<code class="font-mono text-xs">history_ban.sql</code>)
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">
                            Aman &amp; 100% terisolasi: hanya membaca baris <code class="font-mono">INSERT INTO history_ban</code> dengan tanggal <strong>&lt; 2025-05-01</strong> ke tabel <code class="font-mono">tire_battery_histories</code> (tidak mengeksekusi raw SQL, tidak menyentuh tabel lain maupun data Odoo &ge; 2025-05-01).
                        </p>
                        <form action="{{ route('maintenance.odoo.import_legacy_ban_aki') }}" method="POST" enctype="multipart/form-data"
                              onsubmit="return confirm('Impor data Legacy History Ban & Aki (< 2025-05-01) dari file SQL ini?');"
                              class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
                            @csrf
                            <input type="file" name="legacy_sql_file" accept=".sql,.gz,.sql.gz" required
                                   class="block w-full sm:flex-1 text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-900/40 dark:file:text-indigo-300">
                            <button type="submit"
                                    class="px-5 py-2.5 bg-slate-900 dark:bg-indigo-600 text-white rounded-xl text-xs font-semibold hover:bg-slate-800 dark:hover:bg-indigo-700 transition-colors shadow-sm whitespace-nowrap">
                                Import Legacy SQL
                            </button>
                        </form>
                    </div>
                </div>

                <div class="lg:col-span-1">
                    <div class="bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-3xl p-6">
                        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200 uppercase tracking-widest mb-6 flex items-center gap-2">
                            <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            Auto-Sync Schedule
                        </h3>
                        
                        <form action="{{ route('maintenance.odoo.settings.store') }}" method="POST" class="space-y-5">
                            @csrf
                            <input type="hidden" name="odoo_url" value="{{ $setting?->odoo_url ?? '' }}">
                            <input type="hidden" name="database" value="{{ $setting?->database ?? '' }}">
                            <input type="hidden" name="user_email" value="{{ $setting?->user_email ?? '' }}">
                            <input type="hidden" name="api_key" value="{{ $setting?->api_key ?? '' }}">

                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm font-medium text-slate-800 dark:text-slate-200">Enable Auto-Sync</div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">Fetch hourly/daily</div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="enable_auto_sync" value="1" class="sr-only peer" {{ ($setting?->enable_auto_sync ?? false) ? 'checked' : '' }}>
                                    <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-slate-600 peer-checked:bg-indigo-600"></div>
                                </label>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1" for="sync_interval">Interval</label>
                                <select id="sync_interval" name="sync_interval" class="w-full text-sm border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors py-2.5">
                                    <option value="hourly" {{ ($setting?->sync_interval ?? '') == 'hourly' ? 'selected' : '' }}>Every Hour</option>
                                    <option value="every_2_hours" {{ ($setting?->sync_interval ?? '') == 'every_2_hours' ? 'selected' : '' }}>Every 2 Hours</option>
                                    <option value="every_4_hours" {{ ($setting?->sync_interval ?? '') == 'every_4_hours' ? 'selected' : '' }}>Every 4 Hours</option>
                                    <option value="every_6_hours" {{ ($setting?->sync_interval ?? '') == 'every_6_hours' ? 'selected' : '' }}>Every 6 Hours</option>
                                    <option value="every_12_hours" {{ ($setting?->sync_interval ?? '') == 'every_12_hours' ? 'selected' : '' }}>Every 12 Hours</option>
                                    <option value="daily" {{ ($setting?->sync_interval ?? '') == 'daily' ? 'selected' : '' }}>Daily (Midnight)</option>
                                </select>
                            </div>

                            <div class="pt-4 border-t border-slate-200 dark:border-slate-700">
                                <div class="flex justify-between items-center text-xs mb-4">
                                    <span class="text-slate-500 dark:text-slate-400">Last Sync</span>
                                    <span class="font-bold text-slate-800 dark:text-slate-200">{{ $setting?->last_sync ? \Carbon\Carbon::parse($setting->last_sync)->format('M d, Y - h:i A') : 'Never' }}</span>
                                </div>
                                
                                <button type="submit" class="w-full px-5 py-2.5 bg-slate-900 dark:bg-white text-white dark:text-slate-900 rounded-xl font-medium hover:bg-slate-800 dark:hover:bg-slate-100 transition-colors shadow-sm">Save Schedule</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- History Tab -->
        <div x-show="tab === 'history'" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" x-cloak>
            <div class="flex justify-between items-center mb-6">
                <p class="text-slate-500 dark:text-slate-400 text-sm">Review past sync executions and status</p>
                <button onclick="location.reload()" class="px-3 py-1.5 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 rounded-lg text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors flex items-center gap-1.5 shadow-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Refresh
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-slate-950 text-xs uppercase font-semibold text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="p-4 border-b border-slate-200 dark:border-slate-800">Date & Time</th>
                            <th class="p-4 border-b border-slate-200 dark:border-slate-800">Source</th>
                            <th class="p-4 border-b border-slate-200 dark:border-slate-800 text-center">Items Pulled</th>
                            <th class="p-4 border-b border-slate-200 dark:border-slate-800 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse($histories as $history)
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="p-4 text-sm font-medium text-slate-800 dark:text-slate-200">{{ $history->created_at->format('M d, Y - h:i:s A') }}</td>
                            <td class="p-4">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                    {{ $history->source }}
                                </span>
                            </td>
                            <td class="p-4 text-center text-sm font-bold text-slate-700 dark:text-slate-300">{{ number_format($history->items) }}</td>
                            <td class="p-4 text-center">
                                @if($history->status === 'Success')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                    Success
                                </span>
                                @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 dark:bg-rose-900/30 text-rose-700 dark:text-rose-400" title="{{ $history->status }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                    Failed
                                </span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="p-8 text-center text-slate-500 dark:text-slate-400 text-sm">No history records found.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($histories->hasPages())
            <div class="mt-4">
                {{ $histories->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('odooConfig', () => ({
            tab: 'api',
            isTesting: false,
            isSyncing: false,
            isForceSyncing: false,
            isSyncingRental: false,
            isSyncingTireBattery: false,
            syncResult: null,
            
            // Progress Bar Data
            totalItems: 0,
            processedItems: 0,
            progressPercent: 0,
            syncStatusMessage: 'Preparing sync...',

            testConnection() {
                this.isTesting = true;
                
                $.ajax({
                    url: "{{ route('maintenance.odoo.test_connection', [], false) }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        odoo_url: $('#odoo_url').val(),
                        database: $('#database').val(),
                        user_email: $('#user_email').val(),
                        api_key: $('#api_key').val()
                    },
                    success: (response) => {
                        Toast.fire({
                            icon: response.success ? 'success' : 'error',
                            title: response.success ? 'Connection Successful!' : 'Connection Failed',
                            text: response.message || ''
                        });
                    },
                    error: () => {
                        Toast.fire({
                            icon: 'error',
                            title: 'Network Error',
                            text: 'Failed to test connection.'
                        });
                    },
                    complete: () => {
                        this.isTesting = false;
                    }
                });
            },
            
            extractAjaxError(err) {
                if (!err) return 'Unknown error.';
                if (err.responseJSON && err.responseJSON.message) {
                    return err.responseJSON.message;
                }
                if (typeof err.status === 'number' && err.status > 0) {
                    if (err.status === 419) return 'Session/CSRF expired (HTTP 419). Silakan refresh halaman (F5) lalu coba lagi.';
                    if (err.status === 524) return 'Cloudflare timeout (HTTP 524) — batch terlalu lama.';
                    if (err.status === 409) return 'Sinkronisasi lain sedang berjalan (HTTP 409). Mohon tunggu sebentar lalu coba lagi.';
                    return `HTTP ${err.status}${err.statusText ? ' ' + err.statusText : ''}`;
                }
                if (err.message) return err.message;
                return 'Koneksi terputus atau server tidak merespons.';
            },

            async performOdooSync(isFullSync = false) {
                this.isSyncing = true;
                if (isFullSync) this.isForceSyncing = true;
                this.syncResult = null;
                this.processedItems = 0;
                this.progressPercent = 0;
                this.syncStatusMessage = 'Calculating records in Odoo...';

                const syncToken = 'manual_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                let lockAcquired = false;

                try {
                    // Step 1: Get total counts (RO + Bills + Vehicles) without mutating last_sync
                    const countResponse = await $.ajax({
                        url: "{{ route('maintenance.odoo.sync_counts', [], false) }}",
                        type: "GET",
                        data: {
                            isFullSync: isFullSync ? 1 : 0,
                            sync_token: syncToken
                        }
                    });

                    if (!countResponse.success) {
                        throw new Error(countResponse.message || 'Failed to fetch Odoo record counts.');
                    }

                    const roAndBills = (countResponse.ro_count || 0) + (countResponse.bill_count || 0);
                    if (!isFullSync && roAndBills === 0) {
                        this.progressPercent = 100;
                        this.syncStatusMessage = 'Nothing to sync.';
                        this.syncResult = { success: true, message: 'Your data is already up to date.', items: 0 };
                        this.isSyncing = false;
                        this.isForceSyncing = false;
                        return;
                    }

                    this.totalItems = Math.max(countResponse.total || roAndBills || 1, 1);
                    const syncStartedAt = countResponse.sync_started_at || '';

                    // Step 2: Start Cloudflare-safe phased batch syncing (ro -> move -> vehicles -> rental_starts)
                    lockAcquired = true;
                    await this.syncBatch(isFullSync, 0, 'ro', 0, syncToken, syncStartedAt);

                } catch (err) {
                    console.error('Sync Error:', err);
                    const msg = this.extractAjaxError(err);
                    this.syncResult = { success: false, message: 'Sync failed: ' + msg };
                    this.isSyncing = false;
                    this.isForceSyncing = false;

                    if (lockAcquired) {
                        $.ajax({
                            url: "{{ route('maintenance.odoo.sync_now', [], false) }}",
                            type: "POST",
                            data: { _token: "{{ csrf_token() }}", phase: 'abort', sync_token: syncToken }
                        });
                    }
                }
            },

            async syncBatch(isFullSync, offset, phase, itemsSoFar, syncToken, syncStartedAt, attempt = 1) {
                const phaseLabels = {
                    ro: 'Processing Job Orders',
                    move: 'Processing Vendor Bills',
                    vehicles: 'Syncing Vehicles (Stock Lot)',
                    rental_starts: 'Syncing Rental Starts & KM'
                };
                const baseLabel = phaseLabels[phase] || 'Processing records';
                this.syncStatusMessage = attempt > 1
                    ? `${baseLabel}... (retrying attempt ${attempt}/3)`
                    : `${baseLabel}...`;

                let response;
                try {
                    response = await $.ajax({
                        url: "{{ route('maintenance.odoo.sync_now', [], false) }}",
                        type: "POST",
                        data: {
                            _token: "{{ csrf_token() }}",
                            isFullSync: isFullSync ? 1 : 0,
                            offset: offset,
                            phase: phase,
                            sync_token: syncToken,
                            sync_started_at: syncStartedAt
                        }
                    });
                } catch (err) {
                    const status = err && typeof err.status === 'number' ? err.status : 0;
                    const isTransient = status === 0 || status === 502 || status === 503 || status === 504 || status === 524;
                    if (isTransient && attempt < 3) {
                        this.syncStatusMessage = `${baseLabel} timed out (${status || 'network'}), retrying in 3s (${attempt}/3)...`;
                        await new Promise(resolve => setTimeout(resolve, 3000));
                        return this.syncBatch(isFullSync, offset, phase, itemsSoFar, syncToken, syncStartedAt, attempt + 1);
                    }
                    throw err;
                }

                if (!response.success) {
                    throw new Error(response.message || 'Batch sync failed.');
                }

                const newlyProcessed = itemsSoFar + (response.items || 0);
                this.processedItems = newlyProcessed;
                this.progressPercent = Math.min(Math.round((newlyProcessed / this.totalItems) * 100), 99);

                if (response.hasMore) {
                    await this.syncBatch(isFullSync, response.nextOffset, response.phase, newlyProcessed, syncToken, syncStartedAt, 1);
                } else {
                    this.progressPercent = 100;
                    this.syncStatusMessage = 'Sync completed successfully!';
                    this.syncResult = { success: true, message: 'Synchronization finished successfully.', items: newlyProcessed };
                    this.isSyncing = false;
                    this.isForceSyncing = false;
                    setTimeout(() => { this.tab = 'history'; }, 2000);
                }
            },

            triggerFullOdooSync() {
                Swal.fire({
                    title: 'Force Full Sync?',
                    text: 'This will re-fetch all history from Odoo. This is much safer now and won\'t time out!',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#475569',
                    confirmButtonText: 'Yes, proceed!',
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        this.performOdooSync(true);
                    }
                });
            },

            async syncRentalStarts() {
                this.isSyncingRental = true;
                try {
                    const response = await $.ajax({
                        url: "{{ route('maintenance.odoo.sync_rental_starts', [], false) }}",
                        type: "POST",
                        data: {
                            _token: "{{ csrf_token() }}"
                        }
                    });
                    if (!response.success) throw new Error(response.message);
                    Swal.fire({
                        title: 'Success!',
                        text: response.message || 'Rental start dates and KM synced successfully!',
                        icon: 'success',
                        confirmButtonColor: '#059669'
                    });
                } catch (err) {
                    Swal.fire({
                        title: 'Sync Failed',
                        text: err.message || 'Failed to sync rental starts',
                        icon: 'error',
                        confirmButtonColor: '#e11d48'
                    });
                } finally {
                    this.isSyncingRental = false;
                }
            },

            async syncTireBattery() {
                this.isSyncingTireBattery = true;
                try {
                    const response = await $.ajax({
                        url: "{{ route('maintenance.odoo.sync_tire_battery', [], false) }}",
                        type: "POST",
                        data: {
                            _token: "{{ csrf_token() }}"
                        }
                    });
                    if (!response.success) throw new Error(response.message);
                    Swal.fire({
                        title: 'Success!',
                        text: response.message || 'History Ban & Aki synced from Odoo!',
                        icon: 'success',
                        confirmButtonColor: '#0891b2'
                    });
                } catch (err) {
                    const msg = err?.responseJSON?.message || err.message || 'Failed to sync History Ban & Aki';
                    Swal.fire({
                        title: 'Sync Failed',
                        text: msg,
                        icon: 'error',
                        confirmButtonColor: '#e11d48'
                    });
                } finally {
                    this.isSyncingTireBattery = false;
                }
            }

        }));
    });
</script>
@endsection
