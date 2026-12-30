# WhatsApp otomatis ke wali murid

Wali kelas membuka **Absensi** (mode wali kelas), menyimpan absen harian, lalu menekan **Kirim WA otomatis ke N wali murid**.
Pesan untuk siswa yang Izin/Sakit/Alpa dikirim dari **nomor WA sekolah**, tanpa wali kelas membuka WhatsApp sendiri.

- Pesan masuk antrean dan dikirim penjadwal **4 pesan per menit dengan jeda acak 8–14 detik**, supaya nomor sekolah tidak dianggap spam.
  Satu kelas (maks. ±36 siswa) selesai dalam beberapa menit.
- Tiap siswa dikirimi **sekali per tanggal**. Tombol yang ditekan lagi tidak mengirim dobel, kecuali status siswa berubah (mis. A → I).
- Status per siswa terlihat di halaman Absensi: ⏳ antre · ✓ WA terkirim · ✗ gagal (arahkan kursor untuk alasannya).
  Gagal dicoba ulang otomatis sampai 3 kali.
- Siswa tanpa No. HP orang tua dilewati. Tombol **Manual** (wa.me) tetap ada sebagai cadangan.
- Bila `WA_GATEWAY_URL` kosong, fitur otomatis tersembunyi dan hanya tombol manual yang tampil.

## 1. Pasang gateway (sekali)

Gateway yang dipakai: **GOWA** (`aldinokemal/go-whatsapp-web-multidevice`), gratis, berjalan di VM sekolah.
Pasang di VM yang selalu menyala (mis. VM Jurnal 192.168.10.22, atau VM terpisah). Contoh dengan Docker:

```bash
sudo apt install -y docker.io docker-compose-v2
sudo mkdir -p /opt/wa && cd /opt/wa
sudo tee docker-compose.yml >/dev/null <<'YML'
services:
  whatsapp:
    image: aldinokemal2104/go-whatsapp-web-multidevice
    container_name: whatsapp
    restart: always
    ports:
      - "3000:3000"
    volumes:
      - whatsapp:/app/storages
    environment:
      - APP_BASIC_AUTH=jurnal:GANTI_SANDI_PANJANG
      - APP_PORT=3000
      - APP_OS=Jurnal SMK
volumes:
  whatsapp:
YML
sudo docker compose up -d
```

Lalu buka `http://IP-VM:3000` dari jaringan sekolah, masuk dengan `jurnal` / sandi di atas, pilih **Login**, dan scan QR dengan
WhatsApp di HP nomor sekolah (**Perangkat tertaut → Tautkan perangkat**). HP itu harus tetap punya internet sesekali.

**Jangan** buka port 3000 ke internet (jangan dibuat proxy host di NPMplus). Cukup bisa dijangkau dari VM Jurnal.

## 2. Isi `.env` Jurnal

```
WA_GATEWAY_URL=http://192.168.10.22:3000
WA_GATEWAY_USER=jurnal
WA_GATEWAY_PASS=GANTI_SANDI_PANJANG
# opsional: WA_PER_MENIT=4  WA_JEDA_MIN=8  WA_JEDA_MAKS=14
```

```bash
sudo -u www-data php artisan config:clear
sudo -u www-data php artisan wa:tes 08xxxxxxxxxx   # kirim pesan uji ke nomor sendiri
```

Penjadwal (`schedule:run` tiap menit, sudah dipasang oleh install.sh) yang mengirim antrean.

## Agar nomor aman

- Pakai **nomor khusus sekolah**, bukan nomor pribadi. Nomor yang sudah lama aktif lebih aman daripada nomor baru.
- Simpan nomor sekolah di kontak wali murid (umumkan di grup kelas) supaya pesan tidak dilaporkan sebagai spam.
- Jangan menaikkan `WA_PER_MENIT` banyak-banyak. Gateway ini tidak resmi dari WhatsApp; risiko pemblokiran selalu ada
  walaupun kecil untuk puluhan pesan per hari. Bila nomor terblokir, tombol **Manual** tetap bisa dipakai.
