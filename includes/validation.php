<?php
/**
 * Simple field validation helpers for employee forms.
 */

function validation_normalize_sa_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === null) {
        return '';
    }
    if (str_starts_with($digits, '27') && strlen($digits) === 11) {
        return '0' . substr($digits, 2);
    }
    return $digits;
}

/**
 * @param array<string,mixed> $fields
 * @return list<string>
 */
function validation_employee_fields(array $fields): array
{
    $errors = [];

    $employeeId = (string) ($fields['employee_id'] ?? '');
    if (!preg_match('/^\d{13}$/', $employeeId)) {
        $errors[] = 'Employee ID must be a 13-digit South African ID number.';
    }

    $first = trim((string) ($fields['first_name'] ?? ''));
    $last = trim((string) ($fields['last_name'] ?? ''));
    if ($first === '' || $last === '') {
        $errors[] = 'First and last name are required.';
    }

    $email = trim((string) ($fields['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address is invalid.';
    }

    $contact = trim((string) ($fields['contact_no'] ?? ''));
    if ($contact !== '' && !preg_match('/^(0\d{9}|\+?27\d{9})$/', $contact)) {
        $errors[] = 'Contact number must be a valid South African phone number.';
    }

    $monthly = (float) ($fields['monthly_salary'] ?? 0);
    if ($monthly < 500 || $monthly > 1000000) {
        $errors[] = 'Monthly salary must be between R500 and R1,000,000.';
    }

    return $errors;
}
