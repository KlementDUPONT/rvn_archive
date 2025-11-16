ᴿⱽᴺ Archive — Rebuilt (Option A Safe)
========================================

This rebuild creates a secure, GDPR-conscious archive app for storing **consented** or public data.
Features:
- PHP + PDO (no external frameworks), compatible with MAMP.
- Bootstrap 5 dark UI + custom CSS.
- Secure login (bcrypt), admin/user roles.
- Import preview with automatic sanitization/masking of sensitive values.
- Optional AES-256 encryption at rest for imported payloads (configured via includes/secret.php).
- Export JSON/CSV, per-entry export, and whole export.
- Consent tracking fields and annotation UI.
- All DB tables auto-created on first run.
Security notes:
- Change the secret key in includes/secret.php and ideally move it outside webroot.
- Change default admin password immediately after first login.
- Use HTTPS in production; secure backups and key management recommended.

Installation (local MAMP):
1. Unzip into MAMP's htdocs directory (e.g. /Applications/MAMP/htdocs/Shiraka-Archive).
2. Open http://localhost:8888/Shiraka-Archive/index.php (adjust port if needed).
3. Default admin: username `admin`, password `admin`.
4. Modify includes/secret.php before importing real data.
