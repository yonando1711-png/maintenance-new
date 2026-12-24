@extends('layouts.app')

@section('title', 'Migration / Cutover Control - SDP Maintenance')

@section('content')
<div x-data="cutoverPanel()" x-init="startPolling()" class="max-w-5xl mx-auto space-y-6">

    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800 dark:text-slate-100">Migration &amp; Cutover Control</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Kontrol khusus Admin untuk mengunci login user, membekukan sinkronisasi sebelum backup, dan mengalihkan otomatis ke HARENT Portal.
            </p>
        </div>
        <a href="{{ route('admin.backups.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition-all self-start sm:self-auto">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"></path></svg>
            Buka Database Backups
        </a>
    </div>

    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif
    @if(session('warning'))
        <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-sm font-medium">
            {{ session('warning') }}
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm">
            @foreach($errors->all() as $err)
                <div>{{ $err }}</div>
            @endforeach
        </div>
    @endif

    {{-- Live Backup Readiness Status Banner --}}
    <div class="p-4 rounded-2xl border-2 transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-3"
         :class="sync.running
            ? 'bg-rose-50 dark:bg-rose-950/35 border-rose-300 dark:border-rose-800'
            : (syncFrozen
                ? 'bg-emerald-50 dark:bg-emerald-950/35 border-emerald-300 dark:border-emerald-800'
                : 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/70')">
        <div class="flex items-start gap-3">
            <span class="mt-1 flex h-3 w-3 relative shrink-0">
                <span x-show="sync.running" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-500 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-3 w-3"
                      :class="sync.running ? 'bg-rose-600' : (syncFrozen ? 'bg-emerald-600' : 'bg-amber-500')"></span>
            </span>
            <div>
                <div class="text-sm font-bold"
                     :class="sync.running ? 'text-rose-800 dark:text-rose-200' : (syncFrozen ? 'text-emerald-800 dark:text-emerald-200' : 'text-amber-800 dark:text-amber-200')">
                    <span x-show="sync.running">SYNC SEDANG BERJALAN &mdash; JANGAN BACKUP DULU!</span>
                    <span x-show="!sync.running && syncFrozen">AMAN UNTUK BACKUP (0 Sync Aktif &amp; Sync Dibekukan)</span>
                    <span x-show="!sync.running && !syncFrozen">0 Sync Sedang Berjalan &mdash; Aktifkan "Freeze ALL Syncs" Sebelum Backup</span>
                </div>
                <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    <span x-show="sync.running">
                        Lock aktif: <code class="font-mono" x-text="sync.owner || '-'"></code> (estimasi selesai / expire <span x-text="sync.until || '-'"></span>). Status dicek otomatis tiap 5 detik.
                    </span>
                    <span x-show="!sync.running">
                        Sesi non-admin aktif terdeteksi: <strong x-text="activeNonAdminSessions"></strong> user &bull; Status diperbarui otomatis tiap 5 detik.
                    </span>
                </div>
            </div>
        </div>
        <button type="button" @click="refreshStatus()"
                class="px-3 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 self-start sm:self-auto shrink-0">
            Cek Status Sekarang
        </button>
    </div>

    {{-- 3 Cutover Toggles --}}
    <div class="grid grid-cols-1 gap-4">

        {{-- TOGGLE 1: Maintenance Mode (Admin-Only) --}}
        <form action="{{ route('admin.cutover.toggle') }}" method="POST"
              class="p-5 rounded-2xl bg-white dark:bg-slate-900 border-2 shadow-sm transition-all {{ $maintenanceMode ? 'border-amber-400 dark:border-amber-700 bg-amber-50/40 dark:bg-amber-950/20' : 'border-slate-200 dark:border-slate-800' }}">
            @csrf
            <input type="hidden" name="feature" value="maintenance_mode">
            <input type="hidden" name="enabled" value="{{ $maintenanceMode ? '0' : '1' }}">

            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">TOGGLE 1</span>
                        <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">Maintenance Mode (Admin-Only Login)</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $maintenanceMode ? 'bg-amber-600 text-white' : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                            {{ $maintenanceMode ? 'ON — NON-ADMIN DIBLOKIR' : 'OFF' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Saat <strong>ON</strong>: seluruh user non-admin yang sedang login langsung di-logout dengan aman, semua halaman publik (termasuk <code>/</code> dan <code>/login</code>) menampilkan halaman penuh <strong>APP UNDER MAINTENANCE</strong> (tanpa form login), dan <strong>hanya Admin</strong> yang bisa masuk lewat <code class="text-emerald-600 dark:text-emerald-400">{{ $adminBypassUrl }}</code>.
                    </p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" {{ $maintenanceMode ? 'checked' : '' }} onchange="this.form.submit()" class="sr-only peer">
                        <div class="w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-600"></div>
                    </label>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition-all {{ $maintenanceMode ? 'bg-slate-700 hover:bg-slate-800 text-white' : 'bg-amber-600 hover:bg-amber-700 text-white' }}">
                        {{ $maintenanceMode ? 'Matikan Maintenance' : 'Aktifkan Maintenance' }}
                    </button>
                </div>
            </div>
        </form>

        {{-- TOGGLE 2: Freeze / Pause ALL Syncs --}}
        <form action="{{ route('admin.cutover.toggle') }}" method="POST"
              class="p-5 rounded-2xl bg-white dark:bg-slate-900 border-2 shadow-sm transition-all {{ $syncFrozen ? 'border-rose-400 dark:border-rose-700 bg-rose-50/40 dark:bg-rose-950/20' : 'border-slate-200 dark:border-slate-800' }}">
            @csrf
            <input type="hidden" name="feature" value="sync_frozen">
            <input type="hidden" name="enabled" value="{{ $syncFrozen ? '0' : '1' }}">

            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">TOGGLE 2</span>
                        <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">Freeze / Pause ALL Syncs (Safe Backup Mode)</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $syncFrozen ? 'bg-rose-600 text-white' : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                            {{ $syncFrozen ? 'ON — SEMUA SYNC DIBEKUKAN' : 'OFF' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Saat <strong>ON</strong>: mematikan Auto-Sync terjadwal (RO, Bills, Vehicles, Rental Starts, Ban &amp; Aki) dan memblokir seluruh tombol Sync manual agar tidak ada perubahan data saat Anda membuat Backup untuk di-import ke HARENT Portal.
                    </p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" {{ $syncFrozen ? 'checked' : '' }} onchange="this.form.submit()" class="sr-only peer">
                        <div class="w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-rose-600"></div>
                    </label>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition-all {{ $syncFrozen ? 'bg-slate-700 hover:bg-slate-800 text-white' : 'bg-rose-600 hover:bg-rose-700 text-white' }}">
                        {{ $syncFrozen ? 'Buka Kunci Sync' : 'Bekukan Semua Sync' }}
                    </button>
                </div>
            </div>
        </form>

        {{-- TOGGLE 3: Auto-Redirect to HARENT Portal --}}
        <form action="{{ route('admin.cutover.toggle') }}" method="POST"
              class="p-5 rounded-2xl bg-white dark:bg-slate-900 border-2 shadow-sm transition-all {{ $redirectEnabled ? 'border-indigo-400 dark:border-indigo-700 bg-indigo-50/40 dark:bg-indigo-950/20' : 'border-slate-200 dark:border-slate-800' }}">
            @csrf
            <input type="hidden" name="feature" value="redirect_enabled">
            <input type="hidden" name="enabled" value="{{ $redirectEnabled ? '0' : '1' }}">

            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[11px] font-bold">TOGGLE 3</span>
                        <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">Auto-Redirect ke HARENT Portal</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $redirectEnabled ? 'bg-indigo-600 text-white' : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                            {{ $redirectEnabled ? 'ON — AUTO-REDIRECT AKTIF' : 'OFF' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Saat <strong>ON</strong>: setiap user non-admin yang membuka aplikasi lama (termasuk <code>/</code> dan <code>/login</code>) otomatis di-logout dan langsung dialihkan (<code>302</code>) ke URL HARENT Portal baru.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px]">
                        <span class="text-slate-500 dark:text-slate-400">Target URL:</span>
                        <code class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-indigo-700 dark:text-indigo-300 font-mono">
                            {{ $redirectUrl ?: '(Belum diisi — isi di bawah terlebih dahulu)' }}
                        </code>
                        <span class="text-slate-500 dark:text-slate-400 ml-1">Admin Bypass Login:</span>
                        <code class="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 font-mono">{{ $adminBypassUrl }}</code>
                        <button type="button" @click="copyBypassUrl('{{ $adminBypassUrl }}')"
                                class="px-2 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-300 font-semibold"
                                x-text="copied ? 'Copied!' : 'Copy'"></button>
                    </div>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" {{ $redirectEnabled ? 'checked' : '' }} onchange="this.form.submit()" class="sr-only peer">
                        <div class="w-12 h-6 bg-slate-300 dark:bg-slate-700 rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                    </label>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl text-xs font-bold shadow-sm transition-all {{ $redirectEnabled ? 'bg-slate-700 hover:bg-slate-800 text-white' : 'bg-indigo-600 hover:bg-indigo-700 text-white' }}">
                        {{ $redirectEnabled ? 'Matikan Redirect' : 'Aktifkan Redirect' }}
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Message & Redirect URL Config Form --}}
    <form action="{{ route('admin.cutover.settings') }}" method="POST"
          class="p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
        @csrf
        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 uppercase tracking-wider">Pengaturan Pesan &amp; URL Tujuan</h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="cutover_redirect_url" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">
                    URL Tujuan HARENT Portal (untuk Toggle 3)
                </label>
                <input type="url" id="cutover_redirect_url" name="redirect_url"
                       value="{{ old('redirect_url', $redirectUrl) }}"
                       placeholder="https://portal.hartonomotor-group.com"
                       class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
            </div>

            <div>
                <label for="cutover_maintenance_message" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">
                    Pesan Banner Maintenance di Halaman Login (untuk Toggle 1)
                </label>
                <input type="text" id="cutover_maintenance_message" name="maintenance_message"
                       value="{{ old('maintenance_message', $maintenanceMessage) }}"
                       maxlength="500"
                       class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-all">
                Simpan Pengaturan
            </button>
        </div>
    </form>
</div>

<script>
function cutoverPanel() {
    return {
        syncFrozen: @json($syncFrozen),
        sync: @json($syncInfo),
        activeNonAdminSessions: @json($activeNonAdminSessions),
        copied: false,
        timer: null,

        startPolling() {
            this.timer = setInterval(() => this.refreshStatus(), 5000);
        },

        async refreshStatus() {
            try {
                const res = await fetch('{{ route("admin.cutover.status") }}', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) return;
                const data = await res.json();
                this.syncFrozen = !!data.sync_frozen;
                if (data.sync) this.sync = data.sync;
                if (typeof data.active_non_admin_sessions === 'number') {
                    this.activeNonAdminSessions = data.active_non_admin_sessions;
                }
            } catch (e) {}
        },

        copyBypassUrl(url) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(url);
                this.copied = true;
                setTimeout(() => { this.copied = false; }, 2000);
            }
        }
    };
}
</script>
@endsection
