<?php
/**
 * LegalFlow - Core Function Tests
 * 
 * Tests for helper functions in includes/functions.php and auth.php.
 * Run with: php tests/functionsTest.php
 * 
 * @version 1.0.0
 */

// Bootstrap
define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';

$passed = 0;
$failed = 0;

function test(string $name, bool $condition): void {
    global $passed, $failed;
    if ($condition) {
        echo "  PASS: $name\n";
        $passed++;
    } else {
        echo "  FAIL: $name\n";
        $failed++;
    }
}

echo "LegalFlow Function Tests\n";
echo str_repeat('-', 50) . "\n";

// ─── Phone number tests ─────────────────────────────────────────────────────
echo "\n[Phone Number Formatting]\n";

test('Normalises 0712345678 to +27 format',
    normalisePhoneSA('0712345678') === '+27712345678');

test('Normalises +27712345678 (keeps existing format)',
    normalisePhoneSA('+27712345678') === '+27712345678');

test('Normalises 27712345678 (adds +)',
    normalisePhoneSA('27712345678') === '+27712345678');

test('Returns false for invalid number',
    normalisePhoneSA('123') === false);

test('Returns false for empty string',
    normalisePhoneSA('') === false);

test('Formats +27712345678 for display',
    formatPhoneDisplay('+27712345678') === '+27 71 234 5678');

// ─── WhatsApp link tests ─────────────────────────────────────────────────────
echo "\n[WhatsApp Links]\n";

test('waMeLink generates correct URL',
    waMeLink('+27712345678', 'Hello') === 'https://wa.me/27712345678?text=Hello');

test('waMeLink without text',
    waMeLink('+27712345678') === 'https://wa.me/27712345678');

// ─── Date/time tests ─────────────────────────────────────────────────────────
echo "\n[Date/Time Utilities]\n";

$testDate = date(DATE_FORMAT, strtotime('+2 days'));
test('daysUntilAppointment returns positive for future date',
    daysUntilAppointment($testDate) > 0);

test('daysUntilAppointment returns 0 for today',
    daysUntilAppointment(date(DATE_FORMAT)) === 0);

test('daysUntilAppointment returns negative for past date',
    daysUntilAppointment(date(DATE_FORMAT, strtotime('-2 days'))) < 0);

// ─── CSRF token tests ────────────────────────────────────────────────────────
echo "\n[CSRF Protection]\n";

require_once __DIR__ . '/../includes/auth.php';

$token = generateCsrfToken();
test('generateCsrfToken returns a 64-char hex string',
    strlen($token) === 64 && ctype_xdigit($token));

test('verifyCsrfToken accepts valid token',
    verifyCsrfToken($token) === true);

test('verifyCsrfToken rejects empty token',
    verifyCsrfToken('') === false);

test('verifyCsrfToken rejects invalid token',
    verifyCsrfToken('invalid') === false);

// ─── Safe truncate tests ─────────────────────────────────────────────────────
echo "\n[String Utilities]\n";

test('safeTruncate shortens long strings',
    safeTruncate('Hello World', 5) === 'Hello');

test('safeTruncate keeps short strings',
    safeTruncate('Hi', 10) === 'Hi');

test('safeTruncate handles empty string',
    safeTruncate('', 10) === '');

// ─── Summary ─────────────────────────────────────────────────────────────────
echo "\n" . str_repeat('-', 50) . "\n";
echo "Results: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
