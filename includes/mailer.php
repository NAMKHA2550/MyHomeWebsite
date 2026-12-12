<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function myhome_smtp_credentials(): array
{
    $sender = trim((string)($_SERVER['MYHOME_SMTP_USER'] ?? getenv('MYHOME_SMTP_USER')));
    $password = (string)($_SERVER['MYHOME_SMTP_PASSWORD'] ?? getenv('MYHOME_SMTP_PASSWORD'));

    if ($sender === '' || $password === '') {
        $config = require __DIR__ . '/../config/smtp.php';
        $sender = $sender !== '' ? $sender : trim($config['username']);
        $password = $password !== '' ? $password : $config['app_password'];
    }

    // Google displays app passwords in groups. SMTP expects the characters without spaces.
    return [$sender, preg_replace('/\s+/', '', $password)];
}

function myhome_mail_setup_checks(): array
{
    [$sender, $password] = myhome_smtp_credentials();
    return [
        'SMTP sender email' => filter_var($sender, FILTER_VALIDATE_EMAIL) !== false,
        'SMTP app password' => $password !== '',
        'PHP OpenSSL' => extension_loaded('openssl'),
        'PHPMailer' => class_exists(PHPMailer::class) || is_readable(__DIR__ . '/../vendor/autoload.php'),
    ];
}

function myhome_send_email(string $to, string $subject, string $html, string $plain): bool
{
    try {
        $missing = array_keys(array_filter(myhome_mail_setup_checks(), static fn(bool $ok): bool => !$ok));
        if ($missing) {
            throw new RuntimeException('Missing or invalid mail setup: ' . implode(', ', $missing));
        }

        if (!class_exists(PHPMailer::class)) {
            require_once __DIR__ . '/../vendor/autoload.php';
        }

        [$sender, $password] = myhome_smtp_credentials();
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = $sender;
        $mail->Password = $password;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->Timeout = 30;
        $mail->SMTPDebug = 1;
$mail->Debugoutput = 'error_log';
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($sender, 'MyHome Verification');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $plain;
        return $mail->send();
    } catch (Throwable $e) {
        error_log('MyHome mail: ' . $e->getMessage());
        return false;
    }
}
