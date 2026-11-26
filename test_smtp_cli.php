<?php
/**
 * CLI mail test. Usage:
 *   C:\xampp\php\php.exe test_smtp_cli.php
 *   C:\xampp\php\php.exe test_smtp_cli.php you@example.com
 */
require __DIR__ . '/includes/mailer.php';

$to = $argv[1] ?? 'madimetjaterencechuene@gmail.com';
$cfg = mailer_config();
$token = 'CLI-' . date('Ymd-His');

echo "To: {$to}\n";
echo "From: {$cfg['from_email']}\n";
echo "Host: {$cfg['host']}\n";
echo "Token: {$token}\n\n";

$result = mailer_send_with_fallback(static function ($mail) use ($to, $cfg, $token) {
    $mail->clearAddresses();
    $mail->clearBCCs();
    $mail->addAddress($to);
    if (strcasecmp($cfg['from_email'], $to) !== 0) {
        $mail->addBCC($cfg['from_email']);
    }
    $mail->Subject = "Payslip CLI test {$token}";
    $mail->isHTML(true);
    $mail->Body = "<p>CLI mail test.</p><p>Token: <strong>{$token}</strong></p>";
    $mail->AltBody = "CLI mail test token {$token}";
});

if ($result['ok']) {
    echo "RESULT: SENT OK via {$result['profile']}\n";
    echo "Message-ID: {$result['message_id']}\n";
    echo "Check inbox/spam for token {$token}\n";
    exit(0);
}

echo "RESULT: FAILED\n";
echo ($result['error'] ?? 'unknown') . "\n";
exit(1);
