# C:\xampp\htdocs\lab_tracker\ws_server.py
import asyncio
import json
import websockets
from datetime import datetime

CONNECTED_CLIENTS = set()

async def handler(websocket):
    CONNECTED_CLIENTS.add(websocket)
    client_ip = websocket.remote_address[0] if websocket.remote_address else "Unknown"
    print(f"[{datetime.now().strftime('%H:%M:%S')}] TCP/WS Handshake Established: {client_ip} (Total: {len(CONNECTED_CLIENTS)})")
    
    try:
        async for message in websocket:
            data = json.loads(message)
            data['ws_relay_timestamp'] = datetime.now().strftime('%H:%M:%S.%f')[:-3]
            data['source_ip'] = client_ip
            
            # Broadcast real-time state transition to all connected Lecturer Dashboards immediately
            websockets.broadcast(CONNECTED_CLIENTS, json.dumps(data))
    except websockets.exceptions.ConnectionClosed:
        pass
    finally:
        CONNECTED_CLIENTS.remove(websocket)
        print(f"[{datetime.now().strftime('%H:%M:%S')}] TCP Socket Closed: {client_ip}")

async def main():
    print("====================================================")
    print(" LAYER-4 WEBSOCKET SERVER RUNNING ON PORT 8765")
    print(" Full-Duplex TCP Broadcast Active (<50ms Latency)")
    print("====================================================")
    async with websockets.serve(handler, "0.0.0.0", 8765):
        await asyncio.Future()  # run forever

if __name__ == "__main__":
    asyncio.run(main())