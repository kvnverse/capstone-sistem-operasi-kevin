# Server Ubuntu `srv-kevin16178` — Konfigurasi, Hardening & Runbook

**Capstone Sistem Operasi — Tahap 1 & Tahap 2**  
Kevin Adijaya — A11.2025.16178 — Teknik Informatika S1  
Universitas Dian Nuswantoro — Fakultas Ilmu Komputer  
Mata Kuliah: Sistem Operasi (3 SKS, Semester 3) — Dosen: Adhitya Nugraha S.Kom, M.CS

Repositori ini menyimpan konfigurasi utama server Ubuntu `srv-kevin16178`
(`192.168.61.78/24`, VirtualBox **Host-Only**) yang telah **disamarkan**:
seluruh password, private key, token, `des_key`, dan kredensial asli tidak
diunggah ke repositori. Berkas yang memuat rahasia hanya ada di server dan
diganti dengan placeholder `CHANGE_ME_*` / berkas `*.example`.

- **Diagram arsitektur akhir:** [`docs/diagram-arsitektur.png`](docs/diagram-arsitektur.png) / [`docs/ARSITEKTUR.md`](docs/ARSITEKTUR.md)
- **Deployment documentation / runbook:** [`docs/RUNBOOK.md`](docs/RUNBOOK.md)
- **Bukti uji (transkrip):** [`docs/evidence/`](docs/evidence/)

## Ringkasan layanan

| Layanan | Versi | Port | Konfigurasi di server | Salinan di repo |
|---|---|---|---|---|
| Ubuntu Server | 26.04.1 LTS (kernel 7.0.0-34) | — | `enp0s3` 192.168.61.78/24 | — |
| BIND9 (DNS) | 9.20 | 53/TCP-UDP | `/etc/bind/named.conf.*`, `/etc/bind/db.kevin16178.local`, `/etc/bind/db.192.168.61` | `configs/dns/` |
| Apache2 + PHP | 2.4 + 8.5 | 80/TCP | `/etc/apache2/sites-available/*.conf`, `/etc/apache2/ports.conf` | `configs/web/apache2/` |
| Aplikasi Buku Tamu + Panel Admin | PHP/PDO | 80/TCP | `/var/www/kevin16178.local/`, `/var/www/admin.kevin16178.local/` | `configs/web/app/` |
| MariaDB | 11.8 | 3306 (localhost) | `/etc/mysql/mariadb.conf.d/50-server.cnf` | `configs/database/` |
| vsftpd (FTP) | 3.0.5 | 21 + pasif 40000–40100 | `/etc/vsftpd.conf` | `configs/ftp/vsftpd.conf` |
| Postfix (SMTP) | 3.10 | 25/TCP | `/etc/postfix/main.cf` | `configs/mail/postfix/main.cf` |
| Dovecot (IMAP/POP3) | 2.4.2 | 143/993/995/110 | `/etc/dovecot/conf.d/10-auth.conf`, `10-mail.conf` | `configs/mail/dovecot/` |
| Roundcube Webmail | 1.6.11 | via Apache | `/etc/roundcube/config.inc.php`, `/etc/roundcube/debian-db.php` | `configs/mail/roundcube/` |
| UFW (firewall) | 0.36.2 | — | `/etc/ufw/*`, `/etc/default/ufw` | `configs/firewall/` |
| Fail2ban | 1.1.0 | — | `/etc/fail2ban/jail.local`, `jail.d/defaults-debian.conf` | `configs/fail2ban/` |
| OpenSSH (key-only) | — | 22/TCP | `/etc/ssh/sshd_config`, `/etc/ssh/sshd_config.d/50-cloud-init.conf` | `configs/ssh/` |
| Cron + backup DB | cron | — | `/etc/cron.d/db-backup-kevin16178`, `/usr/local/bin/backup-db.sh`, `/etc/mysql/capstone-backup.cnf` | `configs/database/` + `scripts/` |

## Struktur repositori

```text
.
├── README.md
├── .gitignore
├── docs/
│   ├── ARSITEKTUR.md          # arsitektur akhir & relasi komponen
│   ├── RUNBOOK.md             # deployment documentation / runbook operasional
│   ├── diagram-arsitektur.png # diagram arsitektur akhir
│   └── evidence/              # transkrip uji UFW, Fail2ban, SSH, backup, restore, sanitasi
├── configs/
│   ├── dns/                   # BIND9: options, zone, reverse
│   ├── web/
│   │   ├── apache2/           # ports.conf + 3 VirtualHost
│   │   └── app/               # index.php, admin.php, config.php.example
│   ├── database/              # 50-server.cnf, skrip cron, backup cnf example, skema
│   ├── ftp/                   # vsftpd.conf
│   ├── mail/                  # postfix, dovecot, roundcube
│   ├── firewall/              # ufw rules & konfigurasi
│   ├── fail2ban/              # jail.local + defaults-debian.conf
│   └── ssh/                   # sshd_config (tanpa key)
├── scripts/
│   └── backup-db.sh           # skrip backup harian db_kevin16178
└── tools/
    └── scan_repo.py           # pemindai kredensial/kunci privat di repositori
```

## Keamanan & sanitasi

- **Tidak ada kredensial asli** di repositori: password DB, password panel admin,
  password akun email/FTP, `des_key` Roundcube, dan kredensial backup telah
  diganti placeholder. Verifikasi ada di [`docs/evidence/09-repo-check.txt`](docs/evidence/09-repo-check.txt)
  dan dapat diulang dengan `python tools/scan_repo.py`.
- **Tidak diunggah:** private key SSH (`~/.ssh/id_*`), `authorized_keys`,
  `rndc.key`, sertifikat/private key TLS, `/etc/roundcube/debian-db.php` asli,
  `/etc/mysql/capstone-backup.cnf` asli, dan berkas dump/backup database.
- Konfigurasi firewall hanya membuka port yang dipakai layanan: **22, 53, 80,
  21, 40000–40100, 25, 143**; default `deny incoming`.
- SSH hanya menerima **public key** (`PasswordAuthentication no`,
  `PermitRootLogin no`, `KbdInteractiveAuthentication no`).
- Fail2ban aktif dengan jail **sshd** dan **vsftpd** (ban 10 menit, maxretry 5).
- Backup database harian berjalan sebagai `root` via `/etc/cron.d/db-backup-kevin16178`
  pukul 02:00 UTC; kredensial disimpan di `/etc/mysql/capstone-backup.cnf`
  (`600 root:root`), output di `/home/kevin/backup` (`750 root:root`), retensi 14 berkas.

## Deployment singkat

Lihat prosedur lengkap di [`docs/RUNBOOK.md`](docs/RUNBOOK.md). Prinsipnya:
salin berkas dari `configs/...` ke path server yang sesuai, salin berkas
`*.example` menjadi berkas asli lalu isi kredensial langsung di server, uji
sintaks (`named-checkzone`, `apache2ctl configtest`, `sshd -t`, dll.), baru
reload layanan. Untuk backup:

```bash
sudo install -m 755 -o root -g root scripts/backup-db.sh /usr/local/bin/backup-db.sh
sudo install -m 644 -o root -g root configs/database/db-backup-kevin16178.cron \
  /etc/cron.d/db-backup-kevin16178
sudo install -m 600 -o root -g root configs/database/capstone-backup.cnf.example \
  /etc/mysql/capstone-backup.cnf   # lalu isi password asli di server
```

## Tautan repositori

- GitHub: <https://github.com/kvnverse/capstone-sistem-operasi-kevin>
- Visibilitas: publik (dapat diperiksa dosen tanpa permintaan akses tambahan).
- Kredensial asli tetap tidak masuk repositori; bila dosen memerlukan
  verifikasi langsung, akses diberikan melalui lingkungan VM masing-masing.

> Catatan: kredensial demo pada lingkungan Host-Only pembelajaran tidak ditulis
> di repositori ini dan **bukan** kredensial produksi.
