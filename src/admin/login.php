<?php
if (is_admin_logged_in()) {
    redirect_to('/admin');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1");
    $stmt->execute([$username, $username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        redirect_to('/admin');
    }

    set_flash('error', 'Username/Email atau Password salah.');
    redirect_to('/admin/login');
}

$siteName = setting($pdo, 'site_name', 'Pojok Digital');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — <?= e($siteName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-7 sm:p-8 space-y-6">
        <div class="text-center">
            <div class="w-12 h-12 rounded-2xl bg-indigo-600 text-white font-extrabold text-xl flex items-center justify-center mx-auto mb-3">P</div>
            <h1 class="text-2xl font-extrabold text-slate-900">Admin Panel</h1>
            <p class="text-sm text-slate-500 mt-1"><?= e($siteName) ?></p>
        </div>

        <?php if ($flash = get_flash()): ?>
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-medium">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/admin/login" class="space-y-4">
            <?= csrf_field() ?>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1">Username atau Email</label>
                <input type="text" name="username" required autofocus
                       class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required
                       class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 outline-none">
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 rounded-xl transition shadow-sm">
                Masuk ke Dashboard →
            </button>
        </form>

        <div class="text-center pt-2">
            <a href="/" class="text-xs font-semibold text-slate-500 hover:text-indigo-600">← Kembali ke Toko</a>
        </div>
    </div>
</body>
</html>
