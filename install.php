<?php
define('ROOT_PATH', __DIR__);
define('CONFIG_FILE', ROOT_PATH . '/config/config.php');

if (file_exists(CONFIG_FILE)) {
    header('Location: /');
    exit;
}

require_once ROOT_PATH . '/database/schema.php';

$error = '';
$installed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = trim((string)($_POST['db_host'] ?? 'localhost'));
    $dbPort = trim((string)($_POST['db_port'] ?? '3306'));
    $dbName = trim((string)($_POST['db_name'] ?? ''));
    $dbUser = trim((string)($_POST['db_user'] ?? ''));
    $dbPass = (string)($_POST['db_pass'] ?? '');

    $adminUser  = trim((string)($_POST['admin_user'] ?? ''));
    $adminEmail = trim((string)($_POST['admin_email'] ?? ''));
    $adminPass  = (string)($_POST['admin_pass'] ?? '');
    $seedDemo   = isset($_POST['seed_demo']);

    if ($dbName === '' || $dbUser === '' || $adminUser === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 6) {
        $error = 'Mohon lengkapi semua kolom dengan benar (password admin minimal 6 karakter).';
    } else {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            run_database_migrations($pdo, $seedDemo);

            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash)");
            $stmt->execute([$adminUser, $adminEmail, $hash]);

            $secretKey = bin2hex(random_bytes(24));
            $configContent = "<?php\nreturn " . var_export([
                'db' => [
                    'host'    => $dbHost,
                    'port'    => $dbPort,
                    'name'    => $dbName,
                    'user'    => $dbUser,
                    'pass'    => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'app' => [
                    'secret_key' => $secretKey,
                    'timezone'   => 'Asia/Jakarta',
                ],
            ], true) . ";\n";

            if (!is_dir(ROOT_PATH . '/config')) {
                mkdir(ROOT_PATH . '/config', 0755, true);
            }

            if (file_put_contents(CONFIG_FILE, $configContent) === false) {
                throw new RuntimeException('Gagal menulis file config/config.php. Pastikan izin folder config/ writable (chown www:www).');
            }

            $installed = true;
        } catch (Throwable $e) {
            $error = 'Gagal instalasi: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Installer — Pojok Digital Store</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl p-6 sm:p-8 space-y-6">
    <?php if ($installed): ?>
        <div class="text-center space-y-4 py-4">
            <div class="text-5xl">🎉</div>
            <h1 class="text-2xl font-extrabold text-slate-900">Instalasi Berhasil!</h1>
            <p class="text-sm text-slate-600">Database, tabel toko, produk awal, dan akun admin Anda telah siap digunakan.</p>
            <div class="flex flex-col sm:flex-row gap-3 justify-center pt-3">
                <a href="/" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-6 py-3 rounded-xl transition">Lihat Etalase Toko →</a>
                <a href="/admin" class="bg-slate-900 hover:bg-slate-800 text-white font-bold px-6 py-3 rounded-xl transition">Masuk Admin Panel</a>
            </div>
        </div>
    <?php else: ?>
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-indigo-600">Setup Cepat 1 Langkah</span>
            <h1 class="text-2xl font-extrabold text-slate-900 mt-1">Instalasi Pojok Digital Store</h1>
            <p class="text-sm text-slate-500 mt-1">Masukkan info database MySQL dari menu <strong>Databases</strong> aaPanel Anda.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-5">
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                <h2 class="text-sm font-bold text-slate-900">1. Koneksi Database MySQL</h2>
                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="block text-xs font-bold text-slate-600 mb-1">Host</label>
                        <input type="text" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Port</label>
                        <input type="text" name="db_port" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Database *</label>
                    <input type="text" name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required placeholder="Contoh: pojokdigital" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Username Database *</label>
                        <input type="text" name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Password Database</label>
                        <input type="password" name="db_pass" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                </div>
            </div>

            <div class="bg-indigo-50/60 border border-indigo-100 rounded-xl p-4 space-y-3">
                <h2 class="text-sm font-bold text-indigo-950">2. Akun Admin Toko</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Username Admin *</label>
                        <input type="text" name="admin_user" value="<?= htmlspecialchars($_POST['admin_user'] ?? 'adminpojok', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Email Admin *</label>
                        <input type="email" name="admin_email" value="<?= htmlspecialchars($_POST['admin_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required placeholder="admin@pojokdigital.store" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Password Admin (min. 6 karakter) *</label>
                    <input type="password" name="admin_pass" required minlength="6" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm font-medium text-slate-700 cursor-pointer">
                <input type="checkbox" name="seed_demo" value="1" checked class="accent-indigo-600">
                Isi kategori & 6 produk digital contoh (bisa diedit/hapus nanti)
            </label>

            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 rounded-xl shadow-sm transition">
                Pasang Sekarang →
            </button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
