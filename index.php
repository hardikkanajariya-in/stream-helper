<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_login(); ensure_runtime_dirs(); $csrf = csrf_token();
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Stream Panel</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="/assets/style.css"><script>window.CSRF_TOKEN='<?=htmlspecialchars($csrf)?>';</script></head>
<body class="premium-bg text-white min-h-screen">
<div class="max-w-7xl mx-auto px-6 py-8">
  <header class="flex flex-wrap gap-4 items-center justify-between mb-8">
    <div><div class="tracking-[0.5em] text-cyan-300 text-sm">STREAM CONTROL CENTER</div><h1 class="text-4xl font-black mt-3">Welcome Hardik</h1><p class="text-slate-400 mt-2">Real-time VPS monitoring and YouTube stream management.</p></div>
    <nav class="flex gap-3"><a class="btn-primary" href="/create-stream.php">New Stream</a><a class="btn-ghost" href="/storage.php">Storage</a><a class="btn-ghost" href="/logs.php">Logs</a><a class="btn-ghost" href="/logout.php">Logout</a></nav>
  </header>
  <section id="metrics" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 mb-8">
    <?php foreach(['CPU','RAM','Disk','Upload','Download','Server'] as $m): ?><div class="glass rounded-3xl p-5 min-h-36"><div class="text-slate-400 mb-4"><?=$m?></div><div class="text-3xl font-black" id="metric-<?=strtolower($m)?>">--</div><div class="text-sm text-slate-400 mt-2" id="metric-<?=strtolower($m)?>-sub">Loading</div><div class="h-2 bg-slate-700 rounded-full mt-4 overflow-hidden"><div id="bar-<?=strtolower($m)?>" class="h-full bg-gradient-to-r from-cyan-400 to-blue-500 rounded-full" style="width:0%"></div></div></div><?php endforeach; ?>
  </section>
  <section class="mb-6 flex items-center justify-between"><div><h2 class="text-2xl font-black">Streams</h2><p class="text-slate-400">Start, stop and monitor all configured streams.</p></div><button class="btn-ghost" onclick="loadStreams(this)" data-loader>Refresh</button></section>
  <section id="streams" class="glass rounded-3xl p-6 min-h-48"></section>
</div>
<script src="/assets/app.js"></script><script>setInterval(loadMetrics,2000); loadMetrics(); loadStreams();</script>
</body></html>
