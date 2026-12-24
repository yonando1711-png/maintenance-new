<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>App Under Maintenance - SDP Maintenance</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        }
    </script>
</head>
<body class="min-h-screen bg-slate-100 dark:bg-[#070b18] text-slate-800 dark:text-slate-100 flex flex-col items-center justify-center p-6 selection:bg-indigo-500 selection:text-white">
    <div class="w-full max-w-lg text-center space-y-6">
        {{-- Logo --}}
        <div class="flex justify-center">
            <img src="{{ \App\Models\Setting::get('app_logo_path', asset('images/harent-logo.png')) }}"
                 alt="HARENT"
                 class="h-14 w-auto object-contain">
        </div>

        {{-- Main Card --}}
        <div class="bg-white dark:bg-[#0f1629] border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl p-8 sm:p-10 space-y-6">
            {{-- Icon --}}
            <div class="mx-auto w-20 h-20 rounded-2xl bg-amber-100 dark:bg-amber-500/15 border border-amber-300 dark:border-amber-500/40 flex items-center justify-center text-amber-600 dark:text-amber-400">
                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                          d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                          d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
            </div>

            {{-- Status Pill --}}
            <div>
                <span class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300 text-xs font-extrabold uppercase tracking-widest">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                    Under Maintenance
                </span>
            </div>

            {{-- Headline & Message --}}
            <div class="space-y-2.5">
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">
                    App Under Maintenance
                </h1>
                <p class="text-sm sm:text-base text-slate-600 dark:text-slate-300 leading-relaxed">
                    {{ $message ?? \App\Support\CutoverControl::maintenanceMessage() }}
                </p>
            </div>

            {{-- Divider & Reassurance --}}
            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-center gap-3 text-xs text-slate-500 dark:text-slate-400">
                <span>Mohon maaf atas ketidaknyamanannya. Silakan coba kembali beberapa saat lagi.</span>
            </div>

            <div>
                <button type="button" onclick="window.location.reload()"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Muat Ulang Halaman
                </button>
            </div>
        </div>

        <p class="text-xs text-slate-400 dark:text-slate-500">
            &copy; {{ date('Y') }} IT Dept HRM Surabaya &bull; SDP Maintenance
        </p>
    </div>
</body>
</html>
