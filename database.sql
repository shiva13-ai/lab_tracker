CREATE DATABASE IF NOT EXISTS lab_tracker;
USE lab_tracker;

-- 1. Student Master Table
CREATE TABLE IF NOT EXISTS students (
    roll_number VARCHAR(20) PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);

-- Seed sample students for testing (30 seats)
INSERT IGNORE INTO students (roll_number, name) VALUES
('21X01A0501', 'Aarav Sharma'),
('21X01A0502', 'Diya Patel'),
('21X01A0503', 'Rohan Verma'),
('21X01A0504', 'Sneha Reddy'),
('21X01A0505', 'Vikram Nair'),
('21X01A0506', 'Ananya Iyer'),
('21X01A0507', 'Karthik Raj'),
('21X01A0508', 'Priya Menon'),
('21X01A0509', 'Arjun Bose'),
('21X01A0510', 'Kavya Krishnan'),
('21X01A0511', 'Rahul Gupta'),
('21X01A0512', 'Meera Nambiar'),
('21X01A0513', 'Siddharth Joshi'),
('21X01A0514', 'Lakshmi Pillai'),
('21X01A0515', 'Aditya Singh'),
('21X01A0516', 'Pooja Sharma'),
('21X01A0517', 'Nikhil Das'),
('21X01A0518', 'Divya Rao'),
('21X01A0519', 'Suresh Kumar'),
('21X01A0520', 'Ritu Agarwal'),
('21X01A0521', 'Vivek Tiwari'),
('21X01A0522', 'Nandini Patil'),
('21X01A0523', 'Harish Yadav'),
('21X01A0524', 'Shreya Sinha'),
('21X01A0525', 'Manish Chopra'),
('21X01A0526', 'Anjali Seth'),
('21X01A0527', 'Deepak Verma'),
('21X01A0528', 'Smitha Nair'),
('21X01A0529', 'Rajesh Kumar'),
('21X01A0530', 'Tanvi Mehta');

-- 2. Active Lab Sessions with OSI Layer 2/3/4 Network Telemetry
CREATE TABLE IF NOT EXISTS active_sessions (
    seat_id VARCHAR(10) PRIMARY KEY,
    roll_number VARCHAR(20) NOT NULL,
    status ENUM('active', 'distracted', 'offline', 'spoofed') DEFAULT 'active',
    ip_address VARCHAR(45) NOT NULL,          -- Layer 3: IPv4/IPv6 Address
    mac_address VARCHAR(40) DEFAULT 'UNRESOLVED', -- Layer 2: Physical MAC from ARP Table
    rtt_ms INT DEFAULT 0,                     -- Layer 4/7: Round-Trip Time in ms
    seq_num INT DEFAULT 1,                    -- Packet Sequence Number
    distraction_count INT DEFAULT 0,          -- Total times student switched apps
    last_distraction_reason VARCHAR(255) DEFAULT NULL, -- What student did when distracted
    spoof_alert TINYINT(1) DEFAULT 0,         -- 1 if IP/MAC changed mid-session
    spoof_reason VARCHAR(255) DEFAULT NULL,
    last_heartbeat TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 3. Live Packet / Event Log for Lecturer Sniffer Console
CREATE TABLE IF NOT EXISTS network_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    seat_id VARCHAR(10),
    roll_number VARCHAR(20),
    ip_address VARCHAR(45),
    mac_address VARCHAR(40),
    event_type VARCHAR(50),
    details VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);