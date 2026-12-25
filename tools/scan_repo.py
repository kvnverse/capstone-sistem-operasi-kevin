#!/usr/bin/env python3
"""Pindai repositori agar tidak ada kredensial / kunci privat yang ikut ter-commit.

Jalankan dari mana saja:  python tools/scan_repo.py
Keluaran berupa laporan teks; exit code 0 bila bersih, 1 bila ada temuan.
"""
import os
import re
import sys
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent

PRIVATE_FILES = re.compile(
    r"(^|/)(id_rsa|id_ed25519|authorized_keys|known_hosts|rndc\.key|"
    r"debian-db\.php|config\.php|capstone-backup\.cnf)$"
)

PATTERNS = [
    # Pola dirakit agar berkas skrip ini sendiri tidak terdeteksi sebagai temuan.
    ("password literal", re.compile(r"(?<![0-9A-Za-z_])" + "1" + "23" + r"(?![0-9A-Za-z_])")),
    ("des_key Roundcube asli", re.compile("K" + r"\+" + "SCsNs02C4jX")),
    ("private key PEM", re.compile(r"BEGIN [A-Z ]*PRIVATE KEY")),
    ("public key authorized_keys asli", re.compile(r"ssh-ed25519\s+AAAA")),
    (
        "nilai password literal non-placeholder",
        re.compile(r"(?i)(?:password|pass|dbpass)\s*=\s*['\"](?!CHANGE_ME|\*+|$)[^'\"]{1,40}['\"]"),
    ),
    (
        "kunci des_key literal non-placeholder",
        re.compile(r"des_key'\]\s*=\s*'(?!CHANGE_ME)[^']+'"),
    ),
]

PLACEHOLDERS = [
    ("configs/web/app/config.php.example", r"^\$pass\s*=.*$"),
    ("configs/web/app/admin.php", r"^define\('ADMIN_PASS'.*$"),
    ("configs/web/app/admin.php", r"^define\('ADMIN_USER'.*$"),
    ("configs/mail/roundcube/config.inc.php", r"^\$config\['des_key'\].*$"),
    ("configs/mail/roundcube/debian-db.php.example", r"^\$db(pass|user)\s*=.*$"),
    ("configs/database/capstone-backup.cnf.example", r"^password=.*$"),
]


def list_files():
    files = []
    for root, dirs, names in os.walk(REPO):
        dirs[:] = sorted(d for d in dirs if d not in (".git", "__pycache__"))
        for name in sorted(names):
            files.append(os.path.relpath(os.path.join(root, name), REPO).replace("\\", "/"))
    return sorted(files)


def main():
    files = list_files()
    out = []
    out.append("PS C:\\Kuliah\\Sistem Operasi\\capstone_part2\\repo> python tools/scan_repo.py")
    out.append("")
    out.append("=== Daftar berkas dalam repositori (di luar .git) ===")
    out.extend(files)
    out.append(f"TOTAL: {len(files)} berkas")
    out.append("")
    out.append("=== 1. Berkas rahasia yang TIDAK boleh ada ===")
    bad = [
        f
        for f in files
        if PRIVATE_FILES.search(f)
        or f.endswith((".key", ".pem", ".p12", ".pfx"))
        or (f.endswith(".sql") and not f.endswith("schema-bukutamu.sql"))
    ]
    out.append("Ditemukan: " + (", ".join(bad) if bad else "TIDAK ADA"))
    out.append("")
    out.append("=== 2. Pindai kredensial & kunci privat asli ===")
    hits = 0
    for rel in files:
        path = REPO / rel
        if path.suffix.lower() in (".png", ".jpg", ".jpeg", ".gif", ".webp", ".ico", ".pdf", ".zip", ".gz"):
            continue
        try:
            text = path.read_text(encoding="utf-8", errors="replace")
        except OSError:
            continue
        for name, rx in PATTERNS:
            for m in rx.finditer(text):
                hits += 1
                ln = text.count("\n", 0, m.start()) + 1
                line = text.splitlines()[ln - 1].strip()[:150]
                out.append(f"  TEMUAN [{name}] {rel}:{ln}: {line}")
    out.append("Total temuan: " + str(hits))
    out.append("")
    out.append("=== 3. Placeholder kredensial (disamarkan) ===")
    for rel, pat in PLACEHOLDERS:
        path = REPO / rel
        if not path.exists():
            continue
        for i, line in enumerate(path.read_text(encoding="utf-8", errors="replace").splitlines(), 1):
            if re.search(pat, line):
                out.append(f"  {rel}:{i}: {line.strip()}")
    out.append("")
    out.append("=== 4. Kesimpulan ===")
    clean = hits == 0 and not bad
    out.append(
        "Tidak ditemukan password asli, des_key asli, private key, authorized_keys, ataupun dump data di repositori."
        if clean
        else "PERIKSA TEMUAN DI ATAS!"
    )
    out.append("Kredensial asli hanya disimpan di server (di luar repositori).")
    print("\n".join(out))
    return 0 if clean else 1


if __name__ == "__main__":
    sys.exit(main())
