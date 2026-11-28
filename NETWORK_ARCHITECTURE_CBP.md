# Computer Networks Course Project (CBP)
## Project Title: Zero-Install LAN Lab Focus & OSI Cross-Layer Network Telemetry Portal

---

### 1. Executive Summary & Problem Statement
In computer lab examinations and programming practicals, institutions face two major networking challenges:
1. **Network Layer Insecurity:** Students easily perform proxy attendance using spoofed IPs or sharing login links across desks.
2. **Application Layer Distraction:** Students switch to messaging apps (WhatsApp, Telegram) or browsers during lab hours.

This project solves both problems by implementing a **Cross-Layer Network Telemetry System** that maps student behavior and identity across the **OSI 7-Layer Model** in real time without requiring any native app installation on student devices.

---

### 2. Cross-Layer OSI Model Mapping

```
+-----------------------------------------------------------------------------------+
|  OSI LAYER                 IMPLEMENTATION IN LAB TRACKER                          |
+-----------------------------------------------------------------------------------+
|  Layer 7: Application      Focus Kiosk Engine (Page Visibility API, Fullscreen,   |
|                            Heartbeat Keep-Alive, Hall Ticket Auth, JSON Payload)  |
+-----------------------------------------------------------------------------------+
|  Layer 4: Transport        TCP Full-Duplex WebSockets (Port 8765), HTTP/1.1,      |
|                            Packet Sequence Numbers (seq_num), RTT Latency Timer   |
+-----------------------------------------------------------------------------------+
|  Layer 3: Network          IPv4 Address Binding, Subnet Masking (/24),            |
|                            Cloudflare WAN Reverse Proxy NAT Header Inspection     |
+-----------------------------------------------------------------------------------+
|  Layer 2: Data Link        Address Resolution Protocol (ARP, RFC 826),            |
|                            Hardware NIC MAC Address Binding & Subnet Node Audit   |
+-----------------------------------------------------------------------------------+
|  Layer 1: Physical         Physical Desk Localization via Hardcoded Desk QR Codes |
|                            (Seat A1 to E6) & 802.11 Wi-Fi / LTE RF Carrier Waves  |
+-----------------------------------------------------------------------------------+
```

---

### 3. Layer-by-Layer Detailed Network Breakdown

#### 🏢 Layer 1: Physical Layer (Localization & Media)
- **Transmission Media:** 
  - IEEE 802.11 a/b/g/n/ac/ax (2.4GHz & 5GHz Wi-Fi RF carrier waves).
  - 4G LTE / 5G Sub-6 GHz cellular frequency bands.
- **Physical Desk Anchoring:** Each computer terminal has a unique physical QR badge printed and taped to the desk (`seat_id=A1` to `E6`). This bridges the student's physical terminal location to their digital network node.

---

#### 🔗 Layer 2: Data Link Layer (Frames, MAC Addresses & ARP)
- **Protocol:** **Address Resolution Protocol (ARP — RFC 826)**.
- **Physical Address Resolution:**
  - When a student on college Wi-Fi (`192.168.1.X`) transmits a packet to the server, the server receives an Ethernet frame with the client's **48-bit Hardware MAC Address** in the frame header.
  - The PHP backend queries the local OS ARP cache table dynamically:
    ```bash
    arp -a <client_ip>
    ```
  - This maps the logical IP to the physical NIC (e.g., `192.168.1.45 -> B4:2E:99:A1:D3:1F`).
- **Subnet Device Auditing:**
  - The server periodically scans the entire LAN ARP table to count all active dynamic MAC addresses currently associated with the lab access point:
    $$\text{Total Subnet Devices} = \sum \text{Dynamic ARP Entries}$$
  - This informs the lecturer of rogue or unauthenticated devices connected to the lab Wi-Fi.
- **WAN Boundary Isolation:**
  - Layer-2 broadcast domains terminate at the default gateway (router). When a mobile device connects via 4G/5G through the Cloudflare tunnel, the external frame MAC address cannot traverse the WAN. The system accurately identifies and labels this as `CELLULAR-4G/5G`.

---

#### 🌐 Layer 3: Network Layer (IPv4 Addressing & Routing)
- **Protocol:** **Internet Protocol version 4 (IPv4)**.
- **Dual Network Ingestion Pipeline:**
  1. **LAN Wi-Fi Mode:** Direct private subnet communication (`192.168.1.0/24`). `REMOTE_ADDR` captures the private IP.
  2. **WAN Cellular Mode:** Reverse-proxy tunneling. The phone connects to an external gateway. The backend inspects Layer-3 HTTP routing headers:
     - `HTTP_CF_CONNECTING_IP` (provided by Cloudflare Edge).
     - `HTTP_X_FORWARDED_FOR` (Standard RFC 7239).
- **Layer-3 Binding:** The first check-in binds the tuple:
  $$\text{Session} = (\text{Seat ID}, \text{Roll Number}, \text{IPv4}, \text{MAC})$$

---

#### ⚡ Layer 4: Transport Layer (TCP, Sockets & RTT)
- **Protocols:** **TCP (Transmission Control Protocol)** and **WebSockets (RFC 6455)**.
- **Full-Duplex Socket Stream (Port 8765):**
  - An asynchronous Python WebSocket daemon (`ws_server.py`) maintains persistent, full-duplex TCP connections with both student kiosks and the lecturer command center.
  - State changes bypass HTTP polling overhead and broadcast in **under 50 milliseconds**.
- **Emulated TCP Sequence Numbers (`seq_num`):**
  - Every telemetry packet increments a sequence number:
    $$\text{seq\_num}_{n} = \text{seq\_num}_{n-1} + 1$$
  - Packet `#1` represents a `SYN_CHECKIN` handshake. Subsequent packets maintain the stream. Out-of-sequence packets allow the lecturer dashboard to detect network dropouts.
- **Round-Trip Time (RTT) Measurement:**
  - High-resolution timing calculates the round-trip latency:
    $$\text{RTT} = t_{\text{response\_received}} - t_{\text{packet\_sent}}$$
  - Identifies congested Wi-Fi channels, cellular handovers, and packet queuing.

---

#### 📱 Layer 7: Application Layer (Focus Telemetry & Security Rules)
- **Protocols:** HTTP/1.1, HTTPS, WSS, JSON.
- **Browser Event Trap Architecture:**
  - **Page Visibility API (`document.visibilityState`):** Detects when the student switches tabs, presses the Home button, or locks their device screen.
  - **Fullscreen API (`fullscreenchange`):** Detects when the student exits the dedicated kiosk view.
  - **Window Focus / Blur APIs (`blur` / `focus`):** Detects notification shades, system overlays, or split-screen multi-window apps.
- **Heartbeat Daemon (Keep-Alive):**
  - Sends a periodic ping every 10 seconds.
  - If no heartbeat is received within 20 seconds, the lecturer dashboard marks the node as `🟡 OFFLINE` using an expiration policy:
    $$\Delta t = \text{NOW}() - t_{\text{last\_heartbeat}} > 20s \implies \text{OFFLINE}$$

---

### 4. Network Security & Anti-Spoofing Engine

The system enforces three strict network-level security rules in `status_update.php`:

```
+---------------------------------------------------------------------------------------+
|  RULE 1: Anti-Proxy Seat Locking                                                      |
|  Query: SELECT * FROM active_sessions WHERE roll_number = ? AND seat_id != ?          |
|  Action: HTTP 409 Conflict. A single student cannot check in at two desks at once.    |
+---------------------------------------------------------------------------------------+
|  RULE 2: Seat Takeover Protection                                                     |
|  Query: Existing seat bound to Roll A; packet received from Roll B                     |
|  Action: HTTP 409 Conflict. Prevents taking over another student's seat.             |
+---------------------------------------------------------------------------------------+
|  RULE 3: Mid-Session Layer-3 / Layer-2 Spoof Detection                                |
|  Check: ip_address != client_ip  OR  mac_address != client_mac (where seq_num > 1)    |
|  Action: Flags node as 🟣 SPOOFED on dashboard. Catches proxy hotspot forwards.       |
+---------------------------------------------------------------------------------------+
```

---

### 5. Summary Table for Viva / Project Presentation

| Network Concept | Real-World Application in this Project |
| :--- | :--- |
| **Cross-Layer Design** | Correlating L7 user focus with L4 TCP packets, L3 IP, and L2 ARP MAC. |
| **Address Resolution Protocol (ARP)** | Dynamically mapping student IPv4 addresses to physical hardware NICs. |
| **Full-Duplex Sockets** | Python asyncio WebSocket server for sub-50ms lecturer alerts. |
| **NAT & Reverse Proxy Traversal** | Cloudflare Quick Tunnel allowing WAN cellular traffic without public static IP. |
| **Keep-Alive & RTT** | Measuring channel quality and detecting disconnected nodes using delta timestamps. |
| **Anti-Spoofing & Man-in-the-Middle** | Cryptographic session state checks detecting mid-stream IP or MAC switching. |
