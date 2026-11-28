<?php
// student.php - Zero-Install Student Kiosk & OSI Telemetry Portal with Hall Ticket Authentication
$seat_id = isset($_GET['seat_id']) ? htmlspecialchars(strtoupper(trim($_GET['seat_id']))) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Lab Kiosk | Seat <?= $seat_id ? $seat_id : 'Select' ?></title>
    <style>
        :root {
            --bg-color: #0b0f19;
            --surface-color: #131b2e;
            --border-color: #1e293b;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --accent-green: #10b981;
            --accent-red: #ef4444;
            --accent-yellow: #f59e0b;
            --accent-purple: #8b5cf6;
            --accent-blue: #3b82f6;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            user-select: none;
            -webkit-user-select: none;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            transition: background-color 0.3s ease;
        }

        body.distracted {
            background-color: #450a0a !important;
        }

        .header {
            padding: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border-color);
            background: rgba(19, 27, 46, 0.85);
            backdrop-filter: blur(8px);
        }

        .header-title {
            font-size: 0.95rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .pulse-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: var(--accent-green);
            animation: pulse 1.5s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.4); opacity: 0.6; }
        }

        .seat-tag {
            background: #1e293b;
            color: #38bdf8;
            font-weight: 800;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 0.85rem;
            border: 1px solid #0284c7;
        }

        .container {
            flex: 1;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            max-width: 480px;
            margin: 0 auto;
            width: 100%;
        }

        /* Checkin Card */
        .card {
            background: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
        }

        .card h2 {
            font-size: 1.35rem;
            margin-bottom: 8px;
            color: #fff;
        }

        .card p {
            color: var(--text-muted);
            font-size: 0.88rem;
            margin-bottom: 20px;
            line-height: 1.4;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            margin-bottom: 6px;
            font-weight: 600;
        }

        .form-control {
            width: 100%;
            padding: 14px 16px;
            background: #0b0f19;
            border: 1px solid #334155;
            border-radius: 10px;
            color: #fff;
            font-size: 1rem;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-control:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
        }

        /* Verification Status Badge under Hall Ticket */
        .verify-badge {
            margin-top: 8px;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            display: none;
            align-items: center;
            gap: 6px;
        }

        .verify-badge.success {
            display: flex;
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid var(--accent-green);
            color: #34d399;
        }

        .verify-badge.error {
            display: flex;
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid var(--accent-red);
            color: #f87171;
        }

        .verify-badge.loading {
            display: flex;
            background: rgba(59, 130, 246, 0.15);
            border: 1px solid var(--accent-blue);
            color: #60a5fa;
        }

        .btn-primary {
            width: 100%;
            padding: 14px;
            border-radius: 10px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            font-weight: 700;
            font-size: 1rem;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.4);
            margin-top: 10px;
            transition: transform 0.1s, opacity 0.2s;
        }

        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }

        .btn-primary:active:not(:disabled) {
            transform: scale(0.98);
        }

        /* Active Kiosk Status */
        #activeView {
            display: none;
            flex-direction: column;
            gap: 16px;
        }

        .student-banner {
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.2), rgba(16, 185, 129, 0.15));
            border: 1px solid #1e3a8a;
            border-radius: 12px;
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .student-info-name {
            font-size: 1.05rem;
            font-weight: 800;
            color: #f8fafc;
        }

        .student-info-roll {
            font-size: 0.8rem;
            color: #93c5fd;
            font-family: ui-monospace, monospace;
        }

        .status-hero {
            padding: 24px 20px;
            border-radius: 20px;
            text-align: center;
            background: rgba(16, 185, 129, 0.12);
            border: 2px solid var(--accent-green);
            cursor: pointer;
        }

        body.distracted .status-hero {
            background: rgba(239, 68, 68, 0.25);
            border-color: var(--accent-red);
            animation: shake 0.5s;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-6px); }
            40%, 80% { transform: translateX(6px); }
        }

        .btn-resume {
            margin-top: 14px;
            padding: 14px 20px;
            background: linear-gradient(135deg, #10b981, #059669);
            color: #fff;
            font-size: 1rem;
            font-weight: 800;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4);
            animation: pulseBtn 1.5s infinite;
            display: none;
            width: 100%;
            transition: transform 0.1s;
        }

        @keyframes pulseBtn {
            0%, 100% { transform: scale(1); box-shadow: 0 4px 15px rgba(16, 185, 129, 0.4); }
            50% { transform: scale(1.02); box-shadow: 0 6px 20px rgba(16, 185, 129, 0.7); }
        }

        .btn-resume:active {
            transform: scale(0.98);
        }

        .status-badge {
            display: inline-block;
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 800;
            letter-spacing: 0.1em;
            padding: 4px 10px;
            border-radius: 9999px;
            background: rgba(16, 185, 129, 0.2);
            color: var(--accent-green);
            margin-bottom: 12px;
        }

        body.distracted .status-badge {
            background: rgba(239, 68, 68, 0.3);
            color: var(--accent-red);
        }

        .status-title {
            font-size: 1.7rem;
            font-weight: 800;
            color: #fff;
            margin-bottom: 6px;
        }

        .status-sub {
            font-size: 0.88rem;
            color: var(--text-muted);
        }

        /* OSI Telemetry Grid */
        .telemetry-card {
            background: var(--surface-color);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 16px;
        }

        .telemetry-title {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .tele-stat {
            background: #0b0f19;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid #1e293b;
        }

        .tele-label {
            font-size: 0.68rem;
            color: #64748b;
            margin-bottom: 2px;
            font-weight: 600;
        }

        .tele-val {
            font-size: 0.95rem;
            font-weight: 700;
            color: #f1f5f9;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            word-break: break-all;
        }

        .alert-banner {
            display: none;
            background: #ef4444;
            color: #fff;
            padding: 12px;
            border-radius: 10px;
            text-align: center;
            font-weight: 700;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>

<div class="header">
    <div class="header-title">
        <div class="pulse-dot" id="headerDot"></div>
        <span>LAB FOCUS KIOSK</span>
    </div>
    <div class="seat-tag" id="seatBadge">SEAT: <?= $seat_id ? $seat_id : 'UNSET' ?></div>
</div>

<div class="container">
    <!-- Check-in View -->
    <div class="card" id="checkinView">
        <h2>Student Authentication</h2>
        <p>Enter your registered Hall Ticket / Roll Number. Your identity will be verified against the lab database before locking into full-screen focus mode.</p>
        
        <?php if (!$seat_id): ?>
        <div class="form-group">
            <label for="seatInput">Lab Seat ID</label>
            <input type="text" id="seatInput" class="form-control" placeholder="e.g. A1, B3" value="A1">
        </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="rollInput">Hall Ticket / Roll Number</label>
            <input type="text" id="rollInput" class="form-control" placeholder="e.g. 21X01A0501" autofocus autocomplete="off">
            
            <!-- Live Verification Status Badge -->
            <div id="verifyBadge" class="verify-badge"></div>
        </div>

        <button class="btn-primary" id="btnCheckin">Verify & Enter Focus Kiosk</button>
    </div>

    <!-- Active Kiosk View -->
    <div id="activeView">
        <!-- Student Name & Seat Tag Banner -->
        <div class="student-banner">
            <div>
                <div class="student-info-name" id="bannerStudentName">Loading...</div>
                <div class="student-info-roll" id="bannerStudentRoll">--</div>
            </div>
            <div class="seat-tag" id="bannerSeatBadge">SEAT: --</div>
        </div>

        <div class="alert-banner" id="distractionAlert" style="cursor: pointer;" title="Tap to resume focus">
            ⚠️ FOCUS VIOLATION LOGGED TO DASHBOARD
        </div>

        <div class="status-hero" id="statusHero" title="Tap to lock fullscreen kiosk">
            <span class="status-badge" id="statusBadge">LAYER 7 FOCUS: ACTIVE</span>
            <div class="status-title" id="statusTitle">FOCUSED</div>
            <div class="status-sub" id="statusSubtitle">Kiosk locked. Do not exit app, switch tabs, or lock screen.</div>
            <button class="btn-resume" id="btnResumeFocus">👆 TAP TO RESUME FOCUS (RE-LOCK)</button>
        </div>

        <div class="telemetry-card">
            <div class="telemetry-title">
                <span>OSI Network Telemetry</span>
                <span style="color: #10b981;">SYNCED</span>
            </div>
            <div class="grid-2">
                <div class="tele-stat" style="grid-column: span 2;">
                    <div class="tele-label">AUTHENTICATED STUDENT</div>
                    <div class="tele-val" id="dispStudentName" style="color: #38bdf8;">--</div>
                </div>
                <div class="tele-stat">
                    <div class="tele-label">LAYER 7 ROLL #</div>
                    <div class="tele-val" id="dispRoll">--</div>
                </div>
                <div class="tele-stat">
                    <div class="tele-label">L7 DISTRACTIONS</div>
                    <div class="tele-val" id="dispDistractions" style="color: #ef4444;">0</div>
                </div>
                <div class="tele-stat">
                    <div class="tele-label">LAYER 4 RTT</div>
                    <div class="tele-val" id="dispRtt">-- ms</div>
                </div>
                <div class="tele-stat">
                    <div class="tele-label">L4 PACKET SEQ</div>
                    <div class="tele-val" id="dispSeq">#1</div>
                </div>
                <div class="tele-stat" style="grid-column: span 2;">
                    <div class="tele-label">LAYER 3 BOUND IPv4</div>
                    <div class="tele-val" id="dispIp">Resolving...</div>
                </div>
                <div class="tele-stat" style="grid-column: span 2;">
                    <div class="tele-label">LAYER 2 PHYSICAL MAC (ARP)</div>
                    <div class="tele-val" id="dispMac">Resolving...</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const urlParams = new URLSearchParams(window.location.search);
    let seatId = "<?= $seat_id ?>" || urlParams.get('seat_id') || 'A1';
    let rollNumber = '';
    let studentName = '';
    let seqNum = 1;
    let distractionCount = 0;
    let isDistracted = false;
    let ws = null;
    let heartbeatTimer = null;
    let rttMs = 0;
    let debounceTimer = null;

    const checkinView = document.getElementById('checkinView');
    const activeView = document.getElementById('activeView');
    const rollInput = document.getElementById('rollInput');
    const seatInput = document.getElementById('seatInput');
    const btnCheckin = document.getElementById('btnCheckin');
    const verifyBadge = document.getElementById('verifyBadge');

    const statusHero = document.getElementById('statusHero');
    const statusBadge = document.getElementById('statusBadge');
    const statusTitle = document.getElementById('statusTitle');
    const statusSubtitle = document.getElementById('statusSubtitle');
    const distractionAlert = document.getElementById('distractionAlert');
    const btnResumeFocus = document.getElementById('btnResumeFocus');

    let isResumingGracePeriod = false;
    let resumeGraceTimer = null;

    function triggerResumeGracePeriod(durationMs = 2500) {
        isResumingGracePeriod = true;
        clearTimeout(resumeGraceTimer);
        resumeGraceTimer = setTimeout(() => {
            isResumingGracePeriod = false;
        }, durationMs);
    }

    async function tryEnterFullscreen() {
        try {
            if (!document.fullscreenElement && !document.webkitFullscreenElement) {
                if (document.documentElement.requestFullscreen) {
                    await document.documentElement.requestFullscreen();
                } else if (document.documentElement.webkitRequestFullscreen) {
                    await document.documentElement.webkitRequestFullscreen();
                }
            }
        } catch (e) {
            console.warn('Fullscreen gesture bypassed or unsupported on mobile browser.');
        }
    }

    const dispStudentName = document.getElementById('dispStudentName');
    const dispRoll = document.getElementById('dispRoll');
    const dispDistractions = document.getElementById('dispDistractions');
    const dispRtt = document.getElementById('dispRtt');
    const dispSeq = document.getElementById('dispSeq');
    const dispIp = document.getElementById('dispIp');
    const dispMac = document.getElementById('dispMac');
    const headerDot = document.getElementById('headerDot');
    const seatBadge = document.getElementById('seatBadge');

    const bannerStudentName = document.getElementById('bannerStudentName');
    const bannerStudentRoll = document.getElementById('bannerStudentRoll');
    const bannerSeatBadge = document.getElementById('bannerSeatBadge');

    const API_STATUS = 'status_update.php';
    const API_STUDENTS = 'manage_students.php';
    const WS_PORT = 8765;

    // ── Live Hall Ticket Verification as Student Types ─────────────────────────
    rollInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const val = rollInput.value.trim().toUpperCase();
        if (!val) {
            verifyBadge.className = 'verify-badge';
            verifyBadge.style.display = 'none';
            return;
        }

        verifyBadge.className = 'verify-badge loading';
        verifyBadge.textContent = 'Verifying hall ticket with database...';

        debounceTimer = setTimeout(async () => {
            try {
                const res = await fetch(`${API_STUDENTS}?roll_number=${encodeURIComponent(val)}`);
                if (res.ok) {
                    const data = await res.json();
                    if (data.exists) {
                        studentName = data.student.name;

                        // Check if already active at a different seat
                        if (data.active_session && data.active_session.seat_id !== seatId) {
                            verifyBadge.className = 'verify-badge error';
                            verifyBadge.textContent = `❌ ${data.student.name} is ALREADY logged in at Seat ${data.active_session.seat_id}! Multiple logins are blocked.`;
                            btnCheckin.disabled = true;
                            return;
                        }

                        verifyBadge.className = 'verify-badge success';
                        verifyBadge.textContent = `✓ Student Verified: ${data.student.name}`;
                        btnCheckin.disabled = false;
                        return;
                    }
                }
                studentName = '';
                btnCheckin.disabled = true;
                verifyBadge.className = 'verify-badge error';
                verifyBadge.textContent = `❌ Hall ticket '${val}' not found. Ask lecturer to register you.`;
            } catch (err) {
                verifyBadge.className = 'verify-badge error';
                verifyBadge.textContent = 'Server connection error during verification.';
            }
        }, 350);
    });

    btnCheckin.addEventListener('click', async () => {
        if (seatInput) seatId = seatInput.value.trim().toUpperCase() || 'A1';
        rollNumber = rollInput.value.trim().toUpperCase();

        if (!rollNumber) {
            alert('Please enter your hall ticket / roll number.');
            return;
        }

        btnCheckin.disabled = true;
        btnCheckin.textContent = 'Authenticating...';

        // 1. Verify against MySQL students registry first
        try {
            const checkResp = await fetch(`${API_STUDENTS}?roll_number=${encodeURIComponent(rollNumber)}`);
            if (!checkResp.ok) {
                const errData = await checkResp.json();
                alert(`⚠️ Access Denied: ${errData.message || 'Hall ticket not registered.'}\n\nPlease ask your lecturer to register your hall ticket.`);
                btnCheckin.disabled = false;
                btnCheckin.textContent = 'Verify & Enter Focus Kiosk';
                return;
            }
            const checkData = await checkResp.json();
            studentName = checkData.student.name;

            // Check if already active at a different seat
            if (checkData.active_session && checkData.active_session.seat_id !== seatId) {
                alert(`⚠️ Duplicate Login Blocked:\n\nHall Ticket '${rollNumber}' (${checkData.student.name}) is currently logged in at Seat ${checkData.active_session.seat_id}!\n\nSimultaneous logins with the same hall ticket are strictly prohibited.`);
                btnCheckin.disabled = false;
                btnCheckin.textContent = 'Duplicate Login Blocked';
                return;
            }
        } catch (e) {
            alert('Unable to connect to lab server. Ensure your network connection (Wi-Fi or Mobile Data) is active.');
            btnCheckin.disabled = false;
            btnCheckin.textContent = 'Verify & Enter Focus Kiosk';
            return;
        }

        // Set labels
        seatBadge.textContent = 'SEAT: ' + seatId;
        bannerSeatBadge.textContent = 'SEAT: ' + seatId;
        bannerStudentName.textContent = studentName;
        bannerStudentRoll.textContent = rollNumber;
        dispStudentName.textContent = studentName;
        dispRoll.textContent = rollNumber;

        // 2. Request Fullscreen Kiosk
        try {
            if (document.documentElement.requestFullscreen) {
                await document.documentElement.requestFullscreen();
            } else if (document.documentElement.webkitRequestFullscreen) {
                await document.documentElement.webkitRequestFullscreen();
            }
        } catch (e) {
            console.warn('Fullscreen request blocked or not supported on this browser.');
        }

        // 3. Connect WebSocket to ws_server.py
        initWebSocket();

        // 4. Send initial check-in packet to status_update.php
        const ok = await sendPacket('active', 'SYN_CHECKIN');
        if (!ok) {
            btnCheckin.disabled = false;
            btnCheckin.textContent = 'Verify & Enter Focus Kiosk';
            return;
        }

        // Persist session locally so student can quickly recover if tab reloads
        try {
            localStorage.setItem('lab_session', JSON.stringify({
                seat_id: seatId,
                roll_number: rollNumber,
                student_name: studentName,
                timestamp: Date.now()
            }));
        } catch (e) {}

        // Switch UI to Active Kiosk
        checkinView.style.display = 'none';
        activeView.style.display = 'flex';

        // 5. Start 10-second heartbeat
        startHeartbeat();

        // 6. Register Focus Traps
        setupFocusTraps();
    });

    function initWebSocket() {
        if (window.location.protocol === 'https:') {
            // Over HTTPS (Cloudflare Tunnel / 4G Cellular), direct unencrypted WS:8765 is blocked by browser mixed-content policy.
            // In cellular mode, HTTP telemetry (sendPacket) runs every heartbeat and on all distraction events!
            console.log('Cellular WAN HTTPS mode: Active via HTTP fast-sync.');
            headerDot.style.backgroundColor = '#10b981';
            return;
        }

        const host = window.location.hostname || 'localhost';
        const wsUrl = `ws://${host}:${WS_PORT}`;

        try {
            ws = new WebSocket(wsUrl);
            ws.onopen = () => {
                headerDot.style.backgroundColor = '#10b981';
            };
            ws.onclose = () => {
                headerDot.style.backgroundColor = '#f59e0b';
                setTimeout(initWebSocket, 3000);
            };
            ws.onerror = () => {
                headerDot.style.backgroundColor = '#ef4444';
            };
        } catch (e) {
            console.error('WS Connection error:', e);
        }
    }

    async function sendPacket(status, reason) {
        const startTime = performance.now();
        const payload = {
            roll_number: rollNumber,
            seat_id: seatId,
            status: status,
            seq_num: seqNum++,
            rtt_ms: rttMs,
            reason: reason || 'Heartbeat Ping'
        };

        // Broadcast via WebSocket for instant sub-50ms dashboard sync
        if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify(payload));
        }

        // Send to PHP Backend for MySQL persistence and ARP resolution
        try {
            const resp = await fetch(API_STATUS, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });

            if (!resp.ok) {
                const err = await resp.json();
                alert(`Authentication error: ${err.message || err.error}`);
                return false;
            }

            const data = await resp.json();
            rttMs = Math.round(performance.now() - startTime);

            // Update telemetry UI
            dispRtt.textContent = `${rttMs} ms`;
            dispSeq.textContent = `#${payload.seq_num}`;
            if (data.student_name) {
                dispStudentName.textContent = data.student_name;
                bannerStudentName.textContent = data.student_name;
            }
            if (data.bound_ip) dispIp.textContent = data.bound_ip;
            if (data.bound_mac) dispMac.textContent = data.bound_mac;

            if (data.spoof_alert) {
                triggerSpoofAlert();
            }
            return true;
        } catch (err) {
            console.error('Status update packet failed:', err);
            return false;
        }
    }

    function triggerSpoofAlert() {
        document.body.style.backgroundColor = '#3b0764';
        statusHero.style.borderColor = '#8b5cf6';
        statusTitle.textContent = 'SPOOF DETECTED';
        statusSubtitle.textContent = 'IP or MAC mismatch detected. Report to lecturer.';
    }

    function setDistracted(reason) {
        // If in grace period immediately following app resume, swallow false distractions
        if (isResumingGracePeriod) return;

        if (isDistracted) return;
        isDistracted = true;
        distractionCount++;
        dispDistractions.textContent = distractionCount;

        document.body.classList.add('distracted');
        distractionAlert.style.display = 'block';
        distractionAlert.innerHTML = `⚠️ FOCUS VIOLATION LOGGED: <strong>${reason}</strong>`;
        statusTitle.textContent = 'DISTRACTED!';
        statusSubtitle.textContent = `Violation: ${reason}. Tap button below to resume.`;
        statusBadge.textContent = 'LAYER 7 FOCUS: VIOLATED';
        btnResumeFocus.style.display = 'block';

        if (navigator.vibrate) {
            try { navigator.vibrate([200, 100, 200]); } catch (e) {}
        }

        sendPacket('distracted', reason);
    }

    function setFocused(reason = 'Focus Restored') {
        if (!isDistracted && statusTitle.textContent === 'FOCUSED') return;
        isDistracted = false;

        document.body.classList.remove('distracted');
        distractionAlert.style.display = 'none';
        btnResumeFocus.style.display = 'none';
        statusTitle.textContent = 'FOCUSED';
        statusSubtitle.textContent = 'Kiosk locked. Do not exit app, switch tabs, or lock screen.';
        statusBadge.textContent = 'LAYER 7 FOCUS: ACTIVE';

        sendPacket('active', reason);
    }

    function setupFocusTraps() {
        let initialHeight = window.innerHeight;

        // Trap 1: Page Visibility API (App switch, home button, tab change, phone lock)
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                // Phone locked or switched away
                setDistracted('Switched App / Minimized Window');
            } else {
                // Phone unlocked or switched back into browser!
                triggerResumeGracePeriod(2500);
                setFocused('Tab Restored to Foreground');
            }
        });

        // Trap 2: Window Focus & Blur
        window.addEventListener('focus', () => {
            if (!document.hidden) {
                triggerResumeGracePeriod(2500);
                setFocused('Window Re-Focused');
            }
        });

        window.addEventListener('blur', () => {
            // Ignore blur during tab/app resume animation or if already hidden
            if (isResumingGracePeriod || document.hidden) return;

            setDistracted('Notification Shade / System Bar Pulled Down');
        });

        // Trap 3: Fullscreen exit trap
        const handleFullscreenExit = () => {
            // If in resume grace period or tab is hidden, do NOT trigger distraction
            if (isResumingGracePeriod || document.hidden) return;

            const isFullscreen = document.fullscreenElement || document.webkitFullscreenElement;
            if (!isFullscreen) {
                setDistracted('Exited Fullscreen Kiosk Mode');
            }
        };

        document.addEventListener('fullscreenchange', handleFullscreenExit);
        document.addEventListener('webkitfullscreenchange', handleFullscreenExit);

        // Trap 4: Split-screen / Multi-window detection
        window.addEventListener('resize', () => {
            if (isResumingGracePeriod || document.hidden) return;
            if (window.innerHeight < initialHeight * 0.65) {
                setDistracted('Split-Screen / Multi-Window Mode Detected');
            }
        });

        // Trap 5: Interactive Focus Recovery (Button & Screen Tap)
        btnResumeFocus.addEventListener('click', async (e) => {
            e.stopPropagation();
            triggerResumeGracePeriod(2500);
            await tryEnterFullscreen();
            setFocused('Student Tapped Resume Focus');
        });

        statusHero.addEventListener('click', async () => {
            if (isDistracted) {
                triggerResumeGracePeriod(2500);
                await tryEnterFullscreen();
                setFocused('Student Tapped Resume Focus');
            } else if (!document.fullscreenElement && !document.webkitFullscreenElement) {
                await tryEnterFullscreen();
            }
        });

        distractionAlert.addEventListener('click', async () => {
            triggerResumeGracePeriod(2500);
            await tryEnterFullscreen();
            setFocused('Student Tapped Resume Focus');
        });
    }

    function startHeartbeat() {
        if (heartbeatTimer) clearInterval(heartbeatTimer);
        heartbeatTimer = setInterval(() => {
            sendPacket(isDistracted ? 'distracted' : 'active', 'Heartbeat Keep-Alive');
        }, 10000);
    }

    // ── Check for existing session in localStorage for seamless resume ──
    try {
        const savedRaw = localStorage.getItem('lab_session');
        if (savedRaw) {
            const saved = JSON.parse(savedRaw);
            if (saved.roll_number && (saved.seat_id === seatId || !seatId)) {
                rollInput.value = saved.roll_number;
                studentName = saved.student_name;
                verifyBadge.className = 'verify-badge success';
                verifyBadge.textContent = `✓ Recognized: ${saved.student_name} (${saved.roll_number})`;
                btnCheckin.disabled = false;
                btnCheckin.textContent = `Resume Focus Kiosk as ${saved.student_name}`;
            }
        }
    } catch (e) {}
</script>

</body>
</html>
