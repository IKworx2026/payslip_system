<?php
/**
 * Dompdf payslip HTML generator / streamer.
 * Layout mirrors the IKWorx Employee Payslip template.
 */

require_once __DIR__ . '/../vendor/autoload.php';

function payslip_pdf_money($value): string
{
    return number_format((float) $value, 2, '.', ',');
}

/** Format days/hours quantities (trim trailing zeros when whole numbers). */
function payslip_pdf_qty($value): string
{
    $n = (float) $value;
    if (abs($n - round($n)) < 0.0001) {
        return (string) (int) round($n);
    }
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

function payslip_pdf_logo_src(): string
{
    $path = realpath(__DIR__ . '/../logo.jpg');
    if ($path && is_readable($path)) {
        $data = base64_encode((string) file_get_contents($path));
        return 'data:image/jpeg;base64,' . $data;
    }
    return '';
}

function payslip_pdf_css(): string
{
    return '
        * { box-sizing: border-box; }
        body {
            font-family: Helvetica, Arial, DejaVu Sans, sans-serif;
            margin: 0;
            padding: 18px 22px;
            font-size: 11px;
            color: #2d3748;
            line-height: 1.35;
        }
        .sheet { width: 100%; }
        .company-name {
            text-align: center;
            font-size: 18px;
            font-weight: bold;
            color: #2c3e50;
            letter-spacing: 0.5px;
            margin: 0 0 10px 0;
            text-transform: uppercase;
        }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .header-table td { border: none; vertical-align: top; padding: 0; }
        .address {
            font-size: 10px;
            color: #555;
            line-height: 1.45;
        }
        .address a { color: #3498db; text-decoration: none; }
        .logo-cell { text-align: right; width: 110px; }
        .logo-cell img { width: 90px; height: auto; }
        .doc-title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            color: #2c3e50;
            margin: 6px 0 14px 0;
            padding-bottom: 8px;
            border-bottom: 2px solid #3498db;
        }
        .employee-box {
            background: #f5f7fa;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 10px 12px;
            margin-bottom: 14px;
        }
        .emp-table { width: 100%; border-collapse: collapse; }
        .emp-table td {
            border: none;
            vertical-align: top;
            padding: 4px 6px 8px 0;
            width: 33.33%;
        }
        .field-label {
            display: block;
            font-weight: bold;
            font-size: 10px;
            color: #2c3e50;
            margin-bottom: 3px;
        }
        .field-value {
            display: block;
            background: #fff;
            border: 1px solid #d0d7de;
            border-radius: 3px;
            padding: 6px 8px;
            min-height: 16px;
            color: #1a202c;
            font-size: 11px;
        }
        .section-bar {
            background: #2c3e50;
            color: #fff;
            font-weight: bold;
            font-size: 11px;
            padding: 7px 10px;
            margin: 0;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 12px 0;
            font-size: 11px;
        }
        .data-table th {
            background: #2c3e50;
            color: #fff;
            font-weight: bold;
            text-align: left;
            padding: 7px 8px;
            border: 1px solid #2c3e50;
        }
        .data-table td {
            border: 1px solid #d0d7de;
            padding: 6px 8px;
            vertical-align: middle;
            background: #fff;
        }
        .data-table tr:nth-child(even) td { background: #f8fafc; }
        .cell-input {
            background: #fff;
            border: 1px solid #d0d7de;
            border-radius: 2px;
            padding: 4px 6px;
            text-align: right;
            display: inline-block;
            min-width: 70px;
            float: right;
        }
        .label-cell { color: #2d3748; }
        .muted { color: #718096; font-style: italic; font-size: 10px; }
        .paid-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .paid-table th {
            background: #2c3e50;
            color: #fff;
            font-weight: bold;
            text-align: center;
            padding: 7px 8px;
            border: 1px solid #2c3e50;
            width: 33.33%;
        }
        .paid-table td {
            border: 1px solid #d0d7de;
            padding: 8px;
            text-align: center;
            background: #fff;
        }
        .paid-value {
            background: #fff;
            border: 1px solid #d0d7de;
            border-radius: 3px;
            padding: 8px 10px;
            font-size: 12px;
            display: block;
        }
        .comp-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .comp-table td {
            border: 1px solid #d0d7de;
            padding: 0;
            width: 50%;
            vertical-align: top;
        }
        .comp-inner { width: 100%; border-collapse: collapse; }
        .comp-inner td {
            border: none;
            border-bottom: 1px solid #e2e8f0;
            padding: 6px 8px;
            vertical-align: middle;
        }
        .comp-inner tr:last-child td { border-bottom: none; }
        .comp-label {
            background: #f5f7fa;
            width: 58%;
            font-size: 10px;
            color: #2c3e50;
            font-weight: bold;
        }
        .comp-value {
            background: #fff;
            width: 42%;
            text-align: right;
            font-size: 11px;
        }
        .net-table { width: 100%; border-collapse: collapse; margin: 4px 0 14px 0; }
        .net-table td { border: 1px solid #3498db; padding: 0; }
        .net-label {
            background: #3498db;
            color: #fff;
            font-weight: bold;
            font-size: 13px;
            padding: 10px 12px;
            width: 45%;
            text-align: right;
        }
        .net-amount {
            background: #fff;
            color: #e74c3c;
            font-weight: bold;
            font-size: 16px;
            padding: 10px 14px;
            text-align: left;
        }
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .footer-table td { border: none; vertical-align: middle; padding: 4px 0; }
        .footer-date-label {
            font-weight: bold;
            color: #2c3e50;
            font-size: 10px;
            margin-right: 6px;
        }
        .footer-date-value {
            display: inline-block;
            background: #fff;
            border: 1px solid #d0d7de;
            border-radius: 3px;
            padding: 5px 10px;
            min-width: 110px;
        }
        .footer-generated {
            text-align: right;
            font-size: 9px;
            color: #718096;
            font-style: italic;
        }
        .note {
            font-size: 9px;
            color: #856404;
            background: #fff8e1;
            border: 1px solid #ffe082;
            padding: 6px 8px;
            margin: 0 0 10px 0;
        }
        .cleared-note {
            font-size: 9px;
            color: #0c5460;
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            padding: 6px 8px;
            margin: 0 0 10px 0;
        }

        /* Overdue settlement receipt (distinct from monthly payslip) */
        .sheet-overdue .doc-title {
            color: #9a3412;
            border-bottom-color: #ea580c;
        }
        .sheet-overdue .doc-badge {
            display: inline-block;
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #fdba74;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            padding: 4px 10px;
            margin: 0 0 10px 0;
        }
        .sheet-overdue .section-bar {
            background: #9a3412;
        }
        .sheet-overdue .data-table th,
        .sheet-overdue .paid-table th {
            background: #9a3412;
            border-color: #9a3412;
        }
        .sheet-overdue .net-table td { border-color: #ea580c; }
        .sheet-overdue .net-label {
            background: #ea580c;
            width: 55%;
        }
        .sheet-overdue .net-amount { color: #9a3412; }
        .sheet-overdue .settle-box {
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 4px;
            padding: 10px 12px;
            margin: 0 0 14px 0;
            font-size: 10px;
            color: #7c2d12;
            line-height: 1.45;
        }
    ';
}

/**
 * Distinct receipt layout for overdue catch-up payments (not a monthly salary slip).
 */
function generate_overdue_settlement_html(array $data): string
{
    $outstanding = isset($data['salary_due']) ? (float) $data['salary_due'] : 0.0;
    $overdueBf = isset($data['overdue_bf']) ? (float) $data['overdue_bf'] : 0.0;
    $amountPaid = (float) ($data['net_salary'] ?? 0);
    $cleared = max(0, round($overdueBf - $outstanding, 2));
    if ($cleared < 0.009 && $amountPaid > 0) {
        $cleared = $amountPaid;
    }

    $employeeName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
    $employeeId = (string) ($data['employee_id'] ?? '');
    $position = (string) ($data['position'] ?? '');
    $address = (string) ($data['address'] ?? '');
    $contact = (string) ($data['contact_no'] ?? '');
    $payPeriod = (string) ($data['pay_period'] ?? '');
    $docDate = date('Y-m-d');
    $generatedLabel = date('j F Y');

    $logoSrc = payslip_pdf_logo_src();
    $logoHtml = $logoSrc !== ''
        ? '<img src="' . $logoSrc . '" alt="IKWorx Logo" />'
        : '';

    $statusNote = $outstanding > 0.009
        ? '<div class="note">Partial settlement. R ' . payslip_pdf_money($outstanding)
            . ' overdue remains open and can be settled via a payment arrangement.</div>'
        : '<div class="cleared-note">Overdue balance fully settled on this payment.</div>';

    return '<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Overdue Settlement - ' . htmlspecialchars($employeeName) . '</title>
    <style>' . payslip_pdf_css() . '</style>
</head>
<body>
<div class="sheet sheet-overdue">
    <div class="company-name">INNOVATIVE KNOWLEDGE WORX</div>

    <table class="header-table">
        <tr>
            <td>
                <div class="address">
                    484 Hilda, Hatfield, Pretoria, Gauteng<br>
                    Phone: 012 667 5849 &nbsp;|&nbsp; Fax: 086 403 7914<br>
                    www.ikworx.co.za<br>
                    info@ikworx.co.za
                </div>
            </td>
            <td class="logo-cell">' . $logoHtml . '</td>
        </tr>
    </table>

    <div class="doc-title">Overdue Settlement Receipt</div>
    <div class="doc-badge">Not a monthly payslip · Catch-up payment only</div>

   

    <div class="employee-box">
        <table class="emp-table">
            <tr>
                <td>
                    <span class="field-label">Name of Employee</span>
                    <span class="field-value">' . htmlspecialchars($employeeName) . '</span>
                </td>
                <td>
                    <span class="field-label">ID No</span>
                    <span class="field-value">' . htmlspecialchars($employeeId) . '</span>
                </td>
                <td>
                    <span class="field-label">Position</span>
                    <span class="field-value">' . htmlspecialchars($position !== '' ? $position : '—') . '</span>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="field-label">Physical Address</span>
                    <span class="field-value">' . htmlspecialchars($address !== '' ? $address : '—') . '</span>
                </td>
                <td>
                    <span class="field-label">Payment Date</span>
                    <span class="field-value">' . htmlspecialchars($payPeriod !== '' ? $payPeriod : '—') . '</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="field-label">Contact No</span>
                    <span class="field-value">' . htmlspecialchars($contact !== '' ? $contact : '—') . '</span>
                </td>
                <td colspan="2">
                    <span class="field-label">Document type</span>
                    <span class="field-value">Overdue settlement</span>
                </td>
            </tr>
        </table>
    </div>

    <div class="section-bar">Overdue settlement summary</div>
    <table class="paid-table">
        <tr>
            <th>Open overdue before</th>
            <th>Amount paid now</th>
            <th>Still open after</th>
        </tr>
        <tr>
            <td><span class="paid-value">' . payslip_pdf_money($overdueBf) . '</span></td>
            <td><span class="paid-value">' . payslip_pdf_money($amountPaid) . '</span></td>
            <td><span class="paid-value">' . payslip_pdf_money($outstanding) . '</span></td>
        </tr>
    </table>
    ' . $statusNote . '

    <table class="data-table">
        <tr>
            <th style="width:70%">Description</th>
            <th style="width:30%">Amount (ZAR)</th>
        </tr>
        <tr>
            <td class="label-cell">Prior overdue brought forward</td>
            <td style="text-align:right">' . payslip_pdf_money($overdueBf) . '</td>
        </tr>
        <tr>
            <td class="label-cell">Overdue settled on this payment</td>
            <td style="text-align:right">' . payslip_pdf_money($cleared) . '</td>
        </tr>
        <tr>
            <td class="label-cell">Remaining</td>
            <td style="text-align:right">' . payslip_pdf_money($outstanding) . '</td>
        </tr>
        <
    </table>

    <table class="net-table">
        <tr>
            <td class="net-label">Overdue paid (ZAR)</td>
            <td class="net-amount">' . payslip_pdf_money($amountPaid) . '</td>
        </tr>
    </table>

    <table class="footer-table">
        <tr>
            <td>
                <span class="footer-date-label">Document Date:</span>
                <span class="footer-date-value">' . htmlspecialchars($docDate) . '</span>
            </td>
            <td class="footer-generated">Document generated on: ' . htmlspecialchars($generatedLabel) . '</td>
        </tr>
    </table>
</div>
</body>
</html>';
}

function generate_payslip_html(array $data): string
{
    require_once __DIR__ . '/payslip_helpers.php';
    if (payslip_is_overdue_payment($data)) {
        return generate_overdue_settlement_html($data);
    }

    $outstanding = isset($data['salary_due']) ? (float) $data['salary_due'] : 0.0;
    $overdueBf = isset($data['overdue_bf']) ? (float) $data['overdue_bf'] : 0.0;
    $overdueCleared = max(0, round($overdueBf - $outstanding, 2));
    $hasOutstanding = $outstanding > 0.009;
    $fullyClearedOverdue = !$hasOutstanding && $overdueCleared > 0.009;

    $gross = (float) ($data['gross_salary'] ?? 0);
    $overtime = (float) ($data['overtime'] ?? 0);
    $travel = (float) ($data['travel_allowance'] ?? 0);
    $medical = (float) ($data['medical_aid'] ?? 0);
    $paye = (float) ($data['paye'] ?? 0);
    $uif = (float) ($data['uif'] ?? 0);
    $advance = (float) ($data['advance_salary'] ?? 0);
    $otherDeductions = (float) ($data['other_deductions'] ?? 0);
    $totalDeductions = (float) ($data['total_deductions'] ?? ($medical + $paye + $uif + $advance + $otherDeductions));
    $net = (float) ($data['net_salary'] ?? 0);
    $workDefaults = payslip_work_time_defaults();
    $standardWorkingDays = (float) ($data['standard_working_days'] ?? $workDefaults['standard_working_days']);
    $standardWorkingHours = (float) ($data['standard_working_hours'] ?? $workDefaults['standard_working_hours']);
    $hoursWorked = (float) ($data['hours_worked'] ?? $workDefaults['hours_worked']);
    $overtimeHours = (float) ($data['overtime_hours'] ?? $workDefaults['overtime_hours']);
    $overtimeHolidayHours = (float) ($data['overtime_holiday_hours'] ?? $workDefaults['overtime_holiday_hours']);
    $nightShifts = (float) ($data['night_shifts'] ?? $workDefaults['night_shifts']);
    $leaveDays = (float) ($data['leave_days'] ?? $workDefaults['leave_days']);

    $totalEarnings = $gross + $overtime + $travel;
    $salaryPaid = $totalEarnings + $overdueBf - $outstanding;

    $employeeName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
    $employeeId = (string) ($data['employee_id'] ?? '');
    $position = (string) ($data['position'] ?? '');
    $address = (string) ($data['address'] ?? '');
    $contact = (string) ($data['contact_no'] ?? '');
    $payPeriod = (string) ($data['pay_period'] ?? '');
    // Always stamp with "now" so preview/download/email show today's date.
    $docDate = date('Y-m-d');
    $generatedLabel = date('j F Y');

    $logoSrc = payslip_pdf_logo_src();
    $logoHtml = $logoSrc !== ''
        ? '<img src="' . $logoSrc . '" alt="IKWorx Logo" />'
        : '';

    $notesHtml = '';
    if ($hasOutstanding) {
        $notesHtml .= '<div class="note">Pending / overdue balance of R '
            . payslip_pdf_money($outstanding)
            . ' is still owed. Settle it via a payment arrangement.</div>';
    } elseif ($fullyClearedOverdue) {
        $notesHtml .= '<div class="cleared-note">Prior overdue of R '
            . payslip_pdf_money($overdueCleared)
            . ' was settled on this payslip.</div>';
    }

    $html = '<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Payslip - ' . htmlspecialchars($employeeName) . '</title>
    <style>' . payslip_pdf_css() . '</style>
</head>
<body>
<div class="sheet">
    <div class="company-name">INNOVATIVE KNOWLEDGE WORX</div>

    <table class="header-table">
        <tr>
            <td>
                <div class="address">
                    484 Hilda, Hatfield, Pretoria, Gauteng<br>
                    Phone: 012 667 5849 &nbsp;|&nbsp; Fax: 086 403 7914<br>
                    www.ikworx.co.za<br>
                    info@ikworx.co.za
                </div>
            </td>
            <td class="logo-cell">' . $logoHtml . '</td>
        </tr>
    </table>

    <div class="doc-title">Employee Payslip</div>
    <div style="text-align:center;font-size:10px;color:#64748b;margin:-8px 0 12px 0;">Monthly salary payslip</div>

    <div class="employee-box">
        <table class="emp-table">
            <tr>
                <td>
                    <span class="field-label">Name of Employee</span>
                    <span class="field-value">' . htmlspecialchars($employeeName) . '</span>
                </td>
                <td>
                    <span class="field-label">ID No</span>
                    <span class="field-value">' . htmlspecialchars($employeeId) . '</span>
                </td>
                <td>
                    <span class="field-label">Position</span>
                    <span class="field-value">' . htmlspecialchars($position !== '' ? $position : '—') . '</span>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <span class="field-label">Physical Address</span>
                    <span class="field-value">' . htmlspecialchars($address !== '' ? $address : '—') . '</span>
                </td>
                <td>
                    <span class="field-label">Contact No</span>
                    <span class="field-value">' . htmlspecialchars($contact !== '' ? $contact : '—') . '</span>
                </td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <tr>
            <th style="width:38%">Description</th>
            <th style="width:12%">Days</th>
            <th style="width:38%">Description</th>
            <th style="width:12%">Amount (ZAR)</th>
        </tr>
        <tr>
            <td class="label-cell">Standard Working Days in a Month</td>
            <td style="text-align:right">' . payslip_pdf_qty($standardWorkingDays) . '</td>
            <td class="label-cell">Total Gross</td>
            <td style="text-align:right">' . payslip_pdf_money($gross) . '</td>
        </tr>
        <tr>
            <td class="label-cell">Standard Working Hours on Daily Basis</td>
            <td style="text-align:right">' . payslip_pdf_qty($standardWorkingHours) . '</td>
            <td class="label-cell">Salary of overtime working</td>
            <td style="text-align:right">' . payslip_pdf_money($overtime) . '</td>
        </tr>
    </table>

    <table class="paid-table">
        <tr>
            <th>Pending Balance</th>
            <th>Travel</th>
            <th>Salary Paid</th>
        </tr>
        <tr>
            <td><span class="paid-value">' . payslip_pdf_money($outstanding) . '</span></td>
            <td><span class="paid-value">' . payslip_pdf_money($travel) . '</span></td>
            <td><span class="paid-value">' . payslip_pdf_money($salaryPaid) . '</span></td>
        </tr>
    </table>
    ' . $notesHtml . '

    <div class="section-bar">Computation of Gross Salary</div>
    <table class="comp-table">
        <tr>
            <td>
                <table class="comp-inner">
                    <tr>
                        <td class="comp-label">Hours worked</td>
                        <td class="comp-value">' . payslip_pdf_qty($hoursWorked) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Overtime hours</td>
                        <td class="comp-value">' . payslip_pdf_qty($overtimeHours) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Overtime in holidays</td>
                        <td class="comp-value">' . payslip_pdf_qty($overtimeHolidayHours) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Night shifts</td>
                        <td class="comp-value">' . payslip_pdf_qty($nightShifts) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Leave days</td>
                        <td class="comp-value">' . payslip_pdf_qty($leaveDays) . '</td>
                    </tr>
                </table>
            </td>
            <td>
                <table class="comp-inner">
                    <tr>
                        <td class="comp-label">Medical Aid</td>
                        <td class="comp-value">' . payslip_pdf_money($medical) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">PAYE</td>
                        <td class="comp-value">' . payslip_pdf_money($paye) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">UIF</td>
                        <td class="comp-value">' . payslip_pdf_money($uif) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Other deductions</td>
                        <td class="comp-value">' . payslip_pdf_money($otherDeductions) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Advance Salary</td>
                        <td class="comp-value">' . payslip_pdf_money($advance) . '</td>
                    </tr>
                    <tr>
                        <td class="comp-label">Total deductions</td>
                        <td class="comp-value"><strong>' . payslip_pdf_money($totalDeductions) . '</strong></td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="net-table">
        <tr>
            <td class="net-label">Net Salary (ZAR)</td>
            <td class="net-amount">' . payslip_pdf_money($net) . '</td>
        </tr>
    </table>

    <table class="footer-table">
        <tr>
            <td>
                <span class="footer-date-label">Document Date:</span>
                <span class="footer-date-value">' . htmlspecialchars($docDate) . '</span>
            </td>
            <td class="footer-generated">Document generated on: ' . htmlspecialchars($generatedLabel) . '</td>
        </tr>
    </table>
</div>
</body>
</html>';

    return $html;
}

function payslip_pdf_filename(array $data): string
{
    require_once __DIR__ . '/payslip_helpers.php';
    $name = payslip_export_name_slug($data);
    $stamp = date('Ymd_His');
    $prefix = payslip_is_overdue_payment($data) ? 'overdue_settlement' : 'payslip';
    return "{$prefix}_{$name}_{$stamp}.pdf";
}

function build_payslip_dompdf(array $data): \Dompdf\Dompdf
{
    $html = generate_payslip_html($data);

    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'Helvetica');
    $options->setChroot(realpath(__DIR__ . '/..') ?: dirname(__DIR__));

    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    return $dompdf;
}

function build_payslip_pdf_binary(array $data): string
{
    return build_payslip_dompdf($data)->output();
}

function stream_payslip_pdf(array $data, bool $attachment = true): void
{
    $dompdf = build_payslip_dompdf($data);
    $dompdf->stream(payslip_pdf_filename($data), ['Attachment' => $attachment ? 1 : 0]);
}

/**
 * Stream multiple payslips as a single PDF (page-break between each).
 */
function stream_multi_payslip_pdf(array $rows, string $filename = 'payslips.pdf'): void
{
    $parts = [];
    foreach ($rows as $row) {
        $pageHtml = generate_payslip_html($row);
        $pageHtml = preg_replace('/^.*?<body[^>]*>/is', '', $pageHtml);
        $pageHtml = preg_replace('/<\/body>.*$/is', '', $pageHtml);
        $parts[] = '<div style="page-break-after: always;">' . $pageHtml . '</div>';
    }

    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"/>
        <style>' . payslip_pdf_css() . '</style>
        </head><body>' . implode("\n", $parts) . '</body></html>';

    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'Helvetica');
    $options->setChroot(realpath(__DIR__ . '/..') ?: dirname(__DIR__));

    $dompdf = new Dompdf\Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream($filename, ['Attachment' => 1]);
}
