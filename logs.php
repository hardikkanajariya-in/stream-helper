<?php
require_once __DIR__ . '/auth.php';
$streams = load_streams();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Logs - <?= e(panel_config('app_name')) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="min-h-screen premium-bg text-white">
<div class="mx-auto max-w-7xl px-5 py-6 lg:px-8">
    <header class="mb-7 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <p class="text-sm uppercase tracking-[0.35em] text-cyan-300/80">Logs</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight md:text-4xl">System Logs</h1>
            <p class="mt-2 text-slate-400">View panel logs and stream-specific FFmpeg logs.</p>
        </div>
        <div class="flex gap-3">
            <a href="/index.php" class="btn-soft">Dashboard</a>
            <a href="/create-stream.php" class="btn-primary">New Stream</a>
        </div>
    </header>

    <section class="glass rounded-3xl p-6">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label class="mb-2 block text-sm font-medium text-slate-300">Log source</label>
                <select id="log-source" class="select-premium">
                    <option value="panel">Panel log</option>
                    <?php foreach ($streams as $stream): ?>
                        <option value="<?= e($stream['id']) ?>"><?= e($stream['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="mb-2 block text-sm font-medium text-slate-300">Lines</label>
                <input id="log-lines" type="number" class="input-premium" value="200" min="20" max="1000">
            </div>
            <div class="flex items-end gap-3">
                <button class="btn-primary" onclick="refreshLogsPage()">Refresh</button>
                <label class="flex items-center gap-2 text-sm text-slate-300">
                    <input id="auto-log-refresh" type="checkbox" checked class="h-5 w-5 rounded bg-slate-900">
                    Auto
                </label>
            </div>
        </div>
        <pre id="logs-output" class="mono-log mt-6 min-h-[520px] overflow-auto rounded-2xl border border-slate-700/40 bg-slate-950/70 p-4 text-xs text-slate-300">Loading...</pre>
    </section>
</div>
<script src="/assets/app.js"></script>
<script>
initLogsPage();
</script>
</body>
</html>
