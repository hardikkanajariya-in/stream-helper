<?php
require_once __DIR__ . '/auth.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(panel_config('app_name')) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="min-h-screen premium-bg text-white">
    <div class="mx-auto max-w-7xl px-5 py-6 lg:px-8">
        <header class="mb-7 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <p class="text-sm uppercase tracking-[0.35em] text-cyan-300/80">Stream Control Center</p>
                <h1 class="mt-2 text-3xl font-black tracking-tight md:text-4xl">Welcome Hardik</h1>
                <p class="mt-2 text-slate-400">Real-time VPS monitoring and YouTube stream management.</p>
            </div>
            <div class="flex gap-3">
                <a href="/create-stream.php" class="btn-primary">New Stream</a>
                <a href="/logs.php" class="btn-soft">Logs</a>
                <a href="/logout.php" class="btn-soft btn-danger">Logout</a>
            </div>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6" id="metrics-grid">
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="flex items-center justify-between"><span class="text-sm text-slate-400">CPU</span><span id="metric-time" class="text-xs text-slate-500">--</span></div>
                <div class="mt-3 text-3xl font-black"><span id="cpu-value">0</span>%</div>
                <div class="mt-4 progress-track"><div id="cpu-bar" class="progress-fill" style="width:0%"></div></div>
            </div>
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="text-sm text-slate-400">RAM</div>
                <div class="mt-3 text-3xl font-black"><span id="ram-value">0</span>%</div>
                <div class="mt-1 text-xs text-slate-400" id="ram-meta">--</div>
                <div class="mt-4 progress-track"><div id="ram-bar" class="progress-fill" style="width:0%"></div></div>
            </div>
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="text-sm text-slate-400">Disk</div>
                <div class="mt-3 text-3xl font-black"><span id="disk-value">0</span>%</div>
                <div class="mt-1 text-xs text-slate-400" id="disk-meta">--</div>
                <div class="mt-4 progress-track"><div id="disk-bar" class="progress-fill" style="width:0%"></div></div>
            </div>
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="text-sm text-slate-400">Upload</div>
                <div class="mt-3 text-2xl font-black" id="upload-value">0 KB/s</div>
                <div class="mt-1 text-xs text-slate-400">Outbound traffic</div>
            </div>
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="text-sm text-slate-400">Download</div>
                <div class="mt-3 text-2xl font-black" id="download-value">0 KB/s</div>
                <div class="mt-1 text-xs text-slate-400">Inbound traffic</div>
            </div>
            <div class="glass rounded-3xl p-5 card-hover xl:col-span-1">
                <div class="text-sm text-slate-400">Server</div>
                <div class="mt-3 text-2xl font-black" id="uptime-value">--</div>
                <div class="mt-1 text-xs text-slate-400"><span id="ffmpeg-count">0</span> FFmpeg process</div>
            </div>
        </section>

        <section class="mt-8">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-black">Streams</h2>
                    <p class="text-sm text-slate-400">Start, stop and monitor all configured streams.</p>
                </div>
                <button class="btn-soft" onclick="refreshAll()">Refresh</button>
            </div>
            <div id="streams-list" class="grid gap-5 lg:grid-cols-2"></div>
        </section>

        <section class="mt-8 glass rounded-3xl p-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-black">Recent Panel Activity</h2>
                    <p class="text-sm text-slate-400">Auto-refreshes with system logs.</p>
                </div>
                <span id="toast" class="text-sm text-slate-400"></span>
            </div>
            <pre id="panel-log" class="mono-log mt-4 max-h-72 overflow-auto rounded-2xl border border-slate-700/40 bg-slate-950/70 p-4 text-xs text-slate-300">Loading...</pre>
        </section>
    </div>

    <script src="/assets/app.js"></script>
</body>
</html>
