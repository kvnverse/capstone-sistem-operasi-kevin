# Arsitektur Akhir Server `srv-kevin16178`

Dokumen ini menjelaskan arsitektur akhir VM Ubuntu Server setelah **Capstone
Tahap 1** (subdomain/Panel Admin, FTP, Mail/Webmail) dan **Capstone Tahap 2**
(hardening UFW/Fail2ban/SSH key-only, backup & restore, repositori Git).

![Diagram arsitektur akhir](diagram-arsitektur.png)

## 1. Lingkungan & jaringan

| Komponen | Nilai |
|---|---|
| Host | Windows 11 — adapter VirtualBox Host-Only "Ethernet 2" `192.168.61.1/24`, DNS diarahkan ke `192.168.61.78` |
| Jaringan | Host-Only `192.168.61.0/24` (tanpa NAT/gateway/internet; NIC2 NAT dimatikan) |
| VM | `srv-kevin16178` — Ubuntu Server 26.04.1 LTS, kernel 7.0.0-34-generic |
| Antarmuka VM | `enp0s3` `192.168.61.78/24` (+ `lo`); tidak ada default route |
| Akses administrasi | SSH key-only dari host: `ssh -i ~/.ssh/id_ed25519 kevin@kevin16178.local` |
| Domain utama | `kevin16178.local` (BIND9 zone + reverse `61.168.192.in-addr.arpa`) |
| Subdomain | `kevin16178.local` (aplikasi Buku Tamu), `admin.kevin16178.local` (Panel Admin), `mail.kevin16178.local` (Roundcube) |
| Record A | `@`, `www`, `srv`, `ns`, `admin`, `mail` → `192.168.61.78` (serial `2025092402`) |

## 2. Daftar komponen & hubungan

| Komponen | Port | Konfigurasi | Hubungan |
|---|---|---|---|
| **UFW** | — | `/etc/ufw/user.rules`, `/etc/default/ufw` | Menyaring seluruh trafik masuk ke VM; hanya port layanan yang diizinkan |
| **OpenSSH** | 22/TCP | `/etc/ssh/sshd_config`, `sshd_config.d/50-cloud-init.conf` | Hanya publik key; host mengelola VM lewat SSH |
| **Fail2ban** | — | `/etc/fail2ban/jail.local`, `jail.d/defaults-debian.conf` | Memantau log `sshd` (systemd journal) & `/var/log/vsftpd.log`; ban via set nftables `f2b-table` |
| **BIND9** | 53/TCP-UDP | `/etc/bind/named.conf.options`, `named.conf.local`, `db.kevin16178.local`, `db.192.168.61` | Resolusi nama domain/subdomain internal untuk host & VM; hanya melayani `192.168.61.0/24` |
| **Apache2 + PHP** | 80/TCP | `/etc/apache2/sites-available/*.conf` | Tiga VirtualHost: `kevin16178.local` → aplikasi Buku Tamu; `admin.kevin16178.local` → Panel Admin; `mail.kevin16178.local` → Roundcube |
| **Aplikasi Buku Tamu** | 80/TCP | `/var/www/kevin16178.local/index.php`, `config.php` | Menyimpan/menampilkan data pendaftar ke tabel `bukutamu` |
| **Panel Admin** | 80/TCP | `/var/www/admin.kevin16178.local/admin.php` | `require_once config.php` aplikasi utama; login admin; menampilkan 6 baris `bukutamu` |
| **MariaDB** | 3306 (localhost) | `/etc/mysql/mariadb.conf.d/50-server.cnf` (`bind-address=127.0.0.1`) | Menyimpan `db_kevin16178.bukutamu` dan database `roundcube` |
| **vsftpd** | 21 + pasif 40000–40100 | `/etc/vsftpd.conf` | Akun `ftpkevin` (shell nologin) chroot ke `/var/www`; upload/download berkas web |
| **Postfix** | 25/TCP | `/etc/postfix/main.cf` | SMTP internal domain `kevin16178.local`; pengiriman lokal ke Maildir |
| **Dovecot** | 143/993/995/110 | `/etc/dovecot/conf.d/10-auth.conf`, `10-mail.conf` | IMAP/POP3 akun `adminmail@kevin16178.local`, `staffmail@kevin16178.local`; Maildir di `/home/<user>/Maildir` |
| **Roundcube** | via Apache :80 | `/etc/roundcube/config.inc.php` (+ `debian-db.php`) | Webmail `mail.kevin16178.local`; IMAP `localhost:143`, SMTP `localhost:25` |
| **Cron + backup** | — | `/etc/cron.d/db-backup-kevin16178`, `/usr/local/bin/backup-db.sh`, `/etc/mysql/capstone-backup.cnf` | Harian 02:00 UTC: `mysqldump db_kevin16178` → `/home/kevin/backup/db_kevin16178_YYYYMMDD_HHMM.sql` + symlink `latest.sql`; log `/var/log/db-backup.log`; retensi 14 berkas |
| **Repository Git** | — | GitHub `kvnverse/capstone-sistem-operasi-kevin` | Menyimpan salinan konfigurasi yang telah disanitasi + runbook + diagram (di luar VM) |

## 3. Alur & batas kepercayaan

1. **Host → VM (Host-Only):** browser/PowerShell/curl di host memakai DNS
   `192.168.61.78` untuk `*.kevin16178.local`; trafik masuk melewati UFW.
2. **UFW:** default `deny incoming`; port yang diizinkan hanya 22, 53, 80, 21,
   40000–40100, 25, 143. Port lain yang listen (993/995/110 Dovecot, 3306
   MariaDB) tidak dapat diakses dari luar VM — terbukti dari uji port host.
3. **SSH:** hanya `publickey`; password dan root login ditolak. Kunci publik
   pengguna tersimpan di `/home/kevin/.ssh/authorized_keys` (tidak di repo).
4. **Fail2ban:** percobaan login berulang (SSH/FTP) memicu ban 10 menit melalui
   tabel nftables `f2b-table` (`addr-set-sshd`, `addr-set-vsftpd`); IP host
   `192.168.61.1` dikecualikan di `ignoreip` agar administrator tidak terkunci.
5. **Aplikasi web:** Apache melayani tiga VirtualHost terpisah; semuanya membaca
   database lokal MariaDB (`127.0.0.1:3306`) dengan user aplikasi `app_kevin`
   (bukan root). Berkas kredensial `config.php` berizin `640 root:www-data`.
6. **Email internal:** Roundcube → Dovecot (`localhost:143`) untuk baca/sesi dan
   Postfix (`localhost:25`) untuk kirim; pengiriman hanya antar akun domain
   `kevin16178.local` ke Maildir lokal, tanpa relay internet.
7. **Backup:** cron root menjalankan `backup-db.sh`; skrip membaca kredensial
   dari `/etc/mysql/capstone-backup.cnf` (`600 root:root`), menulis dump ke
   direktori `750 root:root`; restore diuji ke database sementara
   `db_kevin16178_restore` dan dibandingkan checksum-nya dengan database asli.
8. **Repositori Git:** salinan konfigurasi telah disanitasi (tanpa password,
   private key, token, `des_key`, dump data); bukti uji berupa transkrip teks
   tersimpan di `docs/evidence/`.
