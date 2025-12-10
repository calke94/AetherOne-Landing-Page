<?php
<?php
/**
 * contact.php
 * Robust contact form handler:
 * - CSRF token (GET => JSON)
 * - Rate limiting (session)
 * - Spam checks, sanitization, validation
 * - PHPMailer SMTP if available (composer), fallback to mail()
 * - Security headers (CSP conditional, HSTS if HTTPS, others)
 * - JSON responses and logging
 */

session_start();

// -------------------------
// CONFIG
// -------------------------
define('RECIPIENT_EMAIL', 'aethrlab@outlook.com'); // update if needed
define('FROM_NAME', 'AetherOne Contact Form');
define('MAX_ATTEMPTS', 5);
define('TIME_WINDOW', 3600); // seconds
define('MAX_NAME_LENGTH', 80);
define('MAX_SUBJECT_LENGTH', 120);
define('MAX_MESSAGE_LENGTH', 2000);
define('MIN_MESSAGE_LENGTH', 5);
define('CSRF_TOKEN_LENGTH', 64);
define('LOG_ERRORS', true);
define('LOG_FILE', __DIR__ . '/logs/contact_errors.log');

// Optional SMTP via environment or local config (set these if you want SMTP)
$smtp = [
  'host' => getenv('SMTP_HOST') ?: '',
  'port' => getenv('SMTP_PORT') ?: '',
  'user' => getenv('SMTP_USER') ?: '',
  'pass' => getenv('SMTP_PASS') ?: '',
  'secure' => getenv('SMTP_SECURE') ?: 'tls', // tls | ssl | ''
  'from_email' => getenv('FROM_EMAIL') ?: RECIPIENT_EMAIL,
  'from_name' => getenv('FROM_NAME') ?: FROM_NAME,
];

// -------------------------
// HELPERS
// -------------------------
function generateCSRFToken() {
  if (empty($_SESSION['csrf_token'])) {
    try {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(CSRF_TOKEN_LENGTH / 2));
    } catch (Exception $e) {
      logError('CSRF token gen failed: ' . $e->getMessage());
      sendJSON(['error' => 'Security error'], 500);
    }
  }
  return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
  if (empty($token) || empty($_SESSION['csrf_token'])) return false;
  return hash_equals($_SESSION['csrf_token'], $token);
}

function getClientIP() {
  $ip = false;
  if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
  elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $ip = trim($ips[0]);
  } elseif (!empty($_SERVER['REMOTE_ADDR'])) $ip = $_SERVER['REMOTE_ADDR'];
  return $ip && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : false;
}

function checkRateLimit($ip) {
  if (!$ip) return false;
  $key = 'rate_limit_' . hash('sha256', $ip);
  $now = time();
  $entry = $_SESSION[$key] ?? null;
  if ($entry === null) {
    $_SESSION[$key] = ['count' => 1, 'first' => $now];
    return true;
  }
  $elapsed = $now - $entry['first'];
  if ($elapsed > TIME_WINDOW) {
    $_SESSION[$key] = ['count' => 1, 'first' => $now];
    return true;
  }
  if ($entry['count'] >= MAX_ATTEMPTS) {
    return false;
  }
  $_SESSION[$key]['count']++;
  return true;
}

function sanitizeString($s, $max = 255) {
  $s = trim($s);
  $s = filter_var($s, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
  return mb_substr($s, 0, $max);
}

function sanitizeEmail($e) {
  $e = trim($e);
  $e = filter_var($e, FILTER_SANITIZE_EMAIL);
  return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : false;
}

function isSpam($text) {
  if (!$text) return false;
  $patterns = [
    '/viagra|cialis|casino|lottery|prize|bitcoin|crypto|forex/i',
    '/\b(?:xxx|porn|adult)\b/i',
    '/https?:\/\/\S+/i',
  ];
  foreach ($patterns as $p) if (preg_match($p, $text)) return true;
  $urlCount = preg_match_all('~https?://~i', $text);
  $emailCount = preg_match_all('~[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}~i', $text);
  return ($urlCount > 2 || $emailCount > 1);
}

function logError($msg) {
  if (!LOG_ERRORS) return;
  $dir = dirname(LOG_FILE);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $line = sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $msg);
  @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function sendJSON($data, $status = 200) {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-cache, no-store, must-revalidate');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function buildEmailBody($d) {
  $html = "<!doctype html><html><head><meta charset='utf-8'><style>body{font-family:Arial,Helvetica,sans-serif;color:#222} .meta{font-size:12px;color:#888;margin-top:12px}</style></head><body>";
  $html .= "<h2>New contact form submission</h2>";
  $html .= "<p><strong>Name:</strong> " . htmlspecialchars($d['name']) . "</p>";
  $html .= "<p><strong>Email:</strong> <a href='mailto:".htmlspecialchars($d['email'])."'>".htmlspecialchars($d['email'])."</a></p>";
  if (!empty($d['subject'])) $html .= "<p><strong>Subject:</strong> ".htmlspecialchars($d['subject'])."</p>";
  $html .= "<p><strong>Message:</strong><br>" . nl2br(htmlspecialchars($d['message'])) . "</p>";
  $html .= "<div class='meta'><strong>IP:</strong> ".htmlspecialchars($d['ip'])." | <strong>Time:</strong> ".date('Y-m-d H:i:s')."</div>";
  $html .= "</body></html>";
  return $html;
}

// -------------------------
// SECURITY HEADERS (API responses)
// -------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer-when-downgrade');
header('X-XSS-Protection: 0');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
  header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
}

// Basic CSP for this endpoint responses (restrict to self and Google Fonts)
$csp = "default-src 'none'; script-src 'self'; connect-src 'self'; img-src 'self' data:; style-src 'self' https://fonts.googleapis.com 'unsafe-inline'; font-src https://fonts.gstatic.com; frame-ancestors 'none'; form-action 'self'; base-uri 'self';";
header("Content-Security-Policy: $csp");

// -------------------------
// MAIN
// -------------------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
  // Provide CSRF token for client
  $token = generateCSRFToken();
  sendJSON(['success' => true, 'csrf_token' => $token], 200);
}

if ($method !== 'POST') {
  sendJSON(['error' => 'Method not allowed'], 405);
}

// Require AJAX header
if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
  logError('Non-AJAX submission');
  sendJSON(['error' => 'Invalid request'], 400);
}

// Client IP & rate limit
$ip = getClientIP();
if (!$ip) {
  logError('IP not detected');
  sendJSON(['error' => 'Invalid request'], 400);
}
if (!checkRateLimit($ip)) {
  sendJSON(['error' => 'Too many requests. Try again later.'], 429);
}

// Gather & sanitize
$honeypot = $_POST['website'] ?? '';
if ($honeypot !== '') {
  logError("Honeypot triggered: $ip");
  sendJSON(['error' => 'Invalid submission'], 400);
}

$csrf = sanitizeString($_POST['csrf_token'] ?? '', 200);
if (!$csrf || !verifyCSRFToken($csrf)) {
  logError("CSRF failed: $ip");
  sendJSON(['error' => 'Security token validation failed'], 403);
}

$name = sanitizeString($_POST['name'] ?? '', MAX_NAME_LENGTH);
$email = sanitizeEmail($_POST['email'] ?? '');
$subject = sanitizeString($_POST['subject'] ?? '', MAX_SUBJECT_LENGTH);
$message = sanitizeString($_POST['message'] ?? '', MAX_MESSAGE_LENGTH);

$errors = [];
if (!$name) $errors[] = 'Name is required';
if (!$email) $errors[] = 'Valid email is required';
if (!$message) $errors[] = 'Message is required';
if (mb_strlen($message) < MIN_MESSAGE_LENGTH) $errors[] = "Message must be at least ".MIN_MESSAGE_LENGTH." characters";

if (!empty($subject) && mb_strlen($subject) > MAX_SUBJECT_LENGTH) $errors[] = "Subject too long";

if (isSpam($name) || isSpam($message)) {
  logError("Spam detected from $ip");
  sendJSON(['error' => 'Message contains invalid content'], 400);
}

if (!empty($errors)) sendJSON(['error' => implode(', ', $errors)], 400);

// Prepare email
$emailData = [
  'name' => $name,
  'email' => $email,
  'subject' => $subject,
  'message' => $message,
  'ip' => $ip
];
$bodyHtml = buildEmailBody($emailData);
$subjectLine = $subject ?: 'New message from AetherOne contact form';

// Try PHPMailer if available and SMTP configured
$usePHPMailer = false;
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
  require_once __DIR__ . '/vendor/autoload.php';
  if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
    $usePHPMailer = true;
  }
}

if ($usePHPMailer && !empty($GLOBALS['smtp']['host']) && !empty($GLOBALS['smtp']['user'])) {
  try {
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    // SMTP config
    $mail->isSMTP();
    $mail->Host = $GLOBALS['smtp']['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $GLOBALS['smtp']['user'];
    $mail->Password = $GLOBALS['smtp']['pass'];
    $mail->SMTPSecure = $GLOBALS['smtp']['secure'] ?: PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = !empty($GLOBALS['smtp']['port']) ? (int)$GLOBALS['smtp']['port'] : 587;
    $mail->setFrom($GLOBALS['smtp']['from_email'], $GLOBALS['smtp']['from_name']);
    $mail->addAddress(RECIPIENT_EMAIL);
    $mail->addReplyTo($email, $name);
    $mail->isHTML(true);
    $mail->Subject = $subjectLine;
    $mail->Body = $bodyHtml;
    $mail->AltBody = strip_tags(str_replace(["\r","\n"], [' ',' '], $message));
    if ($mail->send()) {
      logError("Email sent via SMTP to " . RECIPIENT_EMAIL . " from $ip");
      sendJSON(['success' => true, 'message' => 'Message sent successfully.'], 200);
    } else {
      logError("PHPMailer send failed: " . $mail->ErrorInfo);
      // fallback to mail()
    }
  } catch (Exception $e) {
    logError("PHPMailer exception: " . $e->getMessage());
    // continue to fallback
  }
}

// Fallback: native mail()
$headers = "MIME-Version: 1.0\r\n";
$headers .= "Content-type: text/html; charset=UTF-8\r\n";
$headers .= "From: " . FROM_NAME . " <" . RECIPIENT_EMAIL . ">\r\n";
$headers .= "Reply-To: " . htmlspecialchars($name) . " <" . htmlspecialchars($email) . ">\r\n";
$headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

$sent = @mail(RECIPIENT_EMAIL, '=?UTF-8?B?'.base64_encode($subjectLine).'?=', $bodyHtml, $headers);

if ($sent) {
  logError("Email sent via mail() to " . RECIPIENT_EMAIL . " from $ip");
  sendJSON(['success' => true, 'message' => 'Message sent successfully.'], 200);
} else {
  logError("Email sending failed (mail()) from $ip");
  sendJSON(['error' => 'Failed to send message. Try again later.'], 500);
}
?>