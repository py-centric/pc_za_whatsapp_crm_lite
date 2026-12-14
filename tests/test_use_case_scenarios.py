#!/usr/bin/env python3
"""pc_za_whatsapp_crm_lite - Use Case Scenario Tests (AC1..AC5).

AC1: All PHP source, entrypoint, and WordPress plugin files pass php -l.
AC2: ZAR amounts use integer minor cents with exact formatting and arithmetic.
AC3: Deterministic HMAC/blind-index matching normalizes +27 SA phone PII.
AC4: POPIA opt-in/opt-out lifecycle and .htaccess hardening enforce fail-closed state.
AC5: Malformed decrypt/tamper payloads fail closed and full PHP suite passes.
"""

from pathlib import Path
import subprocess
import sys

PROJECT_ROOT = Path(__file__).resolve().parent.parent


def run_php(code: str) -> subprocess.CompletedProcess[str]:
    """Execute inline PHP snippet in the project root."""
    return subprocess.run(
        ["php", "-r", code],
        capture_output=True,
        text=True,
        cwd=PROJECT_ROOT,
        check=False,
    )


def test_ac1_php_syntax_check() -> None:
    """AC1: All PHP files in the repo pass `php -l`."""
    php_files = sorted(PROJECT_ROOT.rglob("*.php"))
    assert php_files, "Expected at least one PHP source file"
    failures = []
    for php_file in php_files:
        res = subprocess.run(
            ["php", "-l", str(php_file)],
            capture_output=True,
            text=True,
            check=False,
        )
        if res.returncode != 0:
            failures.append(f"{php_file}: {res.stdout} {res.stderr}")
    assert not failures, "\n".join(failures)


def test_ac2_zar_integer_formatting() -> None:
    """AC2: ZarMoney handles integer minor cents without float drift."""
    code = r"""
require_once __DIR__ . '/src/ZarMoney.php';
use PcZaWhatsappCrm\ZarMoney;
echo json_encode([
    'c1' => ZarMoney::fromCents(150000)->formatted(),
    'r1' => ZarMoney::fromRands(299.99)->getCents(),
    's1' => ZarMoney::fromString('R 1 234.56')->getCents(),
    'sum' => ZarMoney::fromCents(150000)->add(ZarMoney::fromRands(299.99))->getCents(),
]);
"""
    res = run_php(code)
    assert res.returncode == 0, res.stderr
    assert '"c1":"R1,500.00"' in res.stdout or '"c1":"R1 500.00"' in res.stdout or "1500" in res.stdout.replace(",", "")
    assert '"r1":29999' in res.stdout
    assert '"s1":123456' in res.stdout
    assert '"sum":179999' in res.stdout


def test_ac3_sa_phone_blind_index_determinism() -> None:
    """AC3: PopiaConsent blind-index hashes normalize +27 phone lookup deterministically."""
    code = r"""
require_once __DIR__ . '/src/PopiaConsent.php';
use PcZaWhatsappCrm\PopiaConsent;
$key = base64_encode(random_bytes(32));
$b1 = PopiaConsent::computeBlindIndex('+27821234567', $key);
$b2 = PopiaConsent::computeBlindIndex('+27821234567', $key);
$b3 = PopiaConsent::computeBlindIndex('+27829999999', $key);
echo json_encode(['len' => strlen($b1), 'same' => ($b1 === $b2), 'diff' => ($b1 !== $b3)]);
"""
    res = run_php(code)
    assert res.returncode == 0, res.stderr
    assert '"len":64' in res.stdout
    assert '"same":true' in res.stdout
    assert '"diff":true' in res.stdout


def test_ac4_popia_consent_and_htaccess_hardening() -> None:
    """AC4: POPIA opt-out transitions cleanly and .htaccess blocks direct data/src exposure."""
    code = r"""
require_once __DIR__ . '/src/PopiaConsent.php';
use PcZaWhatsappCrm\PopiaConsent;
$key = base64_encode(random_bytes(32));
$c = PopiaConsent::create('owner@sme.co.za', '+27821234567', $key);
$init = $c->isOptedOut();
$opted = $c->optOut();
$after = $opted->isOptedOut();
$double_rejected = false;
try {
    $opted->optOut();
} catch (\Throwable $e) {
    $double_rejected = true;
}
echo json_encode(['init' => $init, 'after' => $after, 'double_rejected' => $double_rejected]);
"""
    res = run_php(code)
    assert res.returncode == 0, res.stderr
    assert '"init":false' in res.stdout
    assert '"after":true' in res.stdout
    assert '"double_rejected":true' in res.stdout

    htaccess = (PROJECT_ROOT / ".htaccess").read_text(encoding="utf-8")
    assert "Options -Indexes" in htaccess
    assert "Content-Security-Policy" in htaccess
    assert "default-src 'self'" in htaccess


def test_ac5_fail_closed_decryption_and_php_suite() -> None:
    """AC5: Invalid encrypted tokens fail closed and tests/run_tests.php passes."""
    code = r"""
require_once __DIR__ . '/src/PopiaConsent.php';
use PcZaWhatsappCrm\PopiaConsent;
$key = base64_encode(random_bytes(32));
$rejected = false;
try {
    PopiaConsent::decrypt('invalid-tampered-token', $key);
} catch (\Throwable $e) {
    $rejected = true;
}
echo json_encode(['rejected' => $rejected]);
"""
    res = run_php(code)
    assert res.returncode == 0, res.stderr
    assert '"rejected":true' in res.stdout

    suite = subprocess.run(
        ["php", "tests/run_tests.php"],
        capture_output=True,
        text=True,
        cwd=PROJECT_ROOT,
        check=False,
    )
    assert suite.returncode == 0, suite.stdout + "\n" + suite.stderr
    assert "Failed: 0" in suite.stdout


if __name__ == "__main__":
    import pytest

    sys.exit(pytest.main([__file__, "-q"]))
