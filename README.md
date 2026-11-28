# Zero-Install LAN Lab Focus & OSI Cross-Layer Network Telemetry Portal

A cross-layer network telemetry and lab attendance system designed for Computer Networks Course-Based Project (CBP). The portal correlates physical computer desks with OSI 7-layer telemetry in real time without requiring native app installation on student mobile devices.

---

## 🚀 Features

- **Universal Single QR Code per Desk:** Works seamlessly on both college Wi-Fi (LAN) and mobile data (4G/5G).
- **Cross-Layer OSI Telemetry:**
  - **Layer 7 (Application):** Page Visibility API, Fullscreen Kiosk Mode, Focus Traps (WhatsApp, Instagram, camera, split-screen detection), Heartbeat keep-alive.
  - **Layer 4 (Transport):** Full-duplex WebSocket stream (Port 8765) for sub-50ms live updates, TCP packet sequence numbering, RTT latency monitoring.
  - **Layer 3 (Network):** IPv4 address binding, subnet device inspection, Cloudflare reverse-proxy header inspection.
  - **Layer 2 (Data Link):** Dynamic ARP table inspection (`arp -a`) mapping client IP to physical NIC MAC address, active subnet device auditing.
  - **Layer 1 (Physical):** Physical desk localization via serialized QR badges (Seat A1 to E6).
- **Anti-Proxy & Anti-Spoofing Engine:**
  - Prevents dual-login across multiple desks with the same hall ticket (`HTTP 409 Conflict`).
  - Protects against seat hijacking.
  - Detects mid-session IP or MAC address mismatch (`SPOOF_ALERT`).
- **One-Tap Focus Recovery:** Interactive kiosk resume button and grace-period protection against false mobile OS window animation triggers.
- **Lecturer Command Center:** Real-time visual seating grid (`🟢 FOCUSED`, `🔴 NOT FOCUSED`, `🟡 OFFLINE`, `🟣 SPOOFED`), OSI Node Inspector, student registry, and PDF/CSV report exports.

---

## 🛠️ Architecture & Tech Stack

- **Frontend:** React, HTML5 Fullscreen & Page Visibility APIs, WebSockets, Tailwind CSS styling
- **Backend:** PHP 8.3 REST API (`status_update.php`, `live_dashboard.php`, `manage_students.php`, `export_report.php`)
- **Transport / Sockets:** Python Asyncio WebSocket relay (`ws_server.py`)
- **Database:** MySQL / MariaDB (`active_sessions`, `students`, `network_logs`)
- **WAN Gateway:** Cloudflare Quick Tunnel (`cloudflared`)

---

## 📋 Getting Started

### 1. Database Setup
Import `database.sql` into MySQL:
```bash
mysql -u root -p < database.sql
```

### 2. Start Services
Start the PHP server:
```bash
php -S 0.0.0.0:8080 -t C:\xampp\htdocs
```

Start the WebSocket relay server:
```bash
python ws_server.py
```

(Optional for mobile WAN access) Start Cloudflare Tunnel:
```bash
cloudflared.exe tunnel --url http://localhost:8080
```

### 3. Generate Desk QR Codes
```bash
python generate_qr.py
```

### 4. Access the Dashboards
- **Lecturer Command Center:** `http://localhost:8080/lab_tracker/dashboard.html`
- **Printable Desk QR Badges:** `http://localhost:8080/lab_tracker/print_qrcodes.html`
- **Student Kiosk:** `http://<LAN_IP>:8080/lab_tracker/student.php?seat_id=A1`

---

## 📄 License
MIT License
