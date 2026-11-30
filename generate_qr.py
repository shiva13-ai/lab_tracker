# C:\xampp\htdocs\lab_tracker\generate_qr.py
import os
import re
import socket
import base64
import io
import qrcode

def get_local_lan_ip():
    """Uses a UDP datagram socket to detect the laptop's active Wi-Fi/LAN IPv4 address."""
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        s.connect(('8.8.8.8', 80))
        ip = s.getsockname()[0]
    except Exception:
        ip = '127.0.0.1'
    finally:
        s.close()
    return ip

def get_active_cloud_tunnel_url():
    """Extracts the active trycloudflare.com URL dynamically from the newest task logs, or returns the latest active tunnel."""
    try:
        tasks_dir = r"C:\Users\tupak\.gemini\antigravity\brain\68c4d090-4295-42b4-8d74-b01c6bba386c\.system_generated\tasks"
        if os.path.exists(tasks_dir):
            log_files = [os.path.join(tasks_dir, f) for f in os.listdir(tasks_dir) if f.endswith(".log")]
            log_files.sort(key=lambda p: os.path.getmtime(p), reverse=True)
            for fpath in log_files:
                with open(fpath, "r", encoding="utf-8", errors="ignore") as f:
                    content = f.read()
                    matches = re.findall(r"https://[a-zA-Z0-9\-]+\.trycloudflare\.com", content)
                    if matches:
                        return matches[-1]
    except Exception:
        pass
    return "https://ridge-etc-romance-extended.trycloudflare.com"

def generate_lab_qrcodes():
    lan_ip = get_local_lan_ip()
    port = 8080
    cloud_url = get_active_cloud_tunnel_url()
    
    output_dir = "qrcodes"
    os.makedirs(output_dir, exist_ok=True)
    os.makedirs(r"C:\xampp\htdocs\lab_tracker\qrcodes", exist_ok=True)

    rows = ['A', 'B', 'C', 'D', 'E']
    cols = range(1, 7) # 5 rows x 6 columns = 30 Lab Seats

    print("==========================================================")
    print(" UNIFIED SINGLE-QR GENERATION ENGINE (30 LAB DESKS)")
    print(f" [UNIVERSAL URL] : {cloud_url}/lab_tracker/student.php?seat_id=XX")
    print(f" (Works seamlessly on College Wi-Fi AND Mobile Data 4G/5G)")
    print("==========================================================")

    html_cards_universal = []

    for r in rows:
        for c in cols:
            seat_id = f"{r}{c}"
            url_universal = f"{cloud_url}/lab_tracker/student.php?seat_id={seat_id}"
            url_lan       = f"http://{lan_ip}:{port}/lab_tracker/student.php?seat_id={seat_id}"
            
            # Generate Universal QR (Accessible on both College Wi-Fi and 4G/5G Mobile Data)
            qr = qrcode.QRCode(version=1, error_correction=qrcode.constants.ERROR_CORRECT_M, box_size=8, border=2)
            qr.add_data(url_universal)
            qr.make(fit=True)
            img = qr.make_image(fill_color="#0f172a", back_color="white")
            
            buf = io.BytesIO()
            img.save(buf, format="PNG")
            b64_img = base64.b64encode(buf.getvalue()).decode("utf-8")
            
            img.save(os.path.join(output_dir, f"Seat_{seat_id}_universal.png"))
            img.save(os.path.join(r"C:\xampp\htdocs\lab_tracker\qrcodes", f"Seat_{seat_id}_universal.png"))

            # UNIFIED SINGLE-QR BADGE FOR DESK
            html_cards_universal.append(f"""
            <div class="qr-card">
                <div class="card-header">
                    <span class="lab-tag">NETWORKS LAB &bull; DESK TELEMETRY</span>
                    <span class="seat-badge">DESK {seat_id}</span>
                </div>
                
                <div class="universal-pill">
                    ⚡ 1 QR CODE FOR BOTH WI-FI &amp; 4G/5G
                </div>

                <div class="qr-img-wrap">
                    <img src="data:image/png;base64,{b64_img}" alt="Universal QR {seat_id}">
                </div>

                <div class="instructions">
                    <div class="step"><strong>1. Connect:</strong> Use College Wi-Fi or Mobile Data (4G/5G)</div>
                    <div class="step"><strong>2. Scan:</strong> Scan this single QR code with camera</div>
                    <div class="step"><strong>3. Focus:</strong> Enter Hall Ticket &amp; keep screen active</div>
                </div>

                <div class="desk-url">{url_universal}</div>
            </div>
            """)

    # Build interactive print_qrcodes.html
    html_page = f"""<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Printable Desk QR Code Badges — 30 Lab Desks</title>
    <style>
        * {{ box-sizing: border-box; margin: 0; padding: 0; }}
        body {{
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #0f172a;
            color: #f8fafc;
            padding: 20px;
        }}
        .no-print-bar {{
            background: #1e293b;
            color: #fff;
            padding: 16px 24px;
            border-radius: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.4);
            border: 1px solid #334155;
            flex-wrap: wrap;
            gap: 16px;
        }}
        .mode-toggles {{
            display: flex;
            gap: 10px;
            background: #0f172a;
            padding: 4px;
            border-radius: 10px;
            border: 1px solid #334155;
        }}
        .toggle-btn {{
            background: transparent;
            color: #94a3b8;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }}
        .toggle-btn.active {{
            background: #3b82f6;
            color: #fff;
            box-shadow: 0 2px 8px rgba(59,130,246,0.4);
        }}
        .btn-print {{
            background: #10b981;
            color: #fff;
            border: none;
            padding: 10px 22px;
            border-radius: 8px;
            font-weight: 800;
            font-size: 0.95rem;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(16,185,129,0.4);
            transition: background 0.2s;
        }}
        .btn-print:hover {{ background: #059669; }}

        .grid {{
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }}
        .grid.dual-grid {{
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
        }}

        .qr-card {{
            background: #ffffff;
            color: #0f172a;
            border: 2px dashed #475569;
            border-radius: 14px;
            padding: 16px 14px;
            text-align: center;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }}
        .card-header {{
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }}
        .lab-tag {{
            font-size: 0.65rem;
            font-weight: 800;
            color: #475569;
            letter-spacing: 0.05em;
        }}
        .seat-badge {{
            background: #0f172a;
            color: #38bdf8;
            font-size: 0.9rem;
            font-weight: 800;
            padding: 3px 12px;
            border-radius: 9999px;
        }}
        .universal-pill {{
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-size: 0.72rem;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 9999px;
            margin: 4px auto 8px;
            display: inline-block;
        }}
        .qr-img-wrap img {{
            width: 175px;
            height: 175px;
            display: block;
            margin: 6px auto;
        }}
        .instructions {{
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 10px;
            margin: 8px 0;
            font-size: 0.74rem;
            text-align: left;
            line-height: 1.45;
            color: #334155;
        }}
        .instructions .step {{
            margin-bottom: 3px;
        }}
        .desk-url {{
            font-size: 0.62rem;
            font-family: monospace;
            color: #64748b;
            word-break: break-all;
            background: #f1f5f9;
            padding: 4px;
            border-radius: 4px;
        }}

        @media print {{
            body {{ background: #fff !important; padding: 0 !important; color: #000; }}
            .no-print-bar {{ display: none !important; }}
            .grid {{
                display: grid !important;
                grid-template-columns: repeat(3, 1fr) !important;
                gap: 12px !important;
            }}
            .qr-card {{
                border: 1.5px dashed #475569 !important;
                box-shadow: none !important;
                padding: 10px 8px !important;
            }}
            .qr-img-wrap img {{
                width: 140px !important;
                height: 140px !important;
            }}
        }}
    </style>
</head>
<body>

    <div class="no-print-bar">
        <div>
            <h1 style="font-size: 1.25rem; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                🖨 Printable Desk QR Code Badges (30 Desks)
            </h1>
            <p style="font-size: 0.82rem; color: #94a3b8;">
                ⚡ <strong>1 Single QR Code Per Desk</strong> — Scannable on <strong>College Wi-Fi</strong> AND <strong>4G/5G Mobile Data</strong>: 
                <code style="color:#38bdf8;">{cloud_url}</code>
            </p>
        </div>

        <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <button class="btn-print" onclick="window.print()">🖨 Print Badges (Ctrl + P)</button>
        </div>
    </div>

    <!-- 1 Single Universal QR Grid -->
    <div id="viewUniversal" class="grid">
        {''.join(html_cards_universal)}
    </div>

</body>
</html>
"""

    with open("print_qrcodes.html", "w", encoding="utf-8") as f:
        f.write(html_page)

    with open(r"C:\xampp\htdocs\lab_tracker\print_qrcodes.html", "w", encoding="utf-8") as f:
        f.write(html_page)

    print(f"[SUCCESS] Generated 30 Universal QR images in ./{output_dir}/ and htdocs/qrcodes/")
    print(f"[SUCCESS] Generated print_qrcodes.html with 1 Single Universal QR Code per Desk!")

if __name__ == "__main__":
    generate_lab_qrcodes()