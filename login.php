<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
ensure_runtime_dirs();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    if (hash_equals(panel_password(), $password)) {
        $_SESSION['panel_logged_in'] = true;
        csrf_token();
        header('Location: /index.php');
        exit;
    }
    $error = 'Invalid password';
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="/assets/style.css"></head>
<body class="min-h-screen flex items-center justify-center text-white premium-bg">
<form method="post" class="glass w-full max-w-md p-8 rounded-3xl space-y-5">
  <div><div class="tracking-[0.4em] text-cyan-300 text-sm">STREAM CONTROL CENTER</div><h1 class="text-4xl font-black mt-3">Welcome Hardik</h1><p class="text-slate-400 mt-2">Enter password to open your panel.</p></div>
  <?php if ($error): ?><div class="rounded-xl bg-red-500/15 border border-red-500/30 text-red-200 px-4 py-3"><?=htmlspecialchars($error)?></div><?php endif; ?>
  <input name="password" type="password" autofocus placeholder="Password" class="w-full rounded-2xl bg-slate-950/70 border border-white/10 px-4 py-4 outline-none focus:border-cyan-400">
  <button class="btn-primary w-full justify-center" data-loader>Login</button>
</form>
</body></html>
