# 💬 WA Bot — WhatsApp Chatbot Dashboard

Bot WhatsApp rule-based dengan dashboard PHP yang mudah dikelola.

## Stack
- **Bot Engine**: Node.js + `whatsapp-web.js`
- **Database**: SQLite3 via `sql.js`
- **Dashboard**: PHP 7.4 + HTML/CSS/JS vanilla
- **Internal API**: Express.js (Node.js) ↔ PHP via cURL

---

## 🚀 Instalasi

### 1. Clone & install dependencies

```bash
npm install
```

### 2. Konfigurasi environment

```bash
cp .env.example .env
```

Lalu edit `.env` sesuai kebutuhan:

```env
# URL internal bot API (jangan diubah kecuali ada konflik port)
BOT_API_URL=http://0.0.0.0:3001

# Port yang digunakan bot API Node.js (default: 3001)
BOT_API_PORT=3001

# API key antara PHP dashboard dan bot — WAJIB diganti di production
BOT_API_KEY=changeme-secret-key

# Password login dashboard — WAJIB diganti di production
# Default: admin123
DASHBOARD_PASSWORD=admin123

# (Opsional) Path Chromium jika Puppeteer tidak bisa auto-detect
# PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium-browser
```

> ⚠️ **Penting:** Selalu ganti `BOT_API_KEY` dan `DASHBOARD_PASSWORD` sebelum deploy ke server publik.

### 3. Jalankan bot & dashboard (cara mudah)

Gunakan start script yang sudah disediakan:

```bash
chmod +x start.sh
bash start.sh
```

Script akan otomatis:
- Mengecek dependensi (`node`, `npm`, `php`)
- Menjalankan `npm install` jika `node_modules` belum ada
- Menjalankan bot Node.js (port `BOT_API_PORT`, default `3001`)
- Menjalankan PHP dashboard (port `8080`)
- Menyimpan log ke folder `logs/`
- Berhenti bersama saat `Ctrl+C`

### 4. Atau jalankan manual

```bash
# Terminal 1 — Bot Node.js
npm start
# atau untuk development (auto-restart):
npm run dev

# Terminal 2 — PHP dashboard
php -S localhost:8080 -t web/
```

Bot akan otomatis membuat database SQLite dan mengisi data sample saat pertama kali dijalankan.

### 5. Login dashboard

1. Buka browser ke `http://localhost:8080`
2. Login dengan password dari `.env`
   - **Default:** `admin123`
   - Ubah via variabel `DASHBOARD_PASSWORD` di `.env`
3. Scan QR code dengan WhatsApp di ponsel Anda

---

## 📁 Struktur Project

```
wa-chatbot/
├── bot/
│   ├── index.js          # Main bot engine (whatsapp-web.js)
│   ├── api.js            # REST API untuk dashboard
│   └── database.js       # SQLite helper functions
├── database/
│   ├── schema.sql        # Database schema + sample data
│   └── chatbot.db        # Database (auto-generated)
├── web/                  # PHP Dashboard
│   ├── config.php        # Konfigurasi PHP + API helper
│   ├── index.php         # Dashboard utama + stats
│   ├── keywords.php      # Kelola keyword auto-reply
│   ├── menus.php         # Kelola menu interaktif
│   ├── logs.php          # Log semua pesan
│   ├── settings.php      # Pengaturan bot
│   ├── login.php         # Halaman login
│   ├── logout.php        # Logout
│   ├── debug.php         # Diagnostik koneksi (hapus setelah setup)
│   ├── api/
│   │   └── proxy.php     # Proxy PHP → Node.js API
│   ├── partials/
│   │   ├── sidebar.php
│   │   └── topbar.php
│   └── assets/
│       ├── css/style.css
│       └── js/app.js
├── logs/                 # Log output (auto-generated oleh start.sh)
│   ├── bot.log
│   └── php.log
├── uploads/              # Gambar yang diupload (auto-generated)
├── .env                  # Konfigurasi environment (buat dari .env.example)
├── .env.example          # Template environment
├── start.sh              # Script untuk menjalankan semua service
├── package.json
└── README.md
```

---

## ⚙️ Cara Kerja Bot

### Alur pemrosesan pesan:

```
Pesan masuk
    │
    ├─ Kata trigger menu? (default: "menu")
    │   └─ Tampilkan menu utama
    │
    ├─ User sedang di sesi menu?
    │   └─ Proses pilihan angka
    │
    ├─ Cocok dengan keyword?
    │   └─ Kirim balasan keyword
    │
    ├─ Angka di root level?
    │   └─ Proses pilihan menu
    │
    └─ Fallback message
```

### Tipe pencocokan keyword:
- **Partial**: pesan mengandung kata kunci (case-insensitive)
- **Exact**: pesan persis sama dengan kata kunci

### Menu:
- Angka `0` selalu berarti "Kembali" atau "Selesai"
- Menu tanpa balasan = memiliki sub-menu
- Sesi menu timeout sesuai pengaturan (default 30 menit)

---

## 🔒 Keamanan

- Ganti `BOT_API_KEY` dan `DASHBOARD_PASSWORD` di `.env` sebelum deploy
- Pastikan port `BOT_API_PORT` (default `3001`) **tidak** dapat diakses publik — hanya untuk komunikasi internal PHP ↔ Node
- Hanya expose port `80`/`443` (web dashboard PHP) ke publik
- Hapus `web/debug.php` setelah setup selesai dan koneksi terkonfirmasi

---

## 🐛 Troubleshooting

**Bot tidak mau connect:**
```bash
# Hapus sesi lama dan scan ulang
rm -rf .wwebjs_auth/
bash start.sh
```

**Dashboard tidak bisa connect ke bot:**
- Pastikan Node.js berjalan (`bash start.sh` atau `npm start`)
- Buka `http://localhost:8080/debug.php` untuk diagnostik lengkap
- Cek `BOT_API_URL` dan `BOT_API_PORT` di `.env` sesuai dengan yang berjalan
- Cek port `3001` tidak diblokir firewall

**Error Puppeteer di Linux:**
```bash
sudo apt-get install -y chromium-browser
```
Lalu tambahkan ke `.env`:
```env
PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium-browser
```

**Port sudah dipakai:**
```bash
# Cek proses yang memakai port 3001 atau 8080
ss -tlnp | grep -E '3001|8080'

# Atau lihat PID dari run sebelumnya
cat .bot.pid
cat .php.pid
```
