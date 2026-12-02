# OBE360 — Outcome-Based Education & Academic Intelligence Platform

**Full Name:** Outcome-Based Education & Academic Intelligence Platform  
**Live Demo:** http://obe360.infinityfreeapp.com/  
**Stack:** PHP 8.1+ (PDO) · MySQL 8.0+ · Apache 2.4+ · HTML5 / CSS3 / Vanilla ES6+ (Zero external CDNs, 100% offline-capable)

---

## Overview

OBE360 connects Outcome-Based Education (OBE) governance, balanced examination paper generation, rubric/CSV evaluation, CO–PO attainment analytics, gap analysis, what-if simulation, and personalized student remediation into one unified workflow:

> Question Bank $\rightarrow$ Examination Blueprint $\rightarrow$ Question Paper (Versioned & Approved) $\rightarrow$ Student Assessment $\rightarrow$ CO Attainment $\rightarrow$ PO Attainment $\rightarrow$ Learning Gap Detection $\rightarrow$ Remedial Action $\rightarrow$ Performance Improvement.

---

## Quick Start (Local Development)

1. Ensure Apache 2.4+ (`mod_rewrite`, `mod_headers`, `AllowOverride All`) and MySQL 8.0+ are running.
2. **Option A (Browser Installer):** Open `http://<your-host>/<obe360-path>/setup.php` and provide your privileged MySQL installer credentials.
3. **Option B (Terminal Interactive Installer + Auto-Verification):**
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\run_install.ps1
   ```
   This prompts securely (masked input) for your MySQL admin password, creates the `obe360` database, runs `database.sql`, provisions a least-privilege `obe360_app` runtime user, seeds demo data, writes `config/env.local.php`, locks `setup.php` (`config/.installed.lock`), and runs `scripts/verify_phase2.php`.
4. **Demo Credentials:** Seeded demo account passwords are stored locally in the Git-ignored file `DEMO_CREDENTIALS.local.md` (never committed to source control).

---

## Seeded Demo Accounts (Usernames, Emails & Passwords)

| Role | Username | Institutional Email | Password | Scope |
|---|---|---|---|---|
| **HOD** | `hod_cs` | `hod.cse@obe360.edu` | `Hod@2026!` | Institutional outcomes, approvals, gap analysis, what-if simulator, accreditation |
| **Admin** | `admin` | `admin@obe360.edu` | `Admin@2026!` | System & user administration |
| **Exam Cell** | `exam_cell` | `examcell@obe360.edu` | `Exam@2026!` | Blueprint config, balanced paper generation, question swap, locking |
| **Faculty 1** | `fac_sharma` | `priya.sharma@obe360.edu` | `Faculty@2026!` | `CS301` Data Structures, `CS303` Operating Systems |
| **Faculty 2** | `fac_nair` | `vikram.nair@obe360.edu` | `Faculty@2026!` | `CS302` Database Management Systems |
| **Students 1–5** | `stu_101` .. `stu_105` | `23cs101`..`23cs105@obe360.edu` | `Student@2026!` | Enrolled cohort (`23CS101`–`23CS105`) |

---

## Portability & Hosting Deployment

- **No hardcoded local paths or URLs:** `config/config.php` dynamically resolves `BASE_URL` across subdirectories (`/obe360`), Apache aliases, or domain roots (`/`), and supports overriding via `APP_BASE_URL` in `.env`.
- **Two configuration options:** Copy `.env.example` to `.env` (for hosting panels/Docker/VPS) **or** let `setup.php` generate `config/env.local.php` automatically.
- See [INSTALLATION_GUIDE.md](INSTALLATION_GUIDE.md) for transferring to another computer or deploying to a production PHP/MySQL server.

---

## Documentation Index
- [ARCHITECTURE.md](ARCHITECTURE.md) — System design, attainment formulas, RBAC, versioning, backup & recovery.
- [DATABASE_DESIGN.md](DATABASE_DESIGN.md) — 28-table 3NF ER model and calculation lineage.
- [INSTALLATION_GUIDE.md](INSTALLATION_GUIDE.md) — Local setup, cross-machine transfer, and hosting deployment.
- [PROJECT_STATUS.md](PROJECT_STATUS.md) — Live phase tracker.
