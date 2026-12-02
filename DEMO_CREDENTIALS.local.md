# OBE360 — Local Demo Account Credentials (Git-Ignored)

> **Security Note:** This file is listed in `.gitignore` and blocked from HTTP access via `.htaccess`. Change or remove these demo accounts before any production deployment.

All seeded demo passwords are stored hashed with `password_hash(..., PASSWORD_BCRYPT)` in the `users` table:

| Role | Username | Institutional Email | Password | Portal Scope |
|---|---|---|---|---|
| **HOD** | `hod_cs` | `hod.cse@obe360.edu` | `Hod@2026!` | Institutional outcomes, approvals, gap analysis, what-if simulator, accreditation |
| **Admin** | `admin` | `admin@obe360.edu` | `Admin@2026!` | System & user administration |
| **Exam Cell** | `exam_cell` | `examcell@obe360.edu` | `Exam@2026!` | Blueprint config, balanced paper generation, question swap, locking |
| **Faculty 1** | `fac_sharma` | `priya.sharma@obe360.edu` | `Faculty@2026!` | `CS301` Data Structures, `CS303` Operating Systems |
| **Faculty 2** | `fac_nair` | `vikram.nair@obe360.edu` | `Faculty@2026!` | `CS302` Database Management Systems |
| **Student 1** | `stu_101` | `23cs101@obe360.edu` | `Student@2026!` | Roll `23CS101` — Aarav Patel |
| **Student 2** | `stu_102` | `23cs102@obe360.edu` | `Student@2026!` | Roll `23CS102` — Diya Krishnan |
| **Student 3** | `stu_103` | `23cs103@obe360.edu` | `Student@2026!` | Roll `23CS103` — Rohan Verma |
| **Student 4** | `stu_104` | `23cs104@obe360.edu` | `Student@2026!` | Roll `23CS104` — Sneha Iyer |
| **Student 5** | `stu_105` | `23cs105@obe360.edu` | `Student@2026!` | Roll `23CS105` — Kabir Malhotra |
