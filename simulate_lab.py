"""
╔══════════════════════════════════════════════════════════════════════════════╗
║  simulate_lab.py  —  Multi-Node LAN Traffic Simulator                        ║
║  Project: Zero-Install Lab Focus & OSI Network Telemetry Portal              ║
║                                                                              ║
║  Simulates 25+ virtual student nodes on the lab LAN with:                    ║
║    • Realistic TCP RTT jitter (gaussian distribution, 5-120 ms)              ║
║    • Probabilistic packet loss (2 % baseline, spikes to 15 %)                ║
║    • Randomised distraction events (visibilitychange / blur)                 ║
║    • Layer-2 MAC Spoof attacks on selected seats                             ║
║    • Layer-3 IP hijack attacks on selected seats                             ║
║    • Gradual offline / heartbeat-timeout scenarios                           ║
║                                                                              ║
║  HOW TO RUN:                                                                 ║
║    1. Make sure ws_server.py is running: python ws_server.py                 ║
║    2. Make sure XAMPP Apache + MySQL are running.                            ║
║    3. In a NEW terminal: python simulate_lab.py                              ║
║    4. Open the lecturer dashboard to watch the live demo.                    ║
╚══════════════════════════════════════════════════════════════════════════════╝
"""

import asyncio
import json
import random
import time
import socket
import sys
import websockets
import urllib.request
import urllib.error

# Ensure UTF-8 output on Windows terminals
if sys.platform == "win32" and hasattr(sys.stdout, "reconfigure"):
    try:
        sys.stdout.reconfigure(encoding="utf-8")
    except Exception:
        pass

# ─────────────────────────────────────────────────────────────────────────────
# CONFIGURATION  —  Edit these to match your XAMPP setup
# ─────────────────────────────────────────────────────────────────────────────

def get_lan_ip() -> str:
    """Auto-detect LAN IP (same UDP trick used in generate_qr.py)."""
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        s.connect(("8.8.8.8", 80))
        return s.getsockname()[0]
    except Exception:
        return "127.0.0.1"
    finally:
        s.close()

LAN_IP          = get_lan_ip()

def detect_api_base(ip: str) -> str:
    for base in [f"http://{ip}:8080/lab_tracker", f"http://127.0.0.1:8080/lab_tracker", f"http://{ip}/lab_tracker"]:
        try:
            req = urllib.request.Request(f"{base}/live_dashboard.php")
            with urllib.request.urlopen(req, timeout=1) as resp:
                if resp.status == 200:
                    return base
        except Exception:
            pass
    return f"http://{ip}:8080/lab_tracker"

XAMPP_API_BASE  = detect_api_base(LAN_IP)
WS_URL          = f"ws://{LAN_IP}:8765"             # Python WebSocket relay
HEARTBEAT_SECS  = 10          # mirrors student.php heartbeat interval
DEMO_DURATION   = 300         # total simulation runtime in seconds (5 min)
NODE_COUNT      = 25          # how many seats to simulate (max 30)

# ─────────────────────────────────────────────────────────────────────────────
# PROBABILITY KNOBS  —  Tune for your demo scenario
# ─────────────────────────────────────────────────────────────────────────────
P_DISTRACTION   = 0.12   # probability a node goes distracted per heartbeat cycle
P_RECOVERY      = 0.60   # probability a distracted node recovers on next cycle
P_PACKET_LOSS   = 0.02   # baseline packet-drop probability (2 %)
P_LOSS_SPIKE    = 0.15   # packet-drop probability during congestion spike
P_CONGESTION    = 0.05   # probability of a congestion spike on any heartbeat
P_OFFLINE_START = 0.03   # probability a focused node suddenly goes silent
P_SPOOF_TRIGGER = 0.015  # probability of a MAC/IP spoof attack per cycle
OFFLINE_MAX_SECS = 45    # how long a node stays silent before recovering

# ─────────────────────────────────────────────────────────────────────────────
# SYNTHETIC STUDENT ROSTER  (30 seats x roll numbers)
# ─────────────────────────────────────────────────────────────────────────────
STUDENT_ROSTER = [
    ("21X01A0501", "Aarav Sharma"),
    ("21X01A0502", "Diya Patel"),
    ("21X01A0503", "Rohan Verma"),
    ("21X01A0504", "Sneha Reddy"),
    ("21X01A0505", "Vikram Nair"),
    ("21X01A0506", "Ananya Iyer"),
    ("21X01A0507", "Karthik Raj"),
    ("21X01A0508", "Priya Menon"),
    ("21X01A0509", "Arjun Bose"),
    ("21X01A0510", "Kavya Krishnan"),
    ("21X01A0511", "Rahul Gupta"),
    ("21X01A0512", "Meera Nambiar"),
    ("21X01A0513", "Siddharth Joshi"),
    ("21X01A0514", "Lakshmi Pillai"),
    ("21X01A0515", "Aditya Singh"),
    ("21X01A0516", "Pooja Sharma"),
    ("21X01A0517", "Nikhil Das"),
    ("21X01A0518", "Divya Rao"),
    ("21X01A0519", "Suresh Kumar"),
    ("21X01A0520", "Ritu Agarwal"),
    ("21X01A0521", "Vivek Tiwari"),
    ("21X01A0522", "Nandini Patil"),
    ("21X01A0523", "Harish Yadav"),
    ("21X01A0524", "Shreya Sinha"),
    ("21X01A0525", "Manish Chopra"),
    ("21X01A0526", "Anjali Seth"),
    ("21X01A0527", "Deepak Verma"),
    ("21X01A0528", "Smitha Nair"),
    ("21X01A0529", "Rajesh Kumar"),
    ("21X01A0530", "Tanvi Mehta"),
]

# All 30 seat IDs in row-major order (A1...E6)
ALL_SEATS = [f"{r}{c}" for r in "ABCDE" for c in range(1, 7)]

# ─────────────────────────────────────────────────────────────────────────────
# ANSI COLOUR CONSTANTS
# ─────────────────────────────────────────────────────────────────────────────
GREEN  = "\033[92m"
RED    = "\033[91m"
YELLOW = "\033[93m"
PURPLE = "\033[95m"
CYAN   = "\033[96m"
GREY   = "\033[90m"
BOLD   = "\033[1m"
RESET  = "\033[0m"

# ─────────────────────────────────────────────────────────────────────────────
# UTILITY HELPERS
# ─────────────────────────────────────────────────────────────────────────────

def random_mac() -> str:
    """Generate a plausible-looking randomised MAC address."""
    octets = [random.randint(0, 255) for _ in range(6)]
    octets[0] &= 0xFE   # clear multicast bit
    octets[0] |= 0x02   # set locally-administered bit (spoofed indicator)
    return ":".join(f"{b:02X}" for b in octets)


def random_lan_ip(base_ip: str) -> str:
    """Return a random IP on the same /24 subnet, different from base_ip."""
    prefix = ".".join(base_ip.split(".")[:3])
    while True:
        candidate = f"{prefix}.{random.randint(2, 254)}"
        if candidate != base_ip:
            return candidate


def gaussian_rtt(mean: float = 28.0, sigma: float = 12.0) -> int:
    """Return a realistic LAN RTT value (ms) using a Gaussian distribution."""
    rtt = max(1, int(random.gauss(mean, sigma)))
    return min(rtt, 350)   # cap at 350 ms (simulates worst-case Wi-Fi)


def is_ws_open(ws) -> bool:
    """Return True if WebSocket connection is open across websockets versions."""
    if ws is None:
        return False
    if hasattr(ws, "state"):
        try:
            return ws.state.name == "OPEN"
        except Exception:
            return False
    if hasattr(ws, "closed"):
        return not ws.closed
    return True


def log(tag: str, msg: str, colour: str = RESET) -> None:
    ts = time.strftime("%H:%M:%S")
    print(f"{colour}[{ts}] [{tag:<4}] {msg}{RESET}", flush=True)


# ─────────────────────────────────────────────────────────────────────────────
# HTTP POSTER  (replicates what student.php does via fetch)
# ─────────────────────────────────────────────────────────────────────────────

def http_post_status(payload: dict) -> dict | None:
    """
    POST a JSON payload to status_update.php.
    Returns the parsed JSON response or None on network error / packet loss.
    """
    url = f"{XAMPP_API_BASE}/status_update.php"
    body = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(
        url,
        data=body,
        headers={"Content-Type": "application/json"},
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=5) as resp:
            return json.loads(resp.read().decode("utf-8"))
    except Exception as exc:
        log("HTTP", str(exc)[:80], GREY)
        return None


# ─────────────────────────────────────────────────────────────────────────────
# VIRTUAL NODE — represents one simulated student phone
# ─────────────────────────────────────────────────────────────────────────────

class VirtualNode:
    """
    Simulates a single student mobile node, including:
      - WebSocket connection to ws_server.py (Layer 4 transport)
      - HTTP heartbeat POSTs to status_update.php (Layer 7 application)
      - Distraction, recovery, offline, and spoofing state machines
    """

    def __init__(self, seat_id: str, roll_number: str, name: str):
        self.seat_id     = seat_id
        self.roll_number = roll_number
        self.name        = name

        # Assign a synthetic private IP in the 192.168.1.x range
        self.ip  = f"192.168.1.{random.randint(10, 250)}"
        self.mac = random_mac()

        self.seq_num      = 1
        self.status       = "active"
        self.is_offline   = False
        self.offline_until: float = 0.0
        self.ws           = None
        self.spoofed      = False
        self.spoof_ip     = None
        self.spoof_mac    = None

    # ── WebSocket connection ──────────────────────────────────────────────────
    async def connect_ws(self) -> bool:
        try:
            self.ws = await websockets.connect(WS_URL, open_timeout=5)
            return True
        except Exception as exc:
            log(self.seat_id, f"WS connect failed: {exc}", GREY)
            self.ws = None
            return False

    async def send_ws(self, payload: dict) -> None:
        if is_ws_open(self.ws):
            try:
                await self.ws.send(json.dumps(payload))
            except Exception:
                self.ws = None   # will reconnect on next cycle

    # ── Build a telemetry payload ─────────────────────────────────────────────
    def _build_payload(self, status: str, reason: str = "Heartbeat Ping") -> dict:
        return {
            "seat_id":     self.seat_id,
            "roll_number": self.roll_number,
            "status":      status,
            "rtt_ms":      gaussian_rtt(),
            "seq_num":     self.seq_num,
            "reason":      reason,
            # Inject simulated IP so WS dashboard shows realistic source
            "source_ip":   self.spoof_ip  if self.spoofed else self.ip,
            "mac_address": self.spoof_mac if self.spoofed else self.mac,
        }

    # ── Main simulation loop for this node ───────────────────────────────────
    async def run(self, end_time: float) -> None:
        # Stagger check-in to spread initial load (0-8 s random jitter)
        await asyncio.sleep(random.uniform(0, 8))

        # ── SYN_CHECKIN: initial check-in handshake ──────────────────────────
        await self.connect_ws()
        checkin = self._build_payload("active", "SYN_CHECKIN: Mobile device connected")
        await self.send_ws(checkin)
        http_post_status(checkin)
        log(self.seat_id,
            f"CHECKIN  {self.roll_number} | IP={self.ip} | MAC={self.mac}",
            GREEN)
        self.seq_num += 1

        # ── Main heartbeat loop ───────────────────────────────────────────────
        while time.time() < end_time:
            await asyncio.sleep(HEARTBEAT_SECS)

            # OFFLINE SCENARIO: node is silent (screen locked / off)
            if self.is_offline:
                if time.time() > self.offline_until:
                    self.is_offline = False
                    self.status = "active"
                    log(self.seat_id, "Node back ONLINE — heartbeat resumed", CYAN)
                    if not is_ws_open(self.ws):
                        await self.connect_ws()
                else:
                    remaining = int(self.offline_until - time.time())
                    log(self.seat_id, f"OFFLINE silent ({remaining}s remain)", YELLOW)
                    continue   # no packet sent => heartbeat timeout triggers on server

            # PACKET LOSS: drop this heartbeat packet without sending
            loss_prob = P_LOSS_SPIKE if random.random() < P_CONGESTION else P_PACKET_LOSS
            if random.random() < loss_prob:
                log(self.seat_id,
                    f"Pkt DROPPED (seq={self.seq_num}) — simulated LAN loss", GREY)
                self.seq_num += 1
                continue

            # SPOOF ATTACK INJECTION (Layer 2 / Layer 3)
            if not self.spoofed and random.random() < P_SPOOF_TRIGGER:
                attack_type = random.choice(["MAC", "IP", "BOTH"])
                self.spoofed = True
                if attack_type in ("IP", "BOTH"):
                    self.spoof_ip = random_lan_ip(self.ip)
                    log(self.seat_id,
                        f"ATTACK Layer-3 IP SPOOF! Legit={self.ip}  Spoof={self.spoof_ip}",
                        PURPLE)
                if attack_type in ("MAC", "BOTH"):
                    self.spoof_mac = random_mac()
                    log(self.seat_id,
                        f"ATTACK Layer-2 MAC SPOOF! Legit={self.mac}  Spoof={self.spoof_mac}",
                        PURPLE)

            # STATE MACHINE: distraction / recovery / offline
            if self.status == "active":
                # Chance of going suddenly offline (screen lock)
                if random.random() < P_OFFLINE_START:
                    self.is_offline    = True
                    self.offline_until = time.time() + random.uniform(22, OFFLINE_MAX_SECS)
                    log(self.seat_id,
                        f"Going SILENT for {int(self.offline_until - time.time())}s",
                        YELLOW)
                    continue

                # Chance of distraction event
                if random.random() < P_DISTRACTION:
                    self.status = "distracted"
                    reason = random.choice([
                        "visibilitychange: document.hidden=true (WhatsApp)",
                        "window.blur fired — app switched to Instagram",
                        "fullscreenchange: exited kiosk mode",
                        "visibilitychange: notification shade pulled down",
                        "window.blur fired — lock screen detected",
                        "visibilitychange: YouTube tab opened",
                        "window.blur fired — camera app opened",
                        "visibilitychange: SMS notification tapped",
                    ])
                    payload = self._build_payload("distracted", reason)
                    await self.send_ws(payload)
                    http_post_status(payload)
                    log(self.seat_id,
                        f"DISTRACTED seq={self.seq_num}  {reason[:55]}", RED)
                    self.seq_num += 1
                    continue

            elif self.status == "distracted":
                # Chance of recovery
                if random.random() < P_RECOVERY:
                    self.status  = "active"
                    self.spoofed = False
                    self.spoof_ip  = None
                    self.spoof_mac = None
                    log(self.seat_id, "RECOVERED — student back in focus", GREEN)

            # REGULAR HEARTBEAT PING
            payload = self._build_payload(self.status)
            if not is_ws_open(self.ws):
                await self.connect_ws()
            await self.send_ws(payload)
            result = http_post_status(payload)

            if result:
                tag_colour = PURPLE if self.spoofed else GREY
                tag_label  = "SPOOFED" if self.spoofed else "HEARTBEAT"
                log(self.seat_id,
                    f"{tag_label}  seq={self.seq_num}  RTT={payload['rtt_ms']}ms"
                    f"  status={self.status}",
                    tag_colour)
            else:
                log(self.seat_id, f"HTTP ACK lost (seq={self.seq_num})", YELLOW)

            self.seq_num += 1

        # Clean disconnect
        if is_ws_open(self.ws):
            await self.ws.close()
        log(self.seat_id, f"Done — {self.roll_number} disconnected", GREY)


# ─────────────────────────────────────────────────────────────────────────────
# ORCHESTRATOR
# ─────────────────────────────────────────────────────────────────────────────

async def run_simulation() -> None:
    count  = min(NODE_COUNT, len(ALL_SEATS), len(STUDENT_ROSTER))
    seats  = ALL_SEATS[:count]
    roster = STUDENT_ROSTER[:count]
    nodes  = [
        VirtualNode(seat, roll, name)
        for seat, (roll, name) in zip(seats, roster)
    ]

    print(f"""
{BOLD}{CYAN}
╔══════════════════════════════════════════════════════════════════════╗
║  LAB TRAFFIC SIMULATOR — DEMO STARTING                              ║
╠══════════════════════════════════════════════════════════════════════╣
║  Virtual Nodes  : {count:<50}║
║  LAN IP         : {LAN_IP:<50}║
║  WebSocket URL  : {WS_URL:<50}║
║  PHP API Base   : {XAMPP_API_BASE:<50}║
║  Duration       : {DEMO_DURATION}s ({DEMO_DURATION//60} min)                                     ║
║  Heartbeat      : every {HEARTBEAT_SECS}s                                          ║
╠══════════════════════════════════════════════════════════════════════╣
║  P(distraction) = {P_DISTRACTION:.0%}    P(recovery)   = {P_RECOVERY:.0%}                    ║
║  P(spoof_atk)   = {P_SPOOF_TRIGGER:.1%}   P(pkt_loss)   = {P_PACKET_LOSS:.0%}                    ║
║  P(offline)     = {P_OFFLINE_START:.0%}    P(congestion) = {P_CONGESTION:.0%}                    ║
╚══════════════════════════════════════════════════════════════════════╝
{RESET}
  Press Ctrl+C at any time to stop the simulation gracefully.
""")

    end_time = time.time() + DEMO_DURATION
    tasks = [asyncio.create_task(node.run(end_time)) for node in nodes]

    try:
        await asyncio.gather(*tasks)
    except asyncio.CancelledError:
        pass

    print(f"\n{GREEN}{BOLD}Simulation complete.  "
          f"Check the lecturer dashboard for results.{RESET}")


# ─────────────────────────────────────────────────────────────────────────────
# ENTRY POINT
# ─────────────────────────────────────────────────────────────────────────────

if __name__ == "__main__":
    try:
        asyncio.run(run_simulation())
    except KeyboardInterrupt:
        print(f"\n{YELLOW}[SIMULATOR] Stopped — all virtual nodes disconnected.{RESET}")
        sys.exit(0)
