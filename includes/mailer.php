<?php
/**
 * Shared PHPMailer SMTP setup for IKWorx mail.
 * Credentials match cPanel "Secure SSL/TLS Settings".
 */

require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';
require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';

/**
 * @return array{
 *   host:string,username:string,password:string,
 *   from_email:string,from_name:string,copy_to:string,
 *   profiles:list<array{secure:string,port:int}>
 * }
 */
function mailer_config(): array
{
    return [
        'host' => 'innov8tive.dedicated.co.za',
        'username' => 'payslip@ikworx.co.za',
        'password' => 'Pay.slip#2026%%',
        'from_email' => 'payslip@ikworx.co.za',
        'from_name' => 'Payslip System',
        // Delivery copy lands in this mailbox Inbox (SMTP does not write Sent).
        'copy_to' => 'payslip@ikworx.co.za',
        // cPanel recommended 465/SSL first; 587/STARTTLS as fallback.
        'profiles' => [
            ['secure' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS, 'port' => 465],
            ['secure' => PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS, 'port' => 587],
        ],
    ];
}

/**
 * @param array{secure?:string,port?:int}|null $profile
 */
function mailer_create(?array $profile = null): \PHPMailer\PHPMailer\PHPMailer
{
    if (function_exists('date_default_timezone_set')) {
        @date_default_timezone_set('Africa/Johannesburg');
    }

    $cfg = mailer_config();
    if ($profile === null) {
        $profile = $cfg['profiles'][0];
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $cfg['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $cfg['username'];
    $mail->Password = $cfg['password'];
    $mail->SMTPSecure = $profile['secure'];
    $mail->Port = (int) $profile['port'];
    $mail->Timeout = 60;
    $mail->SMTPKeepAlive = false;
    $mail->SMTPAutoTLS = true;
    // Real domain for EHLO + Message-ID (helps deliverability).
    $mail->Hostname = 'ikworx.co.za';
    $mail->Helo = 'ikworx.co.za';
    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->Sender = $cfg['from_email'];
    $mail->addReplyTo($cfg['from_email'], $cfg['from_name']);
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';
    $mail->XMailer = 'IKWorx Payslip System';

    // Some shared hosts use mismatched cert CN; allow connect while still using TLS.
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ],
    ];

    return $mail;
}

/**
 * Send using first working SMTP profile (465 then 587).
 *
 * @param callable(\PHPMailer\PHPMailer\PHPMailer):void $configure
 * @return array{ok:bool,error?:string,profile?:string,message_id?:string}
 */
function mailer_send_with_fallback(callable $configure): array
{
    $cfg = mailer_config();
    $errors = [];

    foreach ($cfg['profiles'] as $profile) {
        $label = strtoupper((string) $profile['secure']) . ':' . (int) $profile['port'];
        try {
            $mail = mailer_create($profile);
            $configure($mail);
            $mail->send();
            return [
                'ok' => true,
                'profile' => $label,
                'message_id' => $mail->getLastMessageID(),
            ];
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            $errors[] = $label . ' → ' . $e->getMessage();
        } catch (Throwable $e) {
            $errors[] = $label . ' → ' . $e->getMessage();
        }
    }

    return [
        'ok' => false,
        'error' => 'All SMTP profiles failed: ' . implode(' | ', $errors),
    ];
}

/**
 * Email a payslip PDF to an employee.
 *
 * @return array{ok:bool,error?:string,profile?:string}
 */
function mailer_send_payslip(array $data, string $pdfBinary, string $filename): array
{
    $to = trim((string) ($data['email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Employee has no valid email address on file.'];
    }

    require_once __DIR__ . '/payslip_helpers.php';
    $cfg = mailer_config();
    $name = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
    $period = (string) ($data['pay_period'] ?? '');
    $isOverdue = payslip_is_overdue_payment($data);
    $docName = $isOverdue ? 'overdue settlement receipt' : 'payslip';
    $subjectDoc = $isOverdue ? 'Your overdue settlement receipt' : 'Your payslip';

    $subject = $subjectDoc . ($period !== '' ? " — {$period}" : '');
    $html = '<p>Dear ' . htmlspecialchars($name !== '' ? $name : 'Employee') . ',</p>'
        . '<p>Please find your ' . htmlspecialchars($docName)
        . ($period !== '' ? ' for <strong>' . htmlspecialchars($period) . '</strong>' : '')
        . ' attached as a PDF.</p>'
        . ($isOverdue
            ? '<p><em>This is a catch-up payment for previously owed salary — not a monthly payslip.</em></p>'
            : '')
        . '<p>Regards,<br>IKWorx HR</p>';
    $text = "Dear {$name},\n\nPlease find your {$docName}"
        . ($period !== '' ? " for {$period}" : '')
        . " attached as a PDF."
        . ($isOverdue ? "\n\nThis is a catch-up payment for previously owed salary — not a monthly payslip." : '')
        . "\n\nRegards,\nIKWorx HR";

    return mailer_send_with_fallback(static function ($mail) use ($to, $name, $cfg, $subject, $html, $text, $pdfBinary, $filename) {
        $mail->clearAddresses();
        $mail->clearBCCs();
        $mail->addAddress($to, $name !== '' ? $name : $to);
        $copyTo = trim((string) ($cfg['copy_to'] ?? ''));
        if ($copyTo !== '' && strcasecmp($copyTo, $to) !== 0) {
            $mail->addBCC($copyTo, 'Payslip System');
        }
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->addStringAttachment($pdfBinary, $filename, 'base64', 'application/pdf');
    });
}

/**
 * Load a payslip, build its PDF, and email it to the employee.
 *
 * @return array{ok:bool,error?:string,data?:array,email?:string,profile?:string}
 */
function payslip_send_email(mysqli $conn, int $payslipId): array
{
    if ($payslipId <= 0) {
        return ['ok' => false, 'error' => 'Invalid payslip.'];
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(180);
    }
    @ini_set('max_execution_time', '180');
    @ini_set('memory_limit', '256M');

    require_once __DIR__ . '/payslip_pdf.php';

    $stmt = $conn->prepare(
        "SELECT p.*, e.employee_id, e.first_name, e.last_name, e.position, e.address,
                e.contact_no, e.email, e.monthly_salary, e.annual_salary
         FROM employees e
         INNER JOIN payslips p ON e.employee_id = p.employee_id
         WHERE p.payslip_id = ? LIMIT 1"
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load payslip.'];
    }
    $stmt->bind_param('i', $payslipId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data) {
        return ['ok' => false, 'error' => 'Payslip not found.'];
    }

    $pdfBinary = build_payslip_pdf_binary($data);
    $filename = payslip_pdf_filename($data);
    $result = mailer_send_payslip($data, $pdfBinary, $filename);
    if (!$result['ok']) {
        return [
            'ok' => false,
            'error' => $result['error'] ?? 'Failed to send email.',
            'data' => $data,
            'email' => trim((string) ($data['email'] ?? '')),
        ];
    }

    return [
        'ok' => true,
        'data' => $data,
        'email' => trim((string) ($data['email'] ?? '')),
        'profile' => $result['profile'] ?? null,
    ];
}

/**
 * Email several payslips. Continues on individual failures.
 *
 * @param int[] $payslipIds
 * @return array{sent:int,failed:int,warnings:string[]}
 */
function payslip_send_emails_bulk(mysqli $conn, array $payslipIds): array
{
    $sent = 0;
    $failed = 0;
    $warnings = [];
    $seen = [];

    foreach ($payslipIds as $rawId) {
        $payslipId = (int) $rawId;
        if ($payslipId <= 0 || isset($seen[$payslipId])) {
            continue;
        }
        $seen[$payslipId] = true;

        $result = payslip_send_email($conn, $payslipId);
        $data = $result['data'] ?? null;
        $label = $data
            ? trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''))
            : ('#' . $payslipId);
        if ($label === '') {
            $label = '#' . $payslipId;
        }

        if (!empty($result['ok'])) {
            $sent++;
            if (function_exists('log_audit')) {
                log_audit($conn, 'email', 'payslip', (string) $payslipId, null, [
                    'employee_id' => $data['employee_id'] ?? '',
                    'employee_name' => $label,
                    'email' => $result['email'] ?? '',
                    'pay_period' => $data['pay_period'] ?? '',
                    'bulk' => true,
                    'profile' => $result['profile'] ?? '',
                ]);
            }
        } else {
            $failed++;
            $warnings[] = "Failed {$label}: " . ($result['error'] ?? 'unknown error');
        }
    }

    return ['sent' => $sent, 'failed' => $failed, 'warnings' => $warnings];
}
