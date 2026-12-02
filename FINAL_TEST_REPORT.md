# OBE360 — Final Test Report

**Date:** 2026-12-02  
**Environment:** PHP 8.1.25 (`C:\xam\php\php.exe`), MySQL 8.0.43 (`MYSQL80`), Apache 2.4.58 (`http://localhost/obe360/`)

---

## 1. PHP Syntax Verification (`php -l`)

- **Total `.php` files scanned:** 93
- **Passed:** 93
- **Failed:** 0

---

## 2. Automated Phase Regression Suites (CLI + HTTP)

| Suite | Passed | Failed | Total |
|---|---:|---:|---:|
| `scripts/verify_phase2.php` | 66 | 0 | 66 |
| `scripts/verify_phase3.php` | 74 | 0 | 74 |
| `scripts/verify_phase4.php` | 59 | 0 | 59 |
| `scripts/verify_phase5.php` | 65 | 0 | 65 |
| `scripts/verify_phase6.php` | 55 | 0 | 55 |
| `scripts/verify_phase7.php` | 36 | 0 | 36 |
| `scripts/verify_phase8.php` | 35 | 0 | 35 |
| `scripts/verify_phase9.php` | 26 | 0 | 26 |
| **Total** | **416** | **0** | **416** |

---

## 3. Live Chromium Browser QA (Phase 9)

- **Host-observed origin:** `http://localhost` (no blocked origins)
- **`hod_cs` on `hod/accreditation_reports.php`:** HTTP `200 OK`, 0 JS console errors, 0 PHP errors, 0 failed network requests, 0 horizontal overflow at `1280×800` and `390×844`.
- **`hod_cs` on `reports/attainment_report.php?course_id=1`:** HTTP `200 OK`, 0 JS console errors, 0 PHP errors, 0 failed network requests, 0 horizontal overflow at `1280×800` and `390×844`.
- **`hod_cs` on `reports/co_po_report.php?course_id=1`:** HTTP `200 OK`, 0 JS console errors, 0 PHP errors, 0 failed network requests, 0 horizontal overflow at `1280×800` and `390×844`.
- **`fac_sharma` on `hod/accreditation_reports.php`:** HTTP `403 Forbidden`.
- **`stu_101` on `reports/attainment_report.php?course_id=1`:** HTTP `403 Forbidden`.
