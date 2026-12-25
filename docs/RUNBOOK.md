# Deployment Documentation / Runbook — `srv-kevin16178`

Runbook operasional server Ubuntu `srv-kevin16178` (`192.168.61.78/24`,
VirtualBox Host-Only). Menjelaskan fungsi layanan, lokasi berkas konfigurasi,
cara memeriksa status layanan, prosedur deployment konfigurasi dari repositori,
serta prosedur backup dan restore database.

- **Arsitektur:** lihat [`ARSITEKTUR.md`](ARSITEKTUR.md) dan `diagram-arsitektur.png`
- **Identitas:** Kevin Adijaya — A11.2025.16178 — Sistem Operasi — Capstone Tahap 2
- **Versi:** 25 Desember 2026

---

## 1. Prasyarat & akses

1. VM berjalan: `VBoxManage startvm "srv-kevin16178" --type headless` (di host).
2. Adapter Host-Only "Ethernet 2" di host: IP `192.168.61.1/24`, DNS `192.168.61.78`.
3. Login SSH dari host hanya dengan **private key** (`PasswordAuthentication no`):

   ```powershell
   ssh -i "$env:USERPROFILE\.ssh\id_ed25519" kevin@kevin16178.local
   ```

4. Perintah administrasi memakai `sudo` (password akun `kevin` tidak ditulis di repo).
5. Seluruh pengujian/layanan berjalan di jaringan Host-Only; tidak ada NAT/internet.

---

## 2. Inventaris layanan & lokasi konfigurasi

| Layanan (unit systemd) | Fungsi | Port (UFW) | Konfigurasi di server | Salinan repo |
|---|---|---|---|---|
| `named` | DNS internal `kevin16178.local` | 53/TCP-UDP | `/etc/bind/named.conf.options`, `/etc/bind/named.conf.local`, `/etc/bind/db.kevin16178.local`, `/etc/bind/db.192.168.61` | `configs/dns/` |
| `apache2` | Web server 3 VirtualHost | 80/TCP | `/etc/apache2/ports.conf`, `/etc/apache2/sites-available/{kevin16178.local,admin.kevin16178.local,mail.kevin16178.local}.conf` | `configs/web/apache2/` |
| `mariadb` | Database `db_kevin16178` & `roundcube` | 3306 (hanya `127.0.0.1`) | `/etc/mysql/mariadb.conf.d/50-server.cnf` | `configs/database/50-server.cnf` |
| `vsftpd` | FTP server (chroot `/var/www`) | 21/TCP + 40000–40100/TCP | `/etc/vsftpd.conf` | `configs/ftp/vsftpd.conf` |
| `postfix` | SMTP internal `kevin16178.local` | 25/TCP | `/etc/postfix/main.cf` | `configs/mail/postfix/main.cf` |
| `dovecot` | IMAP/POP3 + Maildir | 143/TCP (993/995/110 tidak dibuka UFW) | `/etc/dovecot/conf.d/10-auth.conf`, `10-mail.conf`, `/etc/dovecot/dovecot.conf` | `configs/mail/dovecot/` |
| `apache2` + Roundcube | Webmail `mail.kevin16178.local` | 80/TCP | `/etc/roundcube/config.inc.php`, `/etc/roundcube/debian-db.php` | `configs/mail/roundcube/` (des_key & db pass disamarkan) |
| `ufw` | Firewall default deny | — | `/etc/ufw/user.rules`, `user6.rules`, `/etc/ufw/ufw.conf`, `/etc/default/ufw` | `configs/firewall/` |
| `fail2ban` | Proteksi brute-force sshd & vsftpd | — | `/etc/fail2ban/jail.local`, `/etc/fail2ban/jail.d/defaults-debian.conf` | `configs/fail2ban/` |
| `ssh` | Akses administrasi key-only | 22/TCP | `/etc/ssh/sshd_config`, `/etc/ssh/sshd_config.d/50-cloud-init.conf` | `configs/ssh/` |
| `cron` | Backup harian 02:00 UTC | — | `/etc/cron.d/db-backup-kevin16178`, `/usr/local/bin/backup-db.sh`, `/etc/mysql/capstone-backup.cnf` | `configs/database/` + `scripts/backup-db.sh` |
| Aplikasi web | Buku Tamu + Panel Admin | 80/TCP | `/var/www/kevin16178.local/{index.php,config.php}`, `/var/www/admin.kevin16178.local/admin.php` | `configs/web/app/` (`config.php.example` disamarkan) |

Berkas rahasia yang **tidak** ada di repo: `/etc/mysql/capstone-backup.cnf`,
`/etc/roundcube/debian-db.php`, `/var/www/kevin16178.local/config.php` asli,
`/home/kevin/.ssh/authorized_keys`, private key, dan dump database.

---

## 3. Pemeriksaan status layanan

### 3.1 Status semua layanan inti

```bash
for s in named apache2 mariadb vsftpd postfix dovecot fail2ban ufw ssh cron; do
  printf '%-10s %s\n' "$s" "$(systemctl is-active "$s")"
done
sudo ss -tulpn | grep -E ':(21|22|25|53|80|143|3306)\b'
```

Semua harus `active`.

### 3.2 DNS

```bash
sudo named-checkzone kevin16178.local /etc/bind/db.kevin16178.local   # harus "OK"
dig +short @192.168.61.78 admin.kevin16178.local                       # 192.168.61.78
dig +short @192.168.61.78 mail.kevin16178.local                        # 192.168.61.78
# dari host:
nslookup admin.kevin16178.local
```

### 3.3 Apache & aplikasi web

```bash
sudo apache2ctl configtest       # Syntax OK
sudo apache2ctl -S               # tampil 3 namevhost: kevin16178.local, admin..., mail...
# dari host:
curl.exe -s -o NUL -w "%{http_code}`n" http://kevin16178.local/
curl.exe -s -o NUL -w "%{http_code}`n" http://admin.kevin16178.local/admin.php
curl.exe -s -o NUL -w "%{http_code}`n" http://mail.kevin16178.local/
```

### 3.4 MariaDB

```bash
sudo mysql -e "SELECT COUNT(*) AS baris FROM db_kevin16178.bukutamu;"   # 6
sudo mysql -e "SHOW DATABASES LIKE 'db_kevin16178%';"
sudo mysql -e "SHOW GRANTS FOR 'app_kevin'@'localhost';"
```

### 3.5 FTP (vsftpd)

```bash
systemctl is-active vsftpd
sudo grep -E '^(anonymous_enable|local_enable|write_enable|chroot_local_user|allow_writeable_chroot|pasv_min_port|pasv_max_port|check_shell)=' /etc/vsftpd.conf
# dari host (mode pasif, akun ftpkevin):
curl.exe -sS --user "ftpkevin:<PASSWORD_FTP>" ftp://kevin16178.local/ --list-only   # isi password asli di lokal
```

### 3.6 Mail (Postfix, Dovecot, Roundcube)

```bash
sudo postconf -n | grep -E '^(home_mailbox|mydestination|mydomain|myhostname|myorigin|inet_interfaces) ='
sudo dovecot --version
sudo doveconf -n | grep -E '^(auth_username_format|mail_driver|mail_home) ='
sudo doveadm auth test adminmail@kevin16178.local '<PASSWORD_EMAIL>'   # isi password asli di lokal
sudo mailq                               # "Mail queue is empty"
sudo tail -n 20 /var/log/mail.log
```

Webmail: buka `http://mail.kevin16178.local/` dari host; login memakai alamat
email lengkap (`adminmail@kevin16178.local` / `staffmail@kevin16178.local`).

### 3.7 Firewall UFW

```bash
sudo ufw status verbose
sudo ufw status numbered
sudo ufw show added
systemctl is-active ufw
```

Aturan yang benar: allow `22/tcp`, `53`, `80/tcp`, `21/tcp`,
`40000:40100/tcp`, `25/tcp`, `143/tcp`; default incoming `deny`.

### 3.8 Fail2ban

```bash
systemctl is-active fail2ban
sudo fail2ban-client status
sudo fail2ban-client status sshd
sudo fail2ban-client status vsftpd
sudo fail2ban-client get sshd bantime   # 600
sudo fail2ban-client get sshd findtime  # 600
sudo fail2ban-client get sshd maxretry  # 5
sudo tail -n 20 /var/log/fail2ban.log
```

Uji ban manual (aman, memakai IP dokumentasi `203.0.113.50`):

```bash
sudo fail2ban-client set sshd banip 203.0.113.50
sudo fail2ban-client status sshd            # Banned IP list: 203.0.113.50
sudo nft list table inet f2b-table          # set addr-set-sshd berisi IP tersebut
sudo fail2ban-client set sshd unbanip 203.0.113.50
sudo fail2ban-client status sshd            # kembali kosong
```

### 3.9 SSH key-only

```bash
sudo sshd -T | grep -E '^(passwordauthentication|pubkeyauthentication|permitrootlogin|kbdinteractiveauthentication)'
# passwordauthentication no / pubkeyauthentication yes / permitrootlogin no / kbdinteractiveauthentication no
# dari host — login key harus berhasil:
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" kevin@kevin16178.local "whoami; hostname"
# dari host — login password harus ditolak:
ssh -o PubkeyAuthentication=no -o PreferredAuthentications=password -o BatchMode=yes kevin@kevin16178.local exit
# -> Permission denied (publickey).
```

---

## 4. Prosedur backup database

### 4.1 Mekanisme

- **Jadwal:** `/etc/cron.d/db-backup-kevin16178` — setiap hari pukul **02:00 UTC**
  (`0 2 * * * root /usr/local/bin/backup-db.sh >> /var/log/db-backup.log 2>&1`).
- **Skrip:** `/usr/local/bin/backup-db.sh` (root, `755`) — `mysqldump
  --defaults-extra-file=/etc/mysql/capstone-backup.cnf --single-transaction
  --routines --triggers db_kevin16178`; hasil disimpan ke
  `/home/kevin/backup/db_kevin16178_YYYYMMDD_HHMM.sql` (`640 root:root`).
- **Symlink:** `/home/kevin/backup/latest.sql` → berkas backup terbaru.
- **Kredensial:** `/etc/mysql/capstone-backup.cnf` (`600 root:root`, user
  `app_kevin`); tidak pernah ditulis di skrip maupun repo.
- **Direktori backup:** `/home/kevin/backup` (`750 root:root`).
- **Log:** `/var/log/db-backup.log`.
- **Retensi:** 14 berkas `db_kevin16178_*.sql` terbaru; berkas lebih lama dihapus otomatis.
- **Cron user `kevin`:** dikosongkan (migrasi dari crontab user ke `/etc/cron.d`
  agar berjalan sebagai root dan kredensial tidak perlu dibaca user biasa).

### 4.2 Menjalankan backup manual & verifikasi

```bash
sudo /usr/local/bin/backup-db.sh
sudo tail -n 10 /var/log/db-backup.log
sudo ls -l /home/kevin/backup/
sudo readlink -f /home/kevin/backup/latest.sql
sudo head -n 5 /home/kevin/backup/latest.sql     # dump SQL valid
```

### 4.3 Deployment berkas backup dari repo

```bash
# dari salinan repo di server (atau scp dari host):
sudo install -m 755 -o root -g root scripts/backup-db.sh /usr/local/bin/backup-db.sh
sudo install -m 644 -o root -g root configs/database/db-backup-kevin16178.cron \
  /etc/cron.d/db-backup-kevin16178
sudo install -m 600 -o root -g root configs/database/capstone-backup.cnf.example \
  /etc/mysql/capstone-backup.cnf
sudoedit /etc/mysql/capstone-backup.cnf          # isi password asli di server
sudo chown root:root /etc/mysql/capstone-backup.cnf && sudo chmod 600 /etc/mysql/capstone-backup.cnf
sudo mkdir -p /home/kevin/backup && sudo chown root:root /home/kevin/backup && sudo chmod 750 /home/kevin/backup
sudo -u kevin crontab -r 2>/dev/null || true     # pastikan tidak ada job ganda di crontab user
systemctl is-active cron
```

Verifikasi cron benar-benar berjalan: tambahkan sementara
`/etc/cron.d/zz-test` berisi `* * * * * root /usr/local/bin/backup-db.sh >> /var/log/db-backup.log 2>&1`,
tunggu 1–2 menit, pastikan baris log & berkas backup baru muncul, lalu hapus
berkas cron uji tersebut.

---

## 5. Prosedur restore database

> Restore produksi menimpa database `db_kevin16178`. Selalu uji dulu ke
> database sementara `db_kevin16178_restore` sebelum menyentuh database produksi.
> Lakukan restore produksi saat trafik rendah / maintenance.

### 5.1 Uji restore (drill) ke database sementara — prosedur yang telah diuji

```bash
LATEST=/home/kevin/backup/latest.sql
sudo readlink -f "$LATEST"
sudo mysql -N -e 'SELECT COUNT(*) AS baris_db_asli FROM db_kevin16178.bukutamu;'

# 1) buat database sementara & impor backup terbaru
sudo mysql -e 'DROP DATABASE IF EXISTS db_kevin16178_restore; CREATE DATABASE db_kevin16178_restore;'
sudo bash -c 'mysql db_kevin16178_restore < /home/kevin/backup/latest.sql'

# 2) verifikasi jumlah baris & checksum harus identik dengan database asli
sudo mysql -e 'SELECT COUNT(*) AS baris_restore FROM db_kevin16178_restore.bukutamu;
               CHECKSUM TABLE db_kevin16178.bukutamu, db_kevin16178_restore.bukutamu;'

# 3) simulasi kehilangan data lalu pulihkan kembali
sudo mysql -e 'DELETE FROM db_kevin16178_restore.bukutamu WHERE id=6;
               SELECT COUNT(*) AS setelah_hapus FROM db_kevin16178_restore.bukutamu;'
sudo bash -c 'mysql db_kevin16178_restore < /home/kevin/backup/latest.sql'
sudo mysql -e 'SELECT COUNT(*) AS setelah_restore_ulang FROM db_kevin16178_restore.bukutamu;
               CHECKSUM TABLE db_kevin16178.bukutamu, db_kevin16178_restore.bukutamu;'

# 4) bersihkan database sementara & pastikan database asli tetap utuh
sudo mysql -e 'DROP DATABASE db_kevin16178_restore;'
sudo mysql -N -e 'SELECT COUNT(*) AS baris_db_asli FROM db_kevin16178.bukutamu;'
```

Hasil yang diharapkan (tercatat di `docs/evidence/07-restore.txt`):
`baris_db_asli=6`, `baris_restore=6`, checksum `bukutamu` asli dan restore sama
(`3547097400` vs `3547097400`), setelah `DELETE id=6` menjadi `5`, setelah impor
ulang kembali `6` dengan checksum sama; database sementara dihapus dan database
asli tetap `6` baris.

### 5.2 Restore ke database produksi (bila diperlukan)

```bash
# 1) backup pengaman sebelum menimpa
sudo /usr/local/bin/backup-db.sh

# 2) hentikan penulisan aplikasi (opsional: maintenance)
sudo systemctl stop apache2

# 3) impor backup pilihan ke database produksi (root via socket)
sudo mysql -e 'DROP DATABASE db_kevin16178; CREATE DATABASE db_kevin16178 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
sudo bash -c 'mysql db_kevin16178 < /home/kevin/backup/latest.sql'

# 4) verifikasi
sudo mysql -e 'SELECT COUNT(*) FROM db_kevin16178.bukutamu;
               SELECT * FROM db_kevin16178.bukutamu ORDER BY id;'
sudo systemctl start apache2
curl.exe -s -o NUL -w "%{http_code}`n" http://kevin16178.local/
curl.exe -s -o NUL -w "%{http_code}`n" http://admin.kevin16178.local/admin.php
```

Catatan: hak akses `app_kevin` melekat pada nama database sehingga tidak perlu
membuat ulang grant setelah restore. Database `roundcube` (sesi webmail) tidak
termasuk backup `db_kevin16178`; bila perlu, backup terpisah dengan
`mysqldump roundcube`.

### 5.3 Pemulihan berkas web / konfigurasi

Konfigurasi server tersimpan di repositori Git; bila berkas konfigurasi
terhapus/berubah, salin ulang dari `configs/...` di repo, sesuaikan placeholder
kredensial, validasi sintaks, lalu reload layanan terkait.

---

## 6. Deployment konfigurasi dari repositori

> Jangan menimpa konfigurasi server tanpa membandingkan (`diff`) dan menguji
> sintaks. Simpan salinan berkas lama sebelum perubahan.

| Komponen | Berkas repo → lokasi server | Validasi sebelum reload | Reload |
|---|---|---|---|
| BIND9 | `configs/dns/*` → `/etc/bind/` | `sudo named-checkconf && sudo named-checkzone kevin16178.local /etc/bind/db.kevin16178.local` | `sudo systemctl reload named` |
| Apache | `configs/web/apache2/ports.conf` → `/etc/apache2/ports.conf`; `sites-available/*.conf` → `/etc/apache2/sites-available/` | `sudo apache2ctl configtest` | `sudo systemctl reload apache2` |
| Aplikasi web | `configs/web/app/index.php` → `/var/www/kevin16178.local/index.php`; `admin.php` → `/var/www/admin.kevin16178.local/admin.php`; `config.php.example` → `/var/www/kevin16178.local/config.php` (isi password asli) | `php -l file.php` | tidak perlu (PHP dibaca per request) |
| Izin berkas aplikasi | — | `sudo chown root:www-data /var/www/kevin16178.local/config.php && sudo chmod 640 /var/www/kevin16178.local/config.php` | — |
| MariaDB | `configs/database/50-server.cnf` → `/etc/mysql/mariadb.conf.d/50-server.cnf` | `sudo mariadbd --help --verbose >/dev/null` (atau cek log) | `sudo systemctl restart mariadb` |
| FTP | `configs/ftp/vsftpd.conf` → `/etc/vsftpd.conf` | `sudo vsftpd -olisten=NO -orun_as_launcher=NO` tidak praktis; cek manual | `sudo systemctl restart vsftpd` |
| Postfix | `configs/mail/postfix/main.cf` → `/etc/postfix/main.cf` | `sudo postfix check` | `sudo systemctl reload postfix` |
| Dovecot | `configs/mail/dovecot/*` → `/etc/dovecot/conf.d/` (dan `dovecot.conf`) | `sudo doveconf -n >/dev/null` | `sudo systemctl restart dovecot` |
| Roundcube | `configs/mail/roundcube/config.inc.php` → `/etc/roundcube/config.inc.php`; `debian-db.php.example` → `/etc/roundcube/debian-db.php` (isi password asli) | `php -l /etc/roundcube/config.inc.php` | tidak perlu |
| UFW | `configs/firewall/*` → `/etc/ufw/`, `/etc/default/ufw` | `sudo ufw status verbose` | `sudo ufw reload` |
| Fail2ban | `configs/fail2ban/jail.local`, `jail.d/defaults-debian.conf` → `/etc/fail2ban/` | `sudo fail2ban-client -t` | `sudo systemctl restart fail2ban` |
| SSH | `configs/ssh/sshd_config` → `/etc/ssh/sshd_config`; `sshd_config.d/50-cloud-init.conf` → `/etc/ssh/sshd_config.d/` | `sudo sshd -t` | `sudo systemctl reload ssh` (jaga sesi SSH aktif saat menguji) |
| Backup | `scripts/backup-db.sh` → `/usr/local/bin/`; `db-backup-kevin16178.cron` → `/etc/cron.d/db-backup-kevin16178`; `capstone-backup.cnf.example` → `/etc/mysql/capstone-backup.cnf` (isi password) | `bash -n /usr/local/bin/backup-db.sh` | cron membaca otomatis |

Contoh alur aman untuk mengubah satu berkas (Apache):

```bash
sudo cp /etc/apache2/sites-available/admin.kevin16178.local.conf{,.bak-$(date +%F)}
sudo cp configs/web/apache2/sites-available/admin.kevin16178.local.conf \
  /etc/apache2/sites-available/admin.kevin16178.local.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

---

## 7. Prosedur hardening & pemeliharaan

### 7.1 UFW (firewall)

- Default: `deny incoming`, `allow outgoing`, `deny routed`.
- Allow hanya port layanan: `22/tcp`, `53`, `80/tcp`, `21/tcp`,
  `40000:40100/tcp`, `25/tcp`, `143/tcp` (IPv4 & IPv6).
- Menambah aturan baru (contoh bila suatu saat HTTPS diaktifkan):
  `sudo ufw allow 443/tcp && sudo ufw status numbered`.
- Menghapus aturan: `sudo ufw delete <nomor>` (cek `ufw status numbered`).
- Uji dari host: port 22/80/143 terbuka; port 993 & 3306 tertutup/diblokir
  (tercatat di `docs/evidence/02-ufw-host.txt`).

### 7.2 Fail2ban

- Jail: `sshd` (backend systemd journal) dan `vsftpd` (`/var/log/vsftpd.log`),
  `bantime=10m`, `findtime=10m`, `maxretry=5`, `banaction=nftables`;
  `ignoreip = 127.0.0.1/8 192.168.61.1` (host admin dikecualikan).
- Melihat status & log: `sudo fail2ban-client status sshd`,
  `sudo fail2ban-client status vsftpd`, `sudo tail -f /var/log/fail2ban.log`.
- Unban manual: `sudo fail2ban-client set sshd unbanip <IP>`.
- Uji tanpa mengunci host: ban/unban IP dokumentasi `203.0.113.50` seperti pada
  bagian 3.8; tabel nftables dapat diperiksa dengan `sudo nft list table inet f2b-table`.

### 7.3 SSH key-only

- Konfigurasi aktif: `PasswordAuthentication no`, `PubkeyAuthentication yes`,
  `PermitRootLogin no`, `KbdInteractiveAuthentication no`, `UsePAM yes`.
- Menambah kunci baru: tambahkan baris public key ke
  `/home/kevin/.ssh/authorized_keys` (mode `600`), uji login dari sesi terminal
  baru sebelum menutup sesi lama.
- Bila mengubah `sshd_config`: selalu `sudo sshd -t` sebelum reload dan jangan
  menutup sesi SSH yang masih aktif sampai login baru terbukti berhasil.

### 7.4 Izin berkas & rahasia

- `/var/www/kevin16178.local/config.php` → `640 root:www-data` (dibaca Apache,
  tidak dapat ditulis/dibaca user lain).
- `/etc/roundcube/config.inc.php` & `/etc/roundcube/debian-db.php` → hanya root/www-data.
- `/etc/mysql/capstone-backup.cnf` → `600 root:root`.
- `/home/kevin/backup` → `750 root:root`; berkas backup `640 root:root`.
- Jangan pernah menaruh password/private key di repo; gunakan `*.example`.

---

## 8. Troubleshooting

| Gejala | Pemeriksaan | Solusi |
|---|---|---|
| Host tidak dapat resolve `*.kevin16178.local` | `Get-DnsClientServerAddress -InterfaceAlias "Ethernet 2" -AddressFamily IPv4`; `systemctl status named` di VM | Pastikan DNS adapter Host-Only = `192.168.61.78`, VM hidup, lalu `ipconfig /flushdns` |
| HTTP 403/500 pada Panel Admin setelah hardening | `sudo -u www-data cat /var/www/kevin16178.local/config.php >/dev/null` | Pastikan `config.php` dimiliki `root:www-data` mode `640` (grup `www-data` harus bisa membaca) |
| SSH menolak password | indeed by design | Gunakan private key: `ssh -i ~/.ssh/id_ed25519 kevin@kevin16178.local`; jangan aktifkan kembali password |
| Port 993/995/110 tidak bisa diakses dari host | `sudo ss -ltn` (Dovecot listen) vs `sudo ufw status` | Memang tidak diizinkan UFW; webmail memakai IMAP `localhost:143`; buka hanya bila diperlukan |
| Login webmail dengan email lengkap gagal | `sudo doveconf -n \| grep auth_username_format` | Harus `auth_username_format = %{user\|username\|lower}` di `/etc/dovecot/conf.d/10-auth.conf`; restart dovecot |
| Backup gagal / log kosong | `sudo tail -n 30 /var/log/db-backup.log`; `sudo ls -l /etc/mysql/capstone-backup.cnf`; `systemctl is-active cron` | Pastikan cnf `600 root`, kredensial DB valid, cron aktif, skrip executable; jalankan manual `sudo /usr/local/bin/backup-db.sh` |
| Cron backup tidak berjalan otomatis | `systemctl status cron`; `grep CRON /var/log/syslog \| tail`; cek format `/etc/cron.d/db-backup-kevin16178` (newline akhir, user `root`) | Perbaiki berkas cron, uji dengan jadwal tiap menit sementara, lalu kembalikan 02:00 |
| Restore gagal impor | `sudo head -n 10 /home/kevin/backup/latest.sql`; cek ruang disk `df -h`; jalankan sebagai root (`sudo bash -c 'mysql ... < ...'`) | Pastikan target DB ada & kosong, berkas backup valid, dan dijalankan root karena berkas backup mode 640 |
| Fail2ban tidak mem-ban percobaan dari host | `sudo fail2ban-client get sshd ignoreip` | IP host `192.168.61.1` sengaja di-ignore; uji dengan IP dokumentasi `203.0.113.50` |
| Roundcube Inbox belum memperlihatkan pesan baru | Refresh halaman Inbox / login ulang | Tampilan sempat tertunda; pengiriman sudah tercatat `status=sent` di `/var/log/mail.log` |

---

## 9. Checklist pasca-restore / pasca-reboot

- [ ] `named`, `apache2`, `mariadb`, `vsftpd`, `postfix`, `dovecot`, `fail2ban`, `ufw`, `ssh`, `cron` semuanya `active`
- [ ] `nslookup admin.kevin16178.local` & `mail.kevin16178.local` → `192.168.61.78`
- [ ] `http://kevin16178.local/`, `admin.kevin16178.local/admin.php`, `mail.kevin16178.local/` → HTTP 200
- [ ] `db_kevin16178.bukutamu` berisi 6 baris; login Panel Admin menampilkan data
- [ ] FTP listing/download/upload berhasil; akses anonim & keluar chroot ditolak
- [ ] Login webmail dengan email lengkap berhasil; kirim/balas email internal berhasil
- [ ] `sudo ufw status numbered` sesuai daftar port yang diizinkan
- [ ] `sudo fail2ban-client status` → jail `sshd`, `vsftpd` aktif
- [ ] Login SSH key berhasil; login password/root ditolak
- [ ] `sudo /usr/local/bin/backup-db.sh` menghasilkan berkas baru di `/home/kevin/backup/`
- [ ] Uji restore ke `db_kevin16178_restore` menghasilkan jumlah baris & checksum sama, lalu drop database sementara
- [ ] `sudo git -C <repo> status` bersih; tidak ada kredensial asli di repo
