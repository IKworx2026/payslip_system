<?php
require __DIR__ . '/includes/mailer.php';

$cfg = mailer_config();
foreach ($cfg['profiles'] as $profile) {
    $label = strtoupper((string) $profile['secure']) . ':' . (int) $profile['port'];
    echo "=== {$label} @ {$cfg['host']} ===\n";
    try {
        $mail = mailer_create($profile);
        $mail->SMTPDebug = 2;
        $mail->Debugoutput = static function ($s) {
            echo trim($s), PHP_EOL;
        };
        if ($mail->smtpConnect()) {
            echo "AUTH OK\n";
            $mail->smtpClose();
        } else {
            echo "CONNECT FAIL\n";
        }
    } catch (Throwable $e) {
        echo 'EXCEPTION: ' . $e->getMessage() . "\n";
    }
    echo "\n";
}
