<?php
require_once __DIR__ . '/helpers.php';
if (is_logged_in()) {
    header('Location: /index.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    if (login_attempt($password)) {
        header('Location: /index.php');
        exit;
    }
    $error = 'Wrong password. Please try again.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - <?= e(panel_config('app_name')) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body class="min-h-screen text-white premium-bg flex items-center justify-center p-6">
    <div class="w-full max-w-md glass rounded-3xl p-8">
        <div class="mb-8 text-center">
            <div class="mx-auto mb-5 h-16 w-16 rounded-2xl bg-gradient-to-br from-cyan-400 to-blue-600 flex items-center justify-center shadow-xl shadow-blue-900/40">
                <span class="text-2xl font-black">SP</span>
            </div>
            <p class="text-sm uppercase tracking-[0.35em] text-cyan-300/80">Welcome</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight">Hardik</h1>
            <p class="mt-2 text-slate-400">Enter your panel password to continue.</p>
        </div>

        <?php if ($error): ?>
            <div class="mb-5 rounded-2xl border border-rose-400/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-200"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-5">
            <div>
                <label class="mb-2 block text-sm font-medium text-slate-300">Password</label>
                <input type="password" name="password" autofocus required class="input-premium" placeholder="Enter password">
            </div>
            <button class="btn-primary w-full" type="submit">Open Dashboard</button>
        </form>
    </div>
</body>
</html>
