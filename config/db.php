<?php
declare(strict_types=1);

/**
 * Campus Task Board — Wachemo University
 * Database connection, session bootstrap and shared helpers.
 * Stack: PHP 8.1+ (PDO) + MySQL/MariaDB + Vanilla JS. No external libraries.
 */

date_default_timezone_set('Africa/Addis_Ababa');

/**
 * Read an environment variable (useful for automated tests) or fall back to the
 * WAMP defaults used for this project. WAMP's MariaDB on the development PC
 * listens on port 3307; set DB_PORT=3306 for a standard XAMPP/MySQL setup.
 */
function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_PORT', env_value('DB_PORT', '3307'));
define('DB_NAME', env_value('DB_NAME', 'campus_task_board'));
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASS', ''));

/* --------------------------------------------------------------------------
 * Base URL detection (the project may live in /campus_task_board or at root)
 * ----------------------------------------------------------------------- */
function detect_app_base(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    $leaf = basename($dir);
    if (in_array($leaf, ['student', 'provider', 'admin'], true)) {
        $dir = rtrim(str_replace('\\', '/', dirname($dir)), '/');
    }
    return ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : $dir;
}

define('APP_BASE', detect_app_base());

/**
 * Build an application URL that works from any folder depth.
 * url('task.php?task_id=4') => /campus_task_board/task.php?task_id=4
 */
function url(string $path = ''): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    if ($path !== '' && $path[0] === '#') {
        return $path;
    }
    return APP_BASE . '/' . ltrim($path, '/');
}

/** Current route relative to the app root, e.g. "student/dashboard.php". */
function current_route(): string
{
    $route = current_script_route();
    return $route;
}

function current_script_route(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (APP_BASE !== '' && strpos($script, APP_BASE . '/') === 0) {
        $script = substr($script, strlen(APP_BASE) + 1);
    }
    return ltrim($script, '/');
}

require_once __DIR__ . '/../includes/icons.php';

/* --------------------------------------------------------------------------
 * Secure session bootstrap
 * ----------------------------------------------------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* --------------------------------------------------------------------------
 * PDO connection
 * ----------------------------------------------------------------------- */
try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Keep MySQL's NOW()/CURDATE() aligned with the PHP timezone above.
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $exception) {
    error_log('Campus Task Board database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Database connection error</title>'
        . '<style>body{margin:0;font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f4f5f7;color:#111827;display:grid;place-items:center;min-height:100vh;padding:24px}'
        . '.box{max-width:580px;background:#fff;border-radius:20px;border:1px solid #e5e7eb;padding:32px;box-shadow:0 24px 50px -30px rgba(17,24,39,.35)}'
        . 'h1{margin-top:0;color:#111827;font-size:1.5rem}p{line-height:1.6}code{background:#fff1ec;color:#c2410c;padding:2px 7px;border-radius:6px}</style></head><body>'
        . '<div class="box"><h1>We could not connect to the database</h1>'
        . '<p>Make sure MySQL/MariaDB is running in WAMP (or XAMPP), then import <code>schema.sql</code> into phpMyAdmin '
        . '(or run <code>php seed_demo.php</code> from the project folder). Check that the credentials and port in '
        . '<code>config/db.php</code> match your server.</p>'
        . '</div></body></html>';
    exit;
}

// Keep the cached session user in sync (detects admin suspensions immediately).
refresh_session_user($pdo);

/* --------------------------------------------------------------------------
 * Output escaping
 * ----------------------------------------------------------------------- */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* --------------------------------------------------------------------------
 * Authentication helpers
 * ----------------------------------------------------------------------- */
function current_user(): ?array
{
    return (isset($_SESSION['user']) && is_array($_SESSION['user'])) ? $_SESSION['user'] : null;
}

function current_user_id(): ?int
{
    $user = current_user();
    return $user !== null ? (int) $user['user_id'] : null;
}

function current_role(): ?string
{
    $user = current_user();
    return $user !== null ? (string) $user['role'] : null;
}

function is_logged_in(): bool
{
    return current_user_id() !== null;
}

function role_label(?string $role): string
{
    switch ($role) {
        case 'student':
            return 'Student';
        case 'provider':
            return 'Provider';
        case 'admin':
            return 'Admin';
        default:
            return 'Guest';
    }
}

function role_home(?string $role): string
{
    switch ($role) {
        case 'student':
            return url('student/dashboard.php');
        case 'provider':
            return url('provider/dashboard.php');
        case 'admin':
            return url('admin/dashboard.php');
        default:
            return url('index.php');
    }
}

/**
 * Store the authenticated user in the session (shared by login & registration checks).
 */
function sign_in_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'user_id' => (int) $user['user_id'],
        'full_name' => (string) $user['full_name'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'account_status' => (string) ($user['account_status'] ?? 'active'),
        'is_verified' => (int) ($user['is_verified'] ?? 0),
        'department' => $user['department'] ?? null,
        'organization_name' => $user['organization_name'] ?? null,
    ];
    unset($_SESSION['csrf_token']);
}

/**
 * Keep the cached session profile in sync with the database. If the account was
 * suspended or deleted by an admin, the session is ended immediately.
 */
function refresh_session_user(PDO $pdo): void
{
    if (empty($_SESSION['user']['user_id'])) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, role, account_status, is_verified, department, organization_name
             FROM users WHERE user_id = ? LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['user']['user_id']]);
        $fresh = $stmt->fetch();
    } catch (Throwable $exception) {
        error_log('Session refresh failed: ' . $exception->getMessage());
        return;
    }

    if (!$fresh || $fresh['account_status'] === 'suspended') {
        unset($_SESSION['user']);
        if ($fresh) {
            flash('error', 'Your account has been suspended. Please contact the administrator.');
        }
        return;
    }

    $_SESSION['user'] = [
        'user_id' => (int) $fresh['user_id'],
        'full_name' => (string) $fresh['full_name'],
        'email' => (string) $fresh['email'],
        'role' => (string) $fresh['role'],
        'account_status' => (string) $fresh['account_status'],
        'is_verified' => (int) $fresh['is_verified'],
        'department' => $fresh['department'] ?? null,
        'organization_name' => $fresh['organization_name'] ?? null,
    ];
}

function is_provider_active(): bool
{
    $user = current_user();
    if ($user === null || ($user['role'] ?? '') !== 'provider') {
        return false;
    }
    return ($user['account_status'] ?? 'pending') === 'active';
}

/**
 * Redirect to a local URL and stop the script.
 */
function redirect_to(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/**
 * Only allow redirects to local application pages (with an optional simple query string).
 * Accepts paths relative to the app root and returns a root-aware URL.
 */
function safe_redirect_target($target, string $fallback = 'index.php'): string
{
    $target = trim((string) $target);
    $fallbackUrl = $fallback === '' ? '' : url($fallback);

    if ($target === '' || strpos($target, '//') === 0 || strpos($target, '://') !== false || strpos($target, '\\') !== false || preg_match('/[\r\n]/', $target)) {
        return $fallbackUrl;
    }

    if (APP_BASE !== '' && strpos($target, APP_BASE . '/') === 0) {
        $target = substr($target, strlen(APP_BASE) + 1);
    }
    $target = ltrim($target, '/');

    if (!preg_match('~^[a-z0-9_\-]+(?:/[a-z0-9_\-]+)?\.php(?:\?[A-Za-z0-9_\-%=&\.\+]*)?(?:#[A-Za-z0-9_\-]+)?$~i', $target)) {
        return $fallbackUrl;
    }

    $path = strtolower((string) strtok($target, '?'));
    if (in_array($path, ['login.php', 'register.php', 'logout.php'], true)) {
        return $fallbackUrl;
    }

    return url($target);
}

/**
 * Logged-out visitors are sent to the login page.
 */
function require_login(string $redirect = ''): void
{
    if (!is_logged_in()) {
        flash('info', 'Please log in to continue.');
        $location = url('login.php');
        if ($redirect !== '') {
            $location .= '?redirect=' . rawurlencode($redirect);
        }
        redirect_to($location);
    }
}

/**
 * Require a specific role. Wrong-role users are sent to their own dashboard.
 */
function require_role(string $role, string $redirect = ''): void
{
    if (!is_logged_in()) {
        flash('info', 'Please log in to continue.');
        $location = url('login.php');
        if ($redirect !== '') {
            $location .= '?redirect=' . rawurlencode($redirect);
        }
        redirect_to($location);
    }

    if (current_role() !== $role) {
        flash('error', 'You do not have permission to open that page.');
        redirect_to(role_home(current_role()));
    }
}

/**
 * Login and registration pages are only for guests.
 */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect_to(role_home(current_role()));
    }
}

/* --------------------------------------------------------------------------
 * Flash messages
 * ----------------------------------------------------------------------- */
function flash(string $type, string $message): void
{
    if (!in_array($type, ['success', 'error', 'warning', 'info'], true)) {
        $type = 'info';
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/* --------------------------------------------------------------------------
 * CSRF protection
 * ----------------------------------------------------------------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function is_valid_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

/* --------------------------------------------------------------------------
 * General formatting and validation helpers
 * ----------------------------------------------------------------------- */
function positive_int_param($value): int
{
    if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) {
        $number = (int) $value;
        return $number > 0 ? $number : 0;
    }
    return 0;
}

function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function lower_text(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function initials(string $name): string
{
    $name = trim((string) preg_replace('/\s+/', ' ', $name));
    if ($name === '') {
        return '?';
    }

    $parts = explode(' ', $name);
    $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1, 'UTF-8') : substr($parts[0], 0, 1);
    $lastPart = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    $last = $lastPart !== ''
        ? (function_exists('mb_substr') ? mb_substr($lastPart, 0, 1, 'UTF-8') : substr($lastPart, 0, 1))
        : '';
    $letters = $first . $last;

    return function_exists('mb_strtoupper') ? mb_strtoupper($letters, 'UTF-8') : strtoupper($letters);
}

function first_name(string $fullName, string $fallback = 'there'): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    return $parts[0] !== '' ? $parts[0] : $fallback;
}

/** Format a money amount in Ethiopian Birr, e.g. "ETB 1,500". */
function etb($amount): string
{
    $amount = (float) $amount;
    $decimals = abs($amount - round($amount)) > 0.004 ? 2 : 0;
    return 'ETB ' . number_format($amount, $decimals, '.', ',');
}

function category_slug($category): string
{
    $map = [
        'Web/IT' => 'web',
        'Design' => 'design',
        'Research' => 'research',
        'Admin' => 'admin',
    ];
    return $map[(string) $category] ?? 'other';
}

function category_options(): array
{
    return ['Web/IT', 'Design', 'Research', 'Admin'];
}

function department_options(): array
{
    return [
        'Software Engineering',
        'Computer Science',
        'Information Systems',
        'Electrical Engineering',
        'Accounting',
    ];
}

function provider_type_options(): array
{
    return ['University Department', 'Student Club', 'Local Business'];
}

function status_label($status): string
{
    return ucwords(str_replace('_', ' ', (string) $status));
}

function status_class($status): string
{
    $slug = preg_replace('/[^a-z_]/', '', strtolower((string) $status));
    return $slug !== '' ? $slug : 'closed';
}

function format_date($date, string $format = 'M j, Y'): string
{
    $date = (string) $date;
    if ($date === '') {
        return '—';
    }
    $timestamp = strtotime($date);
    return $timestamp !== false ? date($format, $timestamp) : $date;
}

function time_ago($datetime): string
{
    $timestamp = strtotime((string) $datetime);
    if ($timestamp === false) {
        return '—';
    }
    $diff = time() - $timestamp;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return (int) floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return (int) floor($diff / 3600) . ' hr ago';
    }
    if ($diff < 604800) {
        return (int) floor($diff / 86400) . ' day' . ((int) floor($diff / 86400) === 1 ? '' : 's') . ' ago';
    }
    return date('M j, Y', $timestamp);
}

function days_until(string $deadline): int
{
    $due = strtotime(substr($deadline, 0, 10));
    $today = strtotime(date('Y-m-d'));
    if ($due === false || $today === false) {
        return 0;
    }
    return (int) round(($due - $today) / 86400);
}

function deadline_is_past(string $deadline): bool
{
    return days_until($deadline) < 0;
}

function days_left_label(string $deadline): string
{
    $days = days_until($deadline);
    if ($days < 0) {
        return 'Deadline passed';
    }
    if ($days === 0) {
        return 'Due today';
    }
    if ($days === 1) {
        return '1 day left';
    }
    return $days . ' days left';
}

function deadline_tag_class(string $deadline): string
{
    $days = days_until($deadline);
    if ($days < 0) {
        return ' deadline-tag--past';
    }
    if ($days <= 3) {
        return ' deadline-tag--urgent';
    }
    return '';
}

/**
 * Return a safe http(s) URL or null. Used for submission links and external buttons.
 */
function safe_external_url($url): ?string
{
    $url = trim((string) $url);
    if ($url === '' || text_length($url) > 500) {
        return null;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $url : null;
}

/**
 * Student submission uploads: allowed extensions, MIME checks and safe storage.
 * Files live in uploads/submissions/ with randomized names (never the original
 * client filename) and are limited to 5 MB.
 */
function submission_upload_max_bytes(): int
{
    return 5 * 1024 * 1024;
}

function submission_allowed_types(): array
{
    return [
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/x-compressed', 'multipart/x-zip'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
        ],
    ];
}

function submission_upload_dir(): string
{
    return dirname(__DIR__) . '/uploads/submissions';
}

function submission_stored_name_is_safe(string $name): bool
{
    return $name !== ''
        && $name === basename($name)
        && (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.(pdf|png|jpe?g|webp|zip|docx)$/i', $name);
}

/**
 * Convert a stored relative path (uploads/submissions/<random>.<ext>) to a URL.
 * Returns null for anything outside the submissions folder.
 */
function submission_file_url($relativePath): ?string
{
    $relativePath = str_replace('\\', '/', trim((string) $relativePath));
    $prefix = 'uploads/submissions/';
    if ($relativePath === '' || strpos($relativePath, $prefix) !== 0) {
        return null;
    }
    $name = substr($relativePath, strlen($prefix));
    if (!submission_stored_name_is_safe($name) || strpos($name, '/') !== false) {
        return null;
    }
    return url($prefix . rawurlencode($name));
}

function submission_file_absolute_path($relativePath): ?string
{
    $relativePath = str_replace('\\', '/', trim((string) $relativePath));
    $prefix = 'uploads/submissions/';
    if ($relativePath === '' || strpos($relativePath, $prefix) !== 0) {
        return null;
    }
    $name = substr($relativePath, strlen($prefix));
    if (!submission_stored_name_is_safe($name) || strpos($name, '/') !== false) {
        return null;
    }
    return submission_upload_dir() . DIRECTORY_SEPARATOR . $name;
}

function format_file_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return max(0, $bytes) . ' B';
}

/**
 * Validate and store an uploaded submission file.
 * Returns the relative path stored in applications.submission_file, or null on failure.
 */
function store_submission_upload(array $file, ?string &$error = null): ?string
{
    $error = null;
    $maxBytes = submission_upload_max_bytes();

    if (!isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])) {
        $error = 'Choose a file to upload, or switch to the submission link option.';
        return null;
    }

    $uploadError = (int) $file['error'];
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a file to upload, or switch to the submission link option.';
        return null;
    }
    if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        $error = 'That file is larger than the 5 MB upload limit.';
        return null;
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        $error = 'The upload did not finish correctly. Please try again.';
        return null;
    }

    $size = (int) $file['size'];
    if ($size <= 0) {
        $error = 'The selected file is empty. Please choose another file.';
        return null;
    }
    if ($size > $maxBytes) {
        $error = 'That file is larger than the 5 MB upload limit.';
        return null;
    }

    $tmpName = (string) $file['tmp_name'];
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $error = 'The upload could not be verified. Please try again.';
        return null;
    }

    $originalName = (string) $file['name'];
    $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
    $allowed = submission_allowed_types();
    if ($extension === '' || !isset($allowed[$extension])) {
        $error = 'Only PDF, PNG, JPG, JPEG, WEBP, ZIP, and DOCX files are allowed.';
        return null;
    }

    $detectedMime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = @$finfo->file($tmpName);
        $detectedMime = is_string($detected) ? strtolower(trim($detected)) : '';
    }
    if ($detectedMime === '' && function_exists('mime_content_type')) {
        $detected = @mime_content_type($tmpName);
        $detectedMime = is_string($detected) ? strtolower(trim($detected)) : '';
    }
    if ($detectedMime === '') {
        $error = 'We could not verify the file type. Please try another file.';
        return null;
    }

    $mimeAliases = [
        'application/x-pdf' => 'application/pdf',
        'image/jpg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'application/x-zip' => 'application/zip',
        'application/x-zip-compressed' => 'application/zip',
        'application/zip-compressed' => 'application/zip',
        'multipart/x-zip' => 'application/zip',
    ];
    $normalizeMime = static function (string $mime) use ($mimeAliases): string {
        $mime = strtolower(trim($mime));
        return $mimeAliases[$mime] ?? $mime;
    };
    $normalizedDetected = $normalizeMime($detectedMime);
    $allowedMimes = array_map($normalizeMime, $allowed[$extension]);
    if (!in_array($normalizedDetected, $allowedMimes, true)) {
        $error = 'The file content does not match its .' . $extension . ' extension. Upload a genuine ' . strtoupper($extension) . ' file.';
        return null;
    }

    // Office Open XML (.docx) and .zip are ZIP containers: make sure they really open
    // and that .docx archives contain a Word document part.
    if (in_array($extension, ['zip', 'docx'], true)) {
        if (!class_exists('ZipArchive')) {
            $error = 'ZIP and DOCX uploads are not available on this server right now.';
            return null;
        }
        $zip = new ZipArchive();
        if (@$zip->open($tmpName) !== true) {
            $error = 'The ' . strtoupper($extension) . ' archive could not be opened.';
            return null;
        }
        if ($extension === 'docx' && $zip->locateName('word/document.xml') === false) {
            $zip->close();
            $error = 'The DOCX file is not a valid Word document.';
            return null;
        }
        $zip->close();
    }

    $directory = submission_upload_dir();
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        $error = 'The upload folder could not be created. Please contact the administrator.';
        return null;
    }
    if (!is_writable($directory)) {
        $error = 'The upload folder is not writable. Please contact the administrator.';
        return null;
    }

    try {
        $randomName = bin2hex(random_bytes(16));
    } catch (Throwable $exception) {
        $randomName = bin2hex((string) openssl_random_pseudo_bytes(16));
    }
    $storedName = $randomName . '.' . $extension;
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    if (!@move_uploaded_file($tmpName, $destination)) {
        $error = 'We could not save the uploaded file. Please try again.';
        return null;
    }
    @chmod($destination, 0644);

    return 'uploads/submissions/' . $storedName;
}

/**
 * Render a student's submitted link, uploaded file and optional delivery note.
 * All values are escaped; links are restricted to http(s) and files to the
 * randomized names produced by store_submission_upload().
 */
function submission_work_html($link, $file, $note, string $label = 'Submitted work'): string
{
    $url = safe_external_url($link);
    $fileUrl = submission_file_url($file);
    $noteText = trim((string) $note);

    if ($url === null && $fileUrl === null && $noteText === '') {
        return '';
    }

    $html = '<div class="submission-box">';
    $html .= '<span class="submission-box__label">' . e($label) . '</span>';

    if ($url !== null) {
        $html .= '<a class="link-display" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($url) . ' ' . icon('external-link') . '</a>';
    }

    if ($fileUrl !== null) {
        $storedName = basename(str_replace('\\', '/', (string) $file));
        $extension = strtolower((string) pathinfo($storedName, PATHINFO_EXTENSION));
        $absolutePath = submission_file_absolute_path($file);
        $sizeLabel = ($absolutePath !== null && is_file($absolutePath)) ? format_file_size((int) filesize($absolutePath)) : '';
        $isImage = in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true);
        $isPdf = $extension === 'pdf';
        $meta = strtoupper($extension) . ' file' . ($sizeLabel !== '' ? ' · ' . $sizeLabel : '');

        $html .= '<div class="submission-file">';
        if ($isImage) {
            $html .= '<a class="submission-file__preview" href="' . e($fileUrl) . '" target="_blank" rel="noopener noreferrer" aria-label="Open uploaded image in a new tab">'
                . '<img src="' . e($fileUrl) . '" alt="Uploaded submission preview" loading="lazy"></a>';
        } elseif ($isPdf) {
            $html .= '<span class="submission-file__preview submission-file__preview--pdf" aria-hidden="true">' . icon('file-text') . '</span>';
        } else {
            $html .= '<span class="submission-file__preview submission-file__preview--archive" aria-hidden="true">' . icon('inbox') . '</span>';
        }
        $html .= '<div class="submission-file__body">';
        $html .= '<strong class="submission-file__name">Uploaded ' . e(strtoupper($extension)) . ' file</strong>';
        $html .= '<span class="submission-file__meta">' . e($meta) . '</span>';
        $html .= '<div class="submission-file__actions">';
        $html .= '<a class="btn btn--primary btn--sm" href="' . e($fileUrl) . '" target="_blank" rel="noopener noreferrer">'
            . icon($isImage || $isPdf ? 'eye' : 'external-link') . ' '
            . ($isImage ? 'Open image' : ($isPdf ? 'Preview PDF' : 'Download file'))
            . '</a>';
        $html .= '</div></div></div>';
    }

    if ($noteText !== '') {
        $html .= '<div class="submission-note"><span class="submission-note__label">Delivery note</span><p>' . nl2br(e($noteText)) . '</p></div>';
    }

    $html .= '</div>';
    return $html;
}

/**
 * Split a comma-separated skills string into clean chips.
 */
function skill_list($skills): array
{
    $skills = trim((string) $skills);
    if ($skills === '') {
        return [];
    }
    $parts = preg_split('/\s*,\s*/', $skills) ?: [];
    $parts = array_map('trim', $parts);
    $parts = array_filter($parts, static function ($skill) {
        return $skill !== '';
    });
    return array_values(array_unique($parts));
}

/**
 * Accessible CSS star rating (supports fractional averages).
 */
function stars_html($rating): string
{
    $rating = max(0.0, min(5.0, (float) $rating));
    $percent = round(($rating / 5) * 100, 2);
    $label = number_format($rating, 1) . ' out of 5 stars';

    return '<span class="stars" style="--rating: ' . e((string) $percent) . '%;" role="img" aria-label="' . e($label) . '">'
        . '<span class="stars__fill" aria-hidden="true">★★★★★</span>'
        . '<span class="stars__base" aria-hidden="true">★★★★★</span>'
        . '</span>';
}

/** Circular progress ring rendered in pure CSS (conic-gradient). */
function ring_html(float $percent, string $valueText, string $label = '', string $modifier = ''): string
{
    $percent = max(0.0, min(100.0, $percent));
    $class = 'ring' . ($modifier !== '' ? ' ' . $modifier : '');
    $html = '<div class="' . e($class) . '" style="--value: ' . e((string) round($percent, 1)) . ';" role="img" aria-label="' . e($label !== '' ? $label : $valueText) . '">';
    $html .= '<div class="ring__inner"><strong>' . e($valueText) . '</strong>' . ($label !== '' ? '<span>' . e($label) . '</span>' : '') . '</div>';
    $html .= '</div>';
    return $html;
}

/**
 * Simple pure-CSS bar chart. $bars = [['label' => string, 'value' => int, 'display' => string], ...]
 */
function bar_chart_html(array $bars, string $emptyText = 'Not enough data yet.'): string
{
    if (empty($bars)) {
        return '<p class="chart-empty">' . e($emptyText) . '</p>';
    }
    $max = max(1, ...array_map(static fn($bar) => (int) $bar['value'], $bars));
    $html = '<div class="bars" role="img" aria-label="Bar chart">';
    foreach ($bars as $index => $bar) {
        $value = max(0, (int) $bar['value']);
        $height = $value > 0 ? max(6, (int) round(($value / $max) * 100)) : 3;
        $display = $bar['display'] ?? (string) $value;
        $html .= '<div class="bar" style="--h: ' . $height . '%; --i: ' . $index . ';" title="' . e((string) $bar['label'] . ': ' . $display) . '">';
        $html .= '<span class="bar__value">' . e($display) . '</span>';
        $html .= '<span class="bar__track"><span class="bar__fill"></span></span>';
        $html .= '<span class="bar__label">' . e((string) $bar['label']) . '</span>';
        $html .= '</div>';
    }
    $html .= '</div>';
    return $html;
}

/* --------------------------------------------------------------------------
 * Notifications & workspace navigation
 * ----------------------------------------------------------------------- */
function notify(PDO $pdo, int $userId, string $title, string $message, string $link = ''): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $title, $message, $link !== '' ? $link : null]);
    } catch (Throwable $exception) {
        error_log('Notification insert failed: ' . $exception->getMessage());
    }
}

function admin_ids(PDO $pdo): array
{
    try {
        $ids = $pdo->query("SELECT user_id FROM users WHERE role = 'admin' AND account_status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $ids ?: []);
    } catch (Throwable $exception) {
        return [];
    }
}

function notify_admins(PDO $pdo, string $title, string $message, string $link = ''): void
{
    foreach (admin_ids($pdo) as $adminId) {
        notify($pdo, $adminId, $title, $message, $link);
    }
}

function unread_notifications_count(PDO $pdo, ?int $userId = null): int
{
    $userId = $userId ?? current_user_id();
    if ($userId === null) {
        return 0;
    }
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $exception) {
        return 0;
    }
}

/**
 * Navigation model for the workspace sidebar and icon rail.
 * Each item: label, href, icon, badge (int), active (bool), group.
 */
function workspace_nav(PDO $pdo, array $user): array
{
    $role = (string) ($user['role'] ?? 'guest');
    $route = current_script_route();
    $unread = unread_notifications_count($pdo, (int) ($user['user_id'] ?? 0));
    $items = [];

    $add = static function (string $group, string $label, string $href, string $icon, int $badge = 0, ?bool $active = null) use (&$items, $route) {
        $path = (string) strtok($href, '#');
        $path = (string) strtok($path, '?');
        $isActive = $active ?? ($route === $path);
        $items[] = [
            'group' => $group,
            'label' => $label,
            'href' => url($href),
            'icon' => $icon,
            'badge' => $badge,
            'active' => (bool) $isActive,
        ];
    };

    if ($role === 'student') {
        $userId = (int) $user['user_id'];
        $toSubmit = 0;
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ? AND status = 'accepted'");
            $stmt->execute([$userId]);
            $toSubmit = (int) $stmt->fetchColumn();
        } catch (Throwable $exception) {
            $toSubmit = 0;
        }

        $add('Workspace', 'Dashboard', 'student/dashboard.php', 'grid');
        $add('Workspace', 'Browse Tasks', 'index.php', 'search', 0, false);
        $add('Workspace', 'My Pitches', 'student/dashboard.php#applications', 'file-text', $toSubmit, false);
        $add('Workspace', 'Portfolio', 'portfolio.php', 'award');
        $add('Account', 'Notifications', 'notifications.php', 'bell', $unread);
        $add('Account', 'Settings', 'profile.php', 'settings');
    } elseif ($role === 'provider') {
        $userId = (int) $user['user_id'];
        $pendingApps = 0;
        $submittedApps = 0;
        try {
            $stmt = $pdo->prepare(
                "SELECT
                    SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                    SUM(CASE WHEN a.status = 'submitted' THEN 1 ELSE 0 END) AS submitted_count
                 FROM applications a INNER JOIN tasks t ON t.task_id = a.task_id
                 WHERE t.provider_id = ? AND t.is_archived = 0"
            );
            $stmt->execute([$userId]);
            $row = $stmt->fetch();
            $pendingApps = (int) ($row['pending_count'] ?? 0);
            $submittedApps = (int) ($row['submitted_count'] ?? 0);
        } catch (Throwable $exception) {
            $pendingApps = 0;
            $submittedApps = 0;
        }

        $add('Workspace', 'Dashboard', 'provider/dashboard.php', 'grid');
        $add('Workspace', 'Browse Tasks', 'index.php', 'search', 0, false);
        $add('Workspace', 'My Tasks', 'provider/dashboard.php#tasks', 'briefcase', $pendingApps + $submittedApps, false);
        if (($user['account_status'] ?? 'pending') === 'active') {
            $add('Workspace', 'Post a Task', 'post_task.php', 'plus');
        }
        $add('Account', 'Notifications', 'notifications.php', 'bell', $unread);
        $add('Account', 'Settings', 'profile.php', 'settings');
    } elseif ($role === 'admin') {
        $pendingProviders = 0;
        $openDisputes = 0;
        try {
            $pendingProviders = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'provider' AND account_status = 'pending'")->fetchColumn();
            $openDisputes = (int) $pdo->query("SELECT COUNT(*) FROM disputes WHERE status = 'open'")->fetchColumn();
        } catch (Throwable $exception) {
            $pendingProviders = 0;
            $openDisputes = 0;
        }

        $add('Moderation', 'Overview', 'admin/dashboard.php', 'grid');
        $add('Moderation', 'Users', 'admin/users.php', 'users', $pendingProviders);
        $add('Moderation', 'Tasks', 'admin/tasks.php', 'briefcase');
        $add('Moderation', 'Disputes', 'admin/disputes.php', 'scale', $openDisputes);
        $add('Account', 'Notifications', 'notifications.php', 'bell', $unread);
        $add('Account', 'Settings', 'profile.php', 'settings');
    }

    return $items;
}

/** Public task-board URL helper. */
function login_redirect(string $target): string
{
    return url('login.php?redirect=' . rawurlencode($target));
}
