// src/Dashboard.tsx
import React, { useEffect, useState, useRef } from 'react';

interface SeatSession {
  seat_id: string;
  roll_number: string;
  student_name: string;
  computed_status: 'active' | 'distracted' | 'offline' | 'spoofed';
  ip_address: string;
  mac_address: string;
  rtt_ms: number;
  seq_num: number;
  distraction_count: number;
  spoof_alert: number;
  spoof_reason: string | null;
  last_heartbeat: string;
  seconds_since_ping: number;
}

interface NetworkLog {
  id: number;
  seat_id: string;
  roll_number: string;
  ip_address: string;
  mac_address: string;
  event_type: string;
  details: string;
  created_at: string;
}

interface RegisteredStudent {
  roll_number: string;
  name: string;
  seat_id?: string | null;
  status?: string | null;
  ip_address?: string | null;
  last_heartbeat?: string | null;
}

const ROWS = ['A', 'B', 'C', 'D', 'E'];
const COLS = [1, 2, 3, 4, 5, 6];
const ALL_SEATS = ROWS.flatMap(r => COLS.map(c => `${r}${c}`));

// Auto-detect host and port based on current origin
const host = typeof window !== 'undefined' ? (window.location.hostname || 'localhost') : 'localhost';
const port = typeof window !== 'undefined' ? (window.location.port || '8080') : '8080';
const API_BASE = typeof window !== 'undefined' && window.location.port
  ? `${window.location.protocol}//${host}:${port}/lab_tracker`
  : `http://${host}:8080/lab_tracker`;
const WS_URL = `ws://${host}:8765`;

export default function LecturerDashboard() {
  const [sessions, setSessions] = useState<Record<string, SeatSession>>({});
  const [logs, setLogs] = useState<NetworkLog[]>([]);
  const [selectedSeat, setSelectedSeat] = useState<string>('A1');
  const [wsConnected, setWsConnected] = useState<boolean>(false);
  const [lastSync, setLastSync] = useState<string>('--:--:--');
  const [labName, setLabName] = useState<string>('CN Lab — Period 3');
  const [exportLoading, setExportLoading] = useState<'csv' | 'html' | null>(null);

  // Student Registry Modal State
  const [showRegistry, setShowRegistry] = useState<boolean>(false);
  const [studentsList, setStudentsList] = useState<RegisteredStudent[]>([]);
  const [regRoll, setRegRoll] = useState<string>('');
  const [regName, setRegName] = useState<string>('');
  const [regMsg, setRegMsg] = useState<string>('');
  const [regError, setRegError] = useState<string>('');
  const [regLoading, setRegLoading] = useState<boolean>(false);
  const [searchQuery, setSearchQuery] = useState<string>('');

  const wsRef = useRef<WebSocket | null>(null);

  const fetchDashboardState = async () => {
    try {
      const response = await fetch(`${API_BASE}/live_dashboard.php`);
      if (!response.ok) return;
      const data = await response.json();
      if (data.sessions) {
        const sessMap = Array.isArray(data.sessions) 
          ? data.sessions.reduce((acc, s) => ({ ...acc, [s.seat_id]: s }), {})
          : data.sessions;
        setSessions(sessMap);
      }
      if (data.logs) setLogs(data.logs);
      if (data.timestamp) setLastSync(data.timestamp);
    } catch (err) {
      console.error('Backend sync error:', err);
    }
  };

  const fetchStudentsList = async () => {
    try {
      const response = await fetch(`${API_BASE}/manage_students.php`);
      if (response.ok) {
        const data = await response.json();
        if (data.students) setStudentsList(data.students);
      }
    } catch (err) {
      console.error('Failed to load students:', err);
    }
  };

  useEffect(() => {
    fetchDashboardState();
    fetchStudentsList();

    // Connect to Layer-4 WebSocket Server for instant sub-50ms state updates
    const connectWs = () => {
      try {
        const ws = new WebSocket(WS_URL);
        wsRef.current = ws;

        ws.onopen = () => setWsConnected(true);
        ws.onclose = () => {
          setWsConnected(false);
          setTimeout(connectWs, 3000);
        };
        ws.onmessage = () => {
          fetchDashboardState();
        };
      } catch (e) {
        console.error('WS Connection error:', e);
      }
    };

    connectWs();

    // Fallback sync every 3 seconds to detect offline heartbeat timeouts (>20s)
    const interval = setInterval(fetchDashboardState, 3000);
    return () => {
      clearInterval(interval);
      if (wsRef.current) wsRef.current.close();
    };
  }, []);

  const handleSeatAction = async (seatId: string, action: 'forgive' | 'clear') => {
    await fetch(`${API_BASE}/reset_session.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ seat_id: seatId, action })
    });
    fetchDashboardState();
  };

  const handleExport = (format: 'csv' | 'html') => {
    setExportLoading(format);
    const url = `${API_BASE}/export_report.php?format=${format}&lab=${encodeURIComponent(labName)}`;
    window.open(url, '_blank');
    setTimeout(() => setExportLoading(null), 1500);
  };

  // Register new student handler
  const handleRegisterStudent = async (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    setRegMsg('');
    setRegError('');

    if (!regRoll.trim() || !regName.trim()) {
      setRegError('Please provide both Hall Ticket Number and Student Name.');
      return;
    }

    setRegLoading(true);
    try {
      const res = await fetch(`${API_BASE}/manage_students.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          roll_number: regRoll.trim().toUpperCase(),
          name: regName.trim()
        })
      });

      const data = await res.json();
      if (res.ok && data.success) {
        setRegMsg(`✓ Student ${regRoll.trim().toUpperCase()} (${regName.trim()}) registered successfully!`);
        setRegRoll('');
        setRegName('');
        fetchStudentsList();
        fetchDashboardState();
      } else {
        setRegError(data.error || 'Failed to register student.');
      }
    } catch (err) {
      setRegError('Failed to communicate with server.');
    } finally {
      setRegLoading(false);
    }
  };

  // Seed default 30 roster
  const handleSeedRoster = async () => {
    setRegLoading(true);
    setRegMsg('');
    setRegError('');
    try {
      const res = await fetch(`${API_BASE}/manage_students.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'seed_roster' })
      });
      const data = await res.json();
      if (res.ok) {
        setRegMsg('✓ All 30 students seeded into database successfully!');
        fetchStudentsList();
        fetchDashboardState();
      }
    } catch (e) {
      setRegError('Seeding failed.');
    } finally {
      setRegLoading(false);
    }
  };

  // Delete student
  const handleDeleteStudent = async (roll: string) => {
    if (!confirm(`Are you sure you want to remove student ${roll} from the database?`)) return;
    try {
      await fetch(`${API_BASE}/manage_students.php`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ roll_number: roll })
      });
      fetchStudentsList();
      fetchDashboardState();
    } catch (e) {
      console.error(e);
    }
  };

  const activeList = Object.values(sessions);
  const focusedCount = activeList.filter(s => s.computed_status === 'active').length;
  const distractedCount = activeList.filter(s => s.computed_status === 'distracted').length;
  const spoofedCount = activeList.filter(s => s.computed_status === 'spoofed').length;
  const avgRtt = activeList.length
    ? Math.round(activeList.reduce((acc, s) => acc + Number(s.rtt_ms || 0), 0) / activeList.length)
    : 0;

  const inspected = sessions[selectedSeat];

  const getStatusColor = (status?: string) => {
    switch (status) {
      case 'active': return '#16a34a';     // Green
      case 'distracted': return '#dc2626'; // Red
      case 'offline': return '#ca8a04';    // Yellow
      case 'spoofed': return '#9333ea';    // Purple
      default: return '#1e293b';           // Empty Seat
    }
  };

  const filteredStudents = studentsList.filter(s => {
    const q = searchQuery.toLowerCase();
    return s.roll_number.toLowerCase().includes(q) || s.name.toLowerCase().includes(q);
  });

  return (
    <div style={{ background: '#090d16', color: '#f8fafc', minHeight: '100vh', padding: '1.5rem', fontFamily: 'system-ui, sans-serif' }}>
      {/* Top Command Header */}
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', borderBottom: '1px solid #1e293b', paddingBottom: '1rem', marginBottom: '1.5rem', flexWrap: 'wrap', gap: '1rem' }}>
        <div>
          <h1 style={{ margin: 0, fontSize: '1.5rem', fontWeight: 800 }}>LAN Lab Focus & OSI Telemetry Command Center</h1>
          <p style={{ margin: '4px 0 0', color: '#94a3b8', fontSize: '0.88rem' }}>
            Layer-2 ARP MAC Binding • Layer-3 IP Validation • Layer-4 WebSocket Stream ({wsConnected ? '🟢 WS CONNECTED' : '🟡 HTTP POLLING'})
          </p>
        </div>

        {/* Toolbar */}
        <div style={{ display: 'flex', gap: '0.6rem', alignItems: 'center', flexWrap: 'wrap', justifyContent: 'flex-end' }}>
          <span style={{ fontSize: '0.85rem', color: '#94a3b8', whiteSpace: 'nowrap' }}>Last Sync: {lastSync}</span>

          {/* Student Registration Modal Trigger */}
          <button
            onClick={() => { setShowRegistry(true); fetchStudentsList(); }}
            style={{
              background: 'linear-gradient(135deg, #4f46e5, #4338ca)',
              color: '#fff', border: 'none',
              padding: '8px 14px', borderRadius: '8px', cursor: 'pointer',
              fontWeight: 700, fontSize: '0.82rem', display: 'flex', alignItems: 'center', gap: '6px',
              boxShadow: '0 2px 8px rgba(79, 70, 229, 0.4)'
            }}
          >
            🎓 Register Students ({studentsList.length})
          </button>

          {/* Lab name tag — stamped on exported reports */}
          <input
            value={labName}
            onChange={e => setLabName(e.target.value)}
            placeholder="Lab / Period label"
            title="This label appears on exported CSV / PDF reports"
            style={{
              background: '#1e293b', color: '#f8fafc', border: '1px solid #334155',
              borderRadius: '8px', padding: '6px 10px', fontSize: '0.82rem',
              width: '170px', outline: 'none'
            }}
          />

          {/* CSV Export */}
          <button
            onClick={() => handleExport('csv')}
            disabled={exportLoading === 'csv'}
            title="Download attendance + violation log as a CSV spreadsheet"
            style={{
              background: '#065f46', color: '#fff', border: 'none',
              padding: '8px 13px', borderRadius: '8px', cursor: 'pointer',
              fontWeight: 600, fontSize: '0.82rem', opacity: exportLoading === 'csv' ? 0.6 : 1,
              display: 'flex', alignItems: 'center', gap: '5px'
            }}
          >
            {exportLoading === 'csv' ? '⏳' : '⬇'} CSV
          </button>

          {/* HTML → Print/PDF Export */}
          <button
            onClick={() => handleExport('html')}
            disabled={exportLoading === 'html'}
            title="Open a print-ready HTML report — use browser Print → Save as PDF"
            style={{
              background: '#1e3a5f', color: '#fff', border: 'none',
              padding: '8px 13px', borderRadius: '8px', cursor: 'pointer',
              fontWeight: 600, fontSize: '0.82rem', opacity: exportLoading === 'html' ? 0.6 : 1,
              display: 'flex', alignItems: 'center', gap: '5px'
            }}
          >
            {exportLoading === 'html' ? '⏳' : '🖨'} PDF
          </button>

          {/* Print QR codes for all 30 desks */}
          <button
            onClick={() => window.open(`${API_BASE}/print_qrcodes.html`, '_blank')}
            title="View and print all 30 desk QR codes to tape on computer monitors"
            style={{
              background: '#047857', color: '#fff', border: 'none',
              padding: '8px 13px', borderRadius: '8px', cursor: 'pointer',
              fontWeight: 700, fontSize: '0.82rem', display: 'flex', alignItems: 'center', gap: '5px'
            }}
          >
            🖨 Print QR Codes
          </button>

          {/* Start New Session */}
          <button
            onClick={() => {
              if (confirm('Start a fresh lab session? This clears all previous active logins and logs.')) {
                handleSeatAction('ALL', 'clear');
              }
            }}
            title="Wipe previous session logins and start completely fresh"
            style={{
              background: '#b91c1c', color: '#fff', border: 'none',
              padding: '8px 14px', borderRadius: '8px', cursor: 'pointer', fontWeight: 700, fontSize: '0.82rem'
            }}
          >
            ⚡ Start New Session
          </button>
        </div>
      </div>

      {/* KPI Network Telemetry Bar */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '1rem', marginBottom: '1.5rem' }}>
        <div style={{ background: '#1e293b', padding: '1rem', borderRadius: '10px', borderLeft: '4px solid #3b82f6' }}>
          <div style={{ fontSize: '0.75rem', color: '#94a3b8', fontWeight: 700 }}>CHECKED-IN NODES</div>
          <div style={{ fontSize: '1.6rem', fontWeight: 800 }}>{activeList.length} / 30</div>
        </div>
        <div style={{ background: '#1e293b', padding: '1rem', borderRadius: '10px', borderLeft: '4px solid #22c55e' }}>
          <div style={{ fontSize: '0.75rem', color: '#94a3b8', fontWeight: 700 }}>FOCUSED (LOCKED)</div>
          <div style={{ fontSize: '1.6rem', fontWeight: 800, color: '#4ade80' }}>{focusedCount}</div>
        </div>
        <div style={{ background: '#1e293b', padding: '1rem', borderRadius: '10px', borderLeft: '4px solid #ef4444' }}>
          <div style={{ fontSize: '0.75rem', color: '#94a3b8', fontWeight: 700 }}>DISTRACTED ALERTS</div>
          <div style={{ fontSize: '1.6rem', fontWeight: 800, color: '#f87171' }}>{distractedCount}</div>
        </div>
        <div style={{ background: '#1e293b', padding: '1rem', borderRadius: '10px', borderLeft: '4px solid #a855f7' }}>
          <div style={{ fontSize: '0.75rem', color: '#94a3b8', fontWeight: 700 }}>L2/L3 SPOOF ALERTS</div>
          <div style={{ fontSize: '1.6rem', fontWeight: 800, color: '#c084fc' }}>{spoofedCount}</div>
        </div>
        <div style={{ background: '#1e293b', padding: '1rem', borderRadius: '10px', borderLeft: '4px solid #06b6d4' }}>
          <div style={{ fontSize: '0.75rem', color: '#94a3b8', fontWeight: 700 }}>AVG LAN RTT (PING)</div>
          <div style={{ fontSize: '1.6rem', fontWeight: 800, color: '#22d3ee' }}>{avgRtt} ms</div>
        </div>
      </div>

      {/* Main Split View: Seating Grid + OSI Node Inspector */}
      <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 2fr) minmax(320px, 1fr)', gap: '1.5rem' }}>
        {/* Left: 5x6 Lab Seating Grid */}
        <div style={{ background: '#111827', border: '1px solid #1e293b', borderRadius: '12px', padding: '1.25rem' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '1rem', flexWrap: 'wrap', gap: '8px' }}>
            <h3 style={{ margin: 0, fontSize: '1.1rem' }}>Physical Lab Topology (30 Terminals)</h3>
            <div style={{ display: 'flex', gap: '12px', fontSize: '0.8rem', flexWrap: 'wrap' }}>
              <span>🟢 Focused</span>
              <span>🔴 Distracted</span>
              <span>🟡 Timeout (&gt;20s)</span>
              <span>🟣 MAC/IP Spoof</span>
            </div>
          </div>

          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(6, 1fr)', gap: '12px' }}>
            {ALL_SEATS.map(seatId => {
              const session = sessions[seatId];
              const bg = getStatusColor(session?.computed_status);
              const isSelected = selectedSeat === seatId;
              const studentDisplayName = session?.student_name || 'EMPTY';

              return (
                <div
                  key={seatId}
                  onClick={() => setSelectedSeat(seatId)}
                  title={session ? `${session.student_name} (${session.roll_number})` : `Seat ${seatId} Empty`}
                  style={{
                    background: bg,
                    border: isSelected ? '2px solid #fff' : '1px solid #334155',
                    borderRadius: '10px',
                    padding: '10px 8px',
                    textAlign: 'center',
                    cursor: 'pointer',
                    minHeight: '96px',
                    display: 'flex',
                    flexDirection: 'column',
                    justifyContent: 'space-between',
                    transition: 'transform 0.1s, box-shadow 0.2s',
                    boxShadow: isSelected ? '0 0 15px rgba(255,255,255,0.35)' : 'none'
                  }}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: '0.72rem', fontWeight: 800 }}>
                    <span style={{ background: 'rgba(0,0,0,0.35)', padding: '1px 6px', borderRadius: '4px' }}>{seatId}</span>
                    {session && <span>{session.rtt_ms}ms</span>}
                  </div>

                  {/* Prominent Student Name in Center */}
                  <div style={{
                    fontWeight: 800,
                    fontSize: '0.86rem',
                    margin: '4px 0',
                    overflow: 'hidden',
                    textOverflow: 'ellipsis',
                    whiteSpace: 'nowrap',
                    color: session ? '#ffffff' : '#94a3b8'
                  }}>
                    {studentDisplayName}
                  </div>

                  {/* Hall ticket / Roll No at bottom */}
                  <div style={{
                    fontSize: '0.68rem',
                    opacity: 0.9,
                    fontFamily: 'monospace',
                    overflow: 'hidden',
                    textOverflow: 'ellipsis',
                    whiteSpace: 'nowrap'
                  }}>
                    {session ? session.roll_number : 'No Carrier'}
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        {/* Right: OSI Layer Node Inspector */}
        <div style={{ background: '#111827', border: '1px solid #1e293b', borderRadius: '12px', padding: '1.25rem' }}>
          <h3 style={{ marginTop: 0, borderBottom: '1px solid #1e293b', paddingBottom: '0.75rem', fontSize: '1.1rem' }}>
            OSI Node Inspector — Seat {selectedSeat}
          </h3>

          {!inspected ? (
            <p style={{ color: '#64748b', fontSize: '0.9rem', lineHeight: '1.6' }}>
              No active mobile client bound to Seat <strong>{selectedSeat}</strong>. Scan the desk QR code or run simulator to initialize handshake.
            </p>
          ) : (
            <div style={{ fontSize: '0.9rem', lineHeight: '1.8' }}>
              {/* Student Highlight Profile Card */}
              <div style={{
                background: 'linear-gradient(135deg, rgba(30, 41, 59, 0.9), rgba(15, 23, 42, 0.9))',
                border: '1px solid #334155',
                borderRadius: '10px',
                padding: '12px',
                marginBottom: '1rem',
                display: 'flex',
                alignItems: 'center',
                gap: '12px'
              }}>
                <div style={{
                  width: '42px', height: '42px', borderRadius: '50%',
                  background: '#3b82f6', color: '#fff',
                  display: 'flex', alignItems: 'center', justifyContent: 'center',
                  fontWeight: 800, fontSize: '1rem'
                }}>
                  {inspected.student_name ? inspected.student_name.charAt(0) : 'S'}
                </div>
                <div>
                  <div style={{ fontWeight: 800, fontSize: '1.05rem', color: '#fff' }}>
                    {inspected.student_name}
                  </div>
                  <div style={{ fontSize: '0.78rem', color: '#38bdf8', fontFamily: 'monospace' }}>
                    HT No: {inspected.roll_number}
                  </div>
                </div>
              </div>

              <div><strong>Session State:</strong> <span style={{ textTransform: 'uppercase', fontWeight: 800, color: getStatusColor(inspected.computed_status) }}>{inspected.computed_status}</span></div>
              <hr style={{ borderColor: '#1e293b', margin: '0.75rem 0' }} />
              <div><strong>[Layer 7] Distraction Count:</strong> {inspected.distraction_count} violations</div>
              <div><strong>[Layer 4] Packet Seq #:</strong> #{inspected.seq_num} (RTT: {inspected.rtt_ms} ms)</div>
              <div><strong>[Layer 3] Bound IPv4:</strong> <code style={{ background: '#0b0f19', padding: '2px 6px', borderRadius: '4px' }}>{inspected.ip_address}</code></div>
              <div><strong>[Layer 2] Bound ARP MAC:</strong> <code style={{ background: '#0b0f19', padding: '2px 6px', borderRadius: '4px' }}>{inspected.mac_address}</code></div>
              <div><strong>Last Keep-Alive:</strong> {inspected.seconds_since_ping}s ago</div>

              {inspected.spoof_alert === 1 && (
                <div style={{ background: '#581c87', border: '1px solid #a855f7', padding: '10px', borderRadius: '8px', marginTop: '10px', fontSize: '0.82rem' }}>
                  <strong>⚠️ SECURITY ALERT:</strong> {inspected.spoof_reason}
                </div>
              )}

              <div style={{ display: 'flex', gap: '10px', marginTop: '1.25rem' }}>
                <button
                  onClick={() => handleSeatAction(selectedSeat, 'forgive')}
                  style={{ flex: 1, background: '#16a34a', color: '#fff', border: 'none', padding: '10px', borderRadius: '8px', cursor: 'pointer', fontWeight: 700 }}
                >
                  Clear Alert
                </button>
                <button
                  onClick={() => handleSeatAction(selectedSeat, 'clear')}
                  style={{ flex: 1, background: '#dc2626', color: '#fff', border: 'none', padding: '10px', borderRadius: '8px', cursor: 'pointer', fontWeight: 700 }}
                >
                  Disconnect Node
                </button>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Bottom: Live Network Packet & Event Sniffer Console */}
      <div style={{ marginTop: '1.5rem', background: '#050811', border: '1px solid #1e293b', borderRadius: '12px', padding: '1rem', fontFamily: 'monospace' }}>
        <div style={{ fontSize: '0.8rem', color: '#38bdf8', marginBottom: '0.5rem', fontWeight: 700 }}>
          LIVE LAN PACKET & VIOLATION SNIFFER LOG
        </div>
        <div style={{ maxHeight: '160px', overflowY: 'auto', fontSize: '0.8rem', lineHeight: '1.6' }}>
          {logs.length === 0 ? (
            <div style={{ color: '#475569' }}>Listening for incoming mobile check-in frames on port 8080 / 8765...</div>
          ) : (
            logs.map(log => (
              <div key={log.id} style={{ borderBottom: '1px solid #0f172a', padding: '3px 0' }}>
                <span style={{ color: '#64748b' }}>[{log.created_at}]</span>{' '}
                <span style={{
                  color: log.event_type === 'SPOOF_ALERT' ? '#c084fc' :
                         log.event_type === 'PROXY_ATTEMPT' ? '#fb923c' :
                         log.event_type === 'SEAT_COLLISION' ? '#f59e0b' :
                         log.event_type === 'FOCUS_LOST' ? '#f87171' : '#4ade80',
                  fontWeight: 700
                }}>
                  [{log.event_type}]
                </span>{' '}
                Seat <strong>{log.seat_id}</strong> ({log.roll_number}) | SRC_IP: {log.ip_address} | SRC_MAC: {log.mac_address} → {log.details}
              </div>
            ))
          )}
        </div>
      </div>

      {/* ── Student Registry Modal ───────────────────────────────────────── */}
      {showRegistry && (
        <div
          onClick={(e) => { if ((e.target as HTMLElement).id === 'modalBackdrop') setShowRegistry(false); }}
          id="modalBackdrop"
          style={{
            position: 'fixed', top: 0, left: 0, right: 0, bottom: 0,
            background: 'rgba(0, 0, 0, 0.75)', backdropFilter: 'blur(6px)',
            display: 'flex', justifyContent: 'center', alignItems: 'center',
            zIndex: 1000, padding: '1rem'
          }}
        >
          <div style={{
            background: '#111827', border: '1px solid #334155', borderRadius: '16px',
            width: '100%', maxWidth: '680px', maxHeight: '90vh',
            display: 'flex', flexDirection: 'column', boxShadow: '0 20px 40px rgba(0,0,0,0.8)',
            overflow: 'hidden'
          }}>
            {/* Modal Header */}
            <div style={{ padding: '16px 20px', borderBottom: '1px solid #334155', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                <span style={{ fontSize: '1.3rem' }}>🎓</span>
                <h2 style={{ margin: 0, fontSize: '1.25rem', fontWeight: 800 }}>Student Master Registry</h2>
                <span style={{ background: '#3b82f6', color: '#fff', fontSize: '0.75rem', fontWeight: 700, padding: '2px 8px', borderRadius: '9999px' }}>
                  {studentsList.length} Enrolled
                </span>
              </div>
              <button
                onClick={() => setShowRegistry(false)}
                style={{ background: 'transparent', border: 'none', color: '#94a3b8', fontSize: '1.3rem', cursor: 'pointer', padding: '4px 8px' }}
              >
                ✕
              </button>
            </div>

            <div style={{ padding: '20px', overflowY: 'auto' }}>
              {/* Registration Form */}
              <div style={{ background: '#1e293b', padding: '16px', borderRadius: '12px', marginBottom: '20px', border: '1px solid #334155' }}>
                <div style={{ fontWeight: 700, fontSize: '0.9rem', marginBottom: '12px', color: '#38bdf8' }}>
                  + Register New Student
                </div>
                
                <form onSubmit={handleRegisterStudent} style={{ display: 'grid', gridTemplateColumns: '1fr 1.5fr auto', gap: '10px' }}>
                  <div>
                    <input
                      placeholder="Hall Ticket / Roll #"
                      value={regRoll}
                      onChange={e => setRegRoll(e.target.value)}
                      style={{
                        width: '100%', padding: '10px 12px', background: '#0b0f19', border: '1px solid #475569',
                        borderRadius: '8px', color: '#fff', fontSize: '0.88rem'
                      }}
                    />
                  </div>
                  <div>
                    <input
                      placeholder="Student Full Name"
                      value={regName}
                      onChange={e => setRegName(e.target.value)}
                      style={{
                        width: '100%', padding: '10px 12px', background: '#0b0f19', border: '1px solid #475569',
                        borderRadius: '8px', color: '#fff', fontSize: '0.88rem'
                      }}
                    />
                  </div>
                  <button
                    type="submit"
                    disabled={regLoading}
                    style={{
                      background: '#2563eb', color: '#fff', border: 'none',
                      padding: '10px 16px', borderRadius: '8px', fontWeight: 700, cursor: 'pointer', fontSize: '0.88rem'
                    }}
                  >
                    {regLoading ? 'Saving...' : 'Add Student'}
                  </button>
                </form>

                {regMsg && <div style={{ marginTop: '10px', color: '#4ade80', fontSize: '0.85rem', fontWeight: 600 }}>{regMsg}</div>}
                {regError && <div style={{ marginTop: '10px', color: '#f87171', fontSize: '0.85rem', fontWeight: 600 }}>{regError}</div>}

                {/* Quick Seed Button */}
                <div style={{ marginTop: '12px', paddingTop: '10px', borderTop: '1px solid #334155', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                  <span style={{ fontSize: '0.78rem', color: '#94a3b8' }}>Need to prep for full 30-student lab?</span>
                  <button
                    type="button"
                    onClick={handleSeedRoster}
                    disabled={regLoading}
                    style={{
                      background: 'rgba(59, 130, 246, 0.15)', border: '1px solid #3b82f6', color: '#60a5fa',
                      padding: '4px 10px', borderRadius: '6px', fontSize: '0.75rem', fontWeight: 600, cursor: 'pointer'
                    }}
                  >
                    ⚡ Seed Default 30 Roster
                  </button>
                </div>
              </div>

              {/* Search Bar */}
              <div style={{ marginBottom: '12px' }}>
                <input
                  placeholder="🔍 Search enrolled students by name or roll number..."
                  value={searchQuery}
                  onChange={e => setSearchQuery(e.target.value)}
                  style={{
                    width: '100%', padding: '10px 14px', background: '#0b0f19', border: '1px solid #334155',
                    borderRadius: '8px', color: '#fff', fontSize: '0.88rem'
                  }}
                />
              </div>

              {/* Registered Students Table */}
              <div style={{ border: '1px solid #334155', borderRadius: '10px', overflow: 'hidden' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '0.85rem', textAlign: 'left' }}>
                  <thead>
                    <tr style={{ background: '#1e293b', color: '#94a3b8', borderBottom: '1px solid #334155' }}>
                      <th style={{ padding: '10px 12px' }}>Hall Ticket #</th>
                      <th style={{ padding: '10px 12px' }}>Student Name</th>
                      <th style={{ padding: '10px 12px' }}>Lab Status</th>
                      <th style={{ padding: '10px 12px', textAlign: 'right' }}>Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    {filteredStudents.length === 0 ? (
                      <tr>
                        <td colSpan={4} style={{ padding: '20px', textAlign: 'center', color: '#64748b' }}>
                          No registered students match your query.
                        </td>
                      </tr>
                    ) : (
                      filteredStudents.map(st => (
                        <tr key={st.roll_number} style={{ borderBottom: '1px solid #1f293d' }}>
                          <td style={{ padding: '10px 12px', fontFamily: 'monospace', fontWeight: 700, color: '#38bdf8' }}>
                            {st.roll_number}
                          </td>
                          <td style={{ padding: '10px 12px', fontWeight: 600 }}>
                            {st.name}
                          </td>
                          <td style={{ padding: '10px 12px' }}>
                            {st.seat_id ? (
                              <span style={{
                                background: st.status === 'active' ? '#14532d' : '#7f1d1d',
                                color: st.status === 'active' ? '#4ade80' : '#fca5a5',
                                padding: '2px 8px', borderRadius: '4px', fontSize: '0.75rem', fontWeight: 700
                              }}>
                                Seat {st.seat_id} ({st.status})
                              </span>
                            ) : (
                              <span style={{ color: '#64748b', fontSize: '0.75rem' }}>Not in Lab</span>
                            )}
                          </td>
                          <td style={{ padding: '10px 12px', textAlign: 'right' }}>
                            {st.seat_id && (
                              <button
                                onClick={async () => {
                                  await handleSeatAction(st.seat_id!, 'clear');
                                  fetchStudentsList();
                                }}
                                title="Release student seat session"
                                style={{
                                  background: '#334155', border: '1px solid #475569', color: '#e2e8f0',
                                  padding: '3px 8px', borderRadius: '6px', fontSize: '0.75rem', cursor: 'pointer', marginRight: '6px'
                                }}
                              >
                                Free Seat
                              </button>
                            )}
                            <button
                              onClick={() => handleDeleteStudent(st.roll_number)}
                              title="Delete student from registry"
                              style={{
                                background: 'transparent', border: '1px solid #dc2626', color: '#f87171',
                                padding: '3px 8px', borderRadius: '6px', fontSize: '0.75rem', cursor: 'pointer'
                              }}
                            >
                              Remove
                            </button>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            {/* Modal Footer */}
            <div style={{ padding: '12px 20px', borderTop: '1px solid #334155', background: '#0b0f19', display: 'flex', justifyContent: 'flex-end' }}>
              <button
                onClick={() => setShowRegistry(false)}
                style={{
                  background: '#334155', color: '#fff', border: 'none',
                  padding: '8px 16px', borderRadius: '8px', cursor: 'pointer', fontWeight: 600, fontSize: '0.85rem'
                }}
              >
                Done
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}