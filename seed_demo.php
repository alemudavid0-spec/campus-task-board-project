<?php
/**
 * Campus Task Board — one-command demo database seeder.
 *
 * Reads schema.sql (schema + demo data), recreates the database, and loads every
 * statement. Works from the command line:
 *
 *     php seed_demo.php
 *
 * ...or from the browser (requires an explicit confirmation so nobody can reset
 * the live database by accident):
 *
 *     http://localhost/campus_task_board/seed_demo.php?confirm=1
 *
 * Connection settings come from environment variables (DB_HOST, DB_PORT, DB_USER,
 * DB_PASS, DB_NAME) with the same WAMP defaults as config/db.php.
 */

declare(strict_types=1);

date_default_timezone_set('Africa/Addis_Ababa');

$isCli = PHP_SAPI === 'cli';

function seed_env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function seed_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$dbHost = seed_env('DB_HOST', '127.0.0.1');
$dbPort = seed_env('DB_PORT', '3307');
$dbUser = seed_env('DB_USER', 'root');
$dbPass = seed_env('DB_PASS', '');
$dbName = seed_env('DB_NAME', 'campus_task_board');

/* Basic identifier safety: the database name is inserted into DDL, which cannot be prepared. */
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
    $message = 'DB_NAME may only contain letters, digits and underscores.';
    if ($isCli) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

$schemaPath = __DIR__ . '/schema.sql';
$confirmed = $isCli || (($_GET['confirm'] ?? '') === '1');

if (!$isCli) {
    header('Content-Type: text/html; charset=UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seed demo database | Campus Task Board</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f4f5f7; color: #111827; line-height: 1.6; }
        .box { max-width: 720px; margin: 40px auto; padding: 32px; background: #fff; border: 1px solid #e5e7eb; border-radius: 20px; box-shadow: 0 24px 50px -30px rgba(17, 24, 39, .35); }
        h1 { margin: 0 0 8px; font-size: 1.5rem; letter-spacing: -.02em; }
        p { margin: 0 0 12px; }
        code { background: #fff1ec; color: #c2410c; padding: 2px 7px; border-radius: 6px; font-size: .92em; }
        pre { background: #18181b; color: #f4f4f5; padding: 16px; border-radius: 12px; overflow: auto; font-size: .85rem; line-height: 1.55; }
        .ok { color: #047857; font-weight: 700; }
        .bad { color: #b91c1c; font-weight: 700; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
        .btn { display: inline-flex; align-items: center; padding: 10px 18px; border-radius: 999px; font-weight: 700; text-decoration: none; font-size: .9rem; }
        .btn--primary { background: #18181b; color: #fff; }
        .btn--ghost { border: 1px solid #d1d5db; color: #374151; }
        .warn { background: #fffbeb; border: 1px solid #fcd34d; color: #78350f; padding: 12px 16px; border-radius: 12px; margin: 16px 0; }
    </style>
</head>
<body>
<main class="box">
    <h1>Seed demo database</h1>
    <?php
    if (!$confirmed) {
        ?>
        <div class="warn">
            <strong>This recreates the database.</strong> Every table in <code><?= seed_h($dbName) ?></code> is dropped and rebuilt from <code>schema.sql</code> with the demo accounts and demo tasks. Any real data you entered will be lost.
        </div>
        <p>Open <a href="?confirm=1"><code>seed_demo.php?confirm=1</code></a> to run the seeder, or run <code>php seed_demo.php</code> from the project folder.</p>
        <div class="actions">
            <a class="btn btn--primary" href="?confirm=1">Yes, reset and seed the database</a>
            <a class="btn btn--ghost" href="index.php">Cancel</a>
        </div>
        <?php
        echo '</main></body></html>';
        exit;
    }

    $log = [];
    $failed = false;
    $errorMessage = '';
    $statementCount = 0;
    $startedAt = microtime(true);

    try {
        if (!is_file($schemaPath) || !is_readable($schemaPath)) {
            throw new RuntimeException('schema.sql was not found next to seed_demo.php.');
        }

        $lines = file($schemaPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('schema.sql could not be read.');
        }

        /* 1. Split schema.sql into statements. Comment lines (starting with --) and blank lines are skipped. */
        $statements = [];
        $buffer = '';
        foreach ($lines as $lineNumber => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
                continue;
            }
            $buffer .= $line . "\n";
            if (substr($trimmed, -1) === ';') {
                $statement = trim($buffer);
                if ($statement !== '' && $statement !== ';') {
                    $statements[] = $statement;
                }
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            throw new RuntimeException('schema.sql has an unterminated statement near the end of the file.');
        }
        if (empty($statements)) {
            throw new RuntimeException('No SQL statements were found in schema.sql.');
        }

        $dsn = 'mysql:host=' . $dbHost . ';port=' . $dbPort . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec("SET time_zone = '+03:00'");
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . $dbName . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `" . $dbName . "`");
        $log[] = 'Database `' . $dbName . '` selected on ' . $dbHost . ':' . $dbPort . ' as ' . $dbUser . '.';

        /* 2. Run every statement. CREATE DATABASE / USE in the file are replaced by our DB_NAME-aware versions. */
        foreach ($statements as $statement) {
            if (preg_match('/^(CREATE\s+DATABASE|USE\s)/i', $statement)) {
                continue;
            }
            $preview = preg_replace('/\s+/', ' ', $statement);
            $pdo->exec($statement);
            $statementCount++;
            $log[] = 'OK  ' . (strlen($preview) > 110 ? substr($preview, 0, 107) . '...' : $preview);
        }

        /* 3. Verify the demo accounts and report row counts. */
        $counts = [];
        foreach (['users', 'tasks', 'applications', 'reviews', 'disputes', 'notifications'] as $table) {
            $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
        }

        $accounts = [
            'admin@wcu.edu.et' => 'admin123',
            'provider@campus.edu' => '123456',
            'club@hossana.org' => '123456',
            'hanna@campus.edu' => '123456',
            'dawit@campus.edu' => '123456',
        ];
        $hashStmt = $pdo->prepare('SELECT password FROM users WHERE email = ? LIMIT 1');
        foreach ($accounts as $email => $plain) {
            $hashStmt->execute([$email]);
            $hash = $hashStmt->fetchColumn();
            if ($hash === false || !password_verify($plain, (string) $hash)) {
                throw new RuntimeException('Password check failed for demo account ' . $email . '.');
            }
        }

        $elapsed = number_format(microtime(true) - $startedAt, 2);
        ?>
        <p class="ok">Demo database seeded successfully.</p>
        <p><?= (int) $statementCount ?> statements ran in <?= seed_h($elapsed) ?>s. All demo password hashes verified with <code>password_verify()</code>.</p>
        <pre><?= seed_h(implode("\n", $log)) ?></pre>
        <p><strong>Row counts:</strong>
            <?php
            $countParts = [];
            foreach ($counts as $table => $count) {
                $countParts[] = $table . ' = ' . $count;
            }
            echo seed_h(implode(' · ', $countParts));
            ?>
        </p>
        <p><strong>Demo logins:</strong> Admin <code>admin@wcu.edu.et</code> / <code>admin123</code> · Active provider <code>provider@campus.edu</code> / <code>123456</code> · Pending provider <code>club@hossana.org</code> / <code>123456</code> · Students <code>hanna@campus.edu</code> and <code>dawit@campus.edu</code> / <code>123456</code>.</p>
        <div class="actions">
            <a class="btn btn--primary" href="index.php">Open Campus Task Board</a>
            <a class="btn btn--ghost" href="login.php">Go to login</a>
        </div>
        <?php
    } catch (Throwable $exception) {
        $failed = true;
        $errorMessage = $exception->getMessage();
        ?>
        <p class="bad">Seeding failed.</p>
        <div class="warn"><?= seed_h($errorMessage) ?></div>
        <p>Check that WAMP (or XAMPP) MySQL/MariaDB is running, that the credentials in <code>config/db.php</code> / environment variables are correct, and that <code>schema.sql</code> is next to this file.</p>
        <?php
        if (!empty($log)) {
            echo '<pre>' . seed_h(implode("\n", $log)) . '</pre>';
        }
        ?>
        <div class="actions">
            <a class="btn btn--primary" href="?confirm=1">Try again</a>
            <a class="btn btn--ghost" href="index.php">Back to app</a>
        </div>
        <?php
    }
    ?>
</main>
</body>
</html>
<?php
if ($isCli) {
    /* The browser markup above is also printed in the terminal, followed by a plain-text summary. */
}
exit($failed ? 1 : 0);
