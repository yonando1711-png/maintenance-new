@php
    $lastOdooSyncLabel = 'Belum pernah sync';
    $lastOdooSyncTitle = 'Data belum pernah disinkronkan dari Odoo';
    $hasLastOdooSync = false;

    try {
        $rawLastSync = \App\Models\OdooSetting::query()->value('last_sync');
        if ($rawLastSync) {
            $parsedSync = \Carbon\Carbon::parse($rawLastSync)->timezone('Asia/Jakarta');
            $lastOdooSyncLabel = $parsedSync->format('d M Y, H:i') . ' WIB';
            $lastOdooSyncTitle = 'Terakhir sync dari Odoo: ' . $parsedSync->format('d M Y H:i:s') . ' WIB (' . $parsedSync->diffForHumans() . ')';
            $hasLastOdooSync = true;
        }
    } catch (\Throwable $e) {
        // Keep fallback label if settings table is unavailable
    }
@endphp

<div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-medium border shadow-sm whitespace-nowrap {{ $hasLastOdooSync ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700' }}"
     title="{{ $lastOdooSyncTitle }}">
    <span class="w-2 h-2 rounded-full flex-shrink-0 {{ $hasLastOdooSync ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
    <span class="opacity-75">Last Sync:</span>
    <span class="font-semibold">{{ $lastOdooSyncLabel }}</span>
</div>
