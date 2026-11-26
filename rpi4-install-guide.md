# FullPageOS Kiosk Master Build Guide: PozarniPoplach.cz

This document contains the complete sequence of commands and configurations required to build, optimize, and clone the production-ready 24/7 Raspberry Pi kiosk (`version_3_master.img`) from a FullPageOS (Debian Bookworm) installation.

---

## Phase 1: System Updates, Czech Locale & Freeing Network Ports

Update the OS, kernel, and bootloader, compile the Czech UTF-8 locale (so Chromium does not fall back to English/C locale), and disable default services that conflict with the captive portal.

```bash
# 1. Update OS packages, Chromium, and Raspberry Pi EEPROM firmware
sudo apt update
sudo apt full-upgrade -y
sudo apt autoremove -y && sudo apt clean
sudo rpi-eeprom-update -a

# 2. Generate Czech locale (cs_CZ.UTF-8)
sudo sed -i 's/^# *\(cs_CZ.UTF-8 UTF-8\)/\1/' /etc/locale.gen
sudo locale-gen

# 3. Stop and disable the default web server (frees Port 80 for WiFi Connect)
sudo systemctl stop lighttpd
sudo systemctl disable lighttpd

# 4. Stop and disable system-wide dnsmasq service if active (frees Port 53/67)
sudo systemctl stop dnsmasq 2>/dev/null || true
sudo systemctl disable dnsmasq 2>/dev/null || true
sudo killall -9 dnsmasq 2>/dev/null || true
```

---

## Phase 2: SD Card Wear Protection & Hardware Watchdog

Move temporary caches (`/tmp`) and systemd journals into RAM (`tmpfs`) to prevent SD card wear during 24/7 operation, and enable the hardware watchdog so the Pi automatically resets if the kernel or system ever freezes.

```bash
# 1. Mount /tmp as a 256 MB RAM disk (tmpfs) in /etc/fstab
grep -q ' /tmp ' /etc/fstab || echo 'tmpfs           /tmp            tmpfs   defaults,noatime,nosuid,nodev,size=256M   0       0' | sudo tee -a /etc/fstab

# 2. Configure systemd-journald to store logs in RAM (/run/log/journal) instead of the SD card
sudo mkdir -p /etc/systemd/journald.conf.d
sudo tee /etc/systemd/journald.conf.d/volatile.conf >/dev/null << 'EOF'
[Journal]
Storage=volatile
RuntimeMaxUse=32M
EOF
sudo rm -rf /var/log/journal

# 3. Enable the Raspberry Pi hardware watchdog (auto-reset after 15s system hang)
sudo mkdir -p /etc/systemd/system.conf.d
sudo tee /etc/systemd/system.conf.d/watchdog.conf >/dev/null << 'EOF'
[Manager]
RuntimeWatchdogSec=15s
RebootWatchdogSec=2min
EOF
```

---

## Phase 3: Instant Offline Boot & Local Smart Loader (`offline.html`)

Configure the OS to boot immediately into Chromium without waiting for network connectivity, displaying a local Czech setup screen that polls `https://alarm.pozarnipoplach.cz` and redirects automatically as soon as internet access is available.

### 1. Disable Boot-Time Network Wait Blocks

```bash
sudo systemctl disable NetworkManager-wait-online.service
sudo systemctl mask NetworkManager-wait-online.service
sudo systemctl disable systemd-networkd-wait-online.service
sudo systemctl mask systemd-networkd-wait-online.service

# Bypass FullPageOS built-in HTTP connectivity wait loop
echo "disabled" | sudo tee /boot/firmware/check_for_httpd >/dev/null

# Point FullPageOS boot URL to the local smart loader
echo "file:///home/pi/offline.html" | sudo tee /boot/firmware/fullpageos.txt >/dev/null
```

### 2. Create `/home/pi/offline.html`

```bash
cat << 'EOF' > /home/pi/offline.html
<!DOCTYPE html>
<html lang="cs" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zařízení Offline</title>
    <style>
        :root {
            --surface: #09151a;
            --on-surface: #d7e4ec;
            --primary: #F80000;
            --secondary: #FFD400;
            --tertiary: #c6c6c7;
            --surface-container-high: #202c32;
            --outline-variant: #5b403d;
        }

        * {
            box-sizing: border-box;
            border-radius: 0 !important;
        }

        body {
            background-color: var(--surface);
            color: var(--on-surface);
            font-family: "Public Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            overflow: hidden;
            text-transform: uppercase;
        }

        .container {
            position: relative;
            max-width: 700px;
            width: 90%;
            background-color: var(--surface-container-high);
            padding: 4rem 3rem;
            border-top: 10px solid var(--secondary);
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7);
            z-index: 10;
        }

        .error-icon {
            color: var(--primary);
            font-size: 6rem;
            margin-bottom: 2rem;
            font-weight: 900;
            line-height: 1;
        }

        h1 {
            font-size: 3.5rem;
            font-weight: 900;
            margin: 0 0 1rem 0;
            letter-spacing: -0.05em;
            line-height: 0.9;
        }

        p {
            font-size: 1.1rem;
            line-height: 1.6;
            margin-bottom: 2rem;
            font-weight: 300;
            letter-spacing: 0.1em;
            color: var(--tertiary);
        }

        .instruction-box {
            text-align: left;
            margin: 2.5rem 0;
            padding: 2.5rem;
            background: rgba(0, 0, 0, 0.3);
            border-left: 6px solid var(--secondary);
        }

        .instruction-step {
            margin-bottom: 1.5rem;
        }

        .instruction-step:last-child {
            margin-bottom: 0;
        }

        .step-number {
            color: var(--secondary);
            font-weight: 900;
            margin-right: 0.5rem;
        }

        .highlight {
            color: var(--secondary);
            font-weight: 900;
            background: rgba(255, 212, 0, 0.1);
            padding: 0 0.4rem;
            display: inline-block;
        }

        .footer {
            position: fixed;
            bottom: 3rem;
            font-size: 0.7rem;
            letter-spacing: 0.4em;
            color: var(--tertiary);
            opacity: 0.3;
            font-weight: 900;
        }

        @media (max-height: 600px) {
            .container { padding: 2rem; }
            h1 { font-size: 2.5rem; }
            .error-icon { font-size: 4rem; margin-bottom: 1rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="error-icon">⚠</div>
        <h1>Zařízení je offline</h1>
        <p>Připojte zařízení k internetu pomocí síťového (ethernet) kabelu nebo vyberte WiFi síť pomocí mobilního telefonu:</p>

        <div class="instruction-box">
            <div class="instruction-step">
                <p><span class="step-number">1.</span> Na svém telefonu se připojte k WiFi síti: <br><span class="highlight">PozarniPoplach.cz</span></p>
            </div>
            <div class="instruction-step">
                <p><span class="step-number">2.</span> Počkejte na vyskakovací okno a postupujte podle pokynů k výběru Vaší WiFi a zadání hesla.</p>
            </div>
            <div class="instruction-step">
                <p><span class="step-number">3.</span> Pokud okno na telefonu samo nevyskočí, otevřete prohlížeč a přejděte na adresu: <br><span class="highlight">192.168.42.1</span></p>
            </div>
        </div>
    </div>

    <div class="footer">
        &copy; 2026 POŽÁRNÍ POPLACH — KINETIC COMMAND SYSTEM
    </div>

    <script>
        function checkConnection() {
            fetch('https://alarm.pozarnipoplach.cz/?ping=' + Date.now(), {
                mode: 'no-cors',
                cache: 'no-store'
            })
            .then(function() {
                window.location.href = 'https://alarm.pozarnipoplach.cz';
            })
            .catch(function() {
                setTimeout(checkConnection, 5000);
            });
        }

        setTimeout(checkConnection, 3000);

        window.addEventListener('online', function() {
            window.location.href = 'https://alarm.pozarnipoplach.cz';
        });
    </script>
</body>
</html>
EOF
```

---

## Phase 4: Install Balena WiFi Connect & Resilient Auto-Recovery Service

### 1. Install `wifi-connect` Binary & UI Assets

```bash
cd /tmp
wget https://github.com/balena-os/wifi-connect/releases/download/v4.4.6/wifi-connect-v4.4.6-linux-armv7hf.tar.gz
mkdir wc_extract
tar -xvzf wifi-connect-v4.4.6-linux-armv7hf.tar.gz -C wc_extract
sudo cp wc_extract/wifi-connect /usr/local/sbin/
sudo mkdir -p /usr/local/share/wifi-connect
sudo find wc_extract -type d -name "ui" -exec cp -r {} /usr/local/share/wifi-connect/ \;
rm -rf wc_extract wifi-connect-v4.4.6-linux-armv7hf.tar.gz
```

### 2. Create `/usr/local/bin/wifi-check.sh`

This script uses multi-ping verification (`8.8.8.8` and `1.1.1.1`), tolerates brief ISP hiccups when an Ethernet/Wi-Fi link is already connected, and uses `--activity-timeout 600` so the Pi automatically retries saved Wi-Fi networks if a power outage caused it to boot faster than the station's router.

```bash
sudo tee /usr/local/bin/wifi-check.sh >/dev/null << 'EOF'
#!/bin/bash

# Give NetworkManager time to initialize on boot
sleep 15

check_internet() {
    for i in 1 2 3; do
        if ping -c 1 -W 2 8.8.8.8 > /dev/null 2>&1 || ping -c 1 -W 2 1.1.1.1 > /dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done
    return 1
}

FAIL_COUNT=0

while true; do
    if check_internet; then
        FAIL_COUNT=0
        sleep 30
        continue
    fi

    FAIL_COUNT=$((FAIL_COUNT + 1))

    # If a WiFi/Ethernet link is currently active, wait up to 2 failed cycles (~45s)
    # before tearing it down, in case the router/ISP just had a momentary hiccup.
    if nmcli -t -f TYPE,STATE dev 2>/dev/null | grep -qE '^(ethernet|wifi):connected$' && [ "$FAIL_COUNT" -lt 2 ]; then
        echo "Active link present but ping failed (attempt $FAIL_COUNT). Waiting 30s before starting hotspot..."
        sleep 30
        continue
    fi

    echo "No internet detected. Starting WiFi Connect Hotspot (PozarniPoplach.cz)..."

    # Ensure no stray dnsmasq process blocks ports 53/67
    killall -9 dnsmasq 2>/dev/null || true

    # Launch captive portal (exits 0 when user configures WiFi, or after 10m inactivity so it can retry saved networks)
    /usr/local/sbin/wifi-connect \
        --portal-ssid "PozarniPoplach.cz" \
        --ui-directory /usr/local/share/wifi-connect/ui \
        --activity-timeout 600

    EXIT_CODE=$?
    if [ $EXIT_CODE -eq 0 ]; then
        echo "WiFi Connect exited cleanly. Waiting 15s for NetworkManager to settle..."
        FAIL_COUNT=0
        sleep 15
    else
        echo "WARNING: wifi-connect exited with code $EXIT_CODE. Retrying in 30s..."
        sleep 30
    fi
done
EOF
sudo chmod +x /usr/local/bin/wifi-check.sh
```

### 3. Configure & Enable `/etc/systemd/system/wifi-connect.service`

```bash
sudo tee /etc/systemd/system/wifi-connect.service >/dev/null << 'EOF'
[Unit]
Description=WiFi Connect Hotspot Fallback
After=NetworkManager.service
Wants=NetworkManager.service

[Service]
Type=simple
ExecStart=/usr/local/bin/wifi-check.sh
Restart=always
RestartSec=10
User=root
Group=root

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable wifi-connect.service
sudo systemctl start wifi-connect.service
```

---

## Phase 5: Display Mirroring, Combined Audio & Google Translate Lockdown

### 1. Force Dual-HDMI Hotplug (`1920x1080@60`) in `/boot/firmware/cmdline.txt`

Ensures both HDMI outputs remain active even if the TVs are turned on *after* the Raspberry Pi boots:

```bash
if ! grep -q "video=HDMI-A-1:" /boot/firmware/cmdline.txt; then
    sudo sed -i 's/$/ video=HDMI-A-1:1920x1080M@60D video=HDMI-A-2:1920x1080M@60D/' /boot/firmware/cmdline.txt
fi
```

### 2. Persist Combined Audio Sink (Dual HDMI + 3.5mm Analog Jack)

```bash
sudo mkdir -p /etc/pulse/default.pa.d
sudo tee /etc/pulse/default.pa.d/combine-sink.pa >/dev/null << 'EOF'
# Duplicate audio across all available outputs (HDMI-1, HDMI-2, and 3.5mm Analog / USB)
load-module module-combine-sink sink_name=combined
set-default-sink combined
EOF
```

### 3. Multi-Layer Google Translate Suppression

```bash
# Enterprise policy in both Chromium policy paths
sudo mkdir -p /etc/chromium/policies/managed /etc/chromium-browser/policies/managed
echo '{"TranslateEnabled": false}' | sudo tee \
    /etc/chromium/policies/managed/kiosk_lockdown.json \
    /etc/chromium-browser/policies/managed/kiosk_lockdown.json >/dev/null

# DNS blackhole fallback in /etc/hosts
grep -q 'translate.googleapis.com' /etc/hosts || echo -e "127.0.0.1\ttranslate.googleapis.com translate.google.com\n::1\t\ttranslate.googleapis.com translate.google.com" | sudo tee -a /etc/hosts >/dev/null
```

### 4. Configure `/opt/custompios/scripts/start_chromium_browser`

 Configures GPU hardware acceleration, 100 MB RAM cache in `/tmp/chromium-cache`, Czech locale (`cs_CZ.UTF-8`), Dual-HDMI mirroring (`1920x1080` fallback when no EDID is present), PulseAudio `combined` sink unmuting, and automatic `SingletonLock` cleanup before browser launch.

```bash
sudo tee /opt/custompios/scripts/start_chromium_browser >/dev/null << 'EOF'
#!/bin/bash

flags=(
   --kiosk
   --touch-events=enabled
   --disable-pinch
   --autoplay-policy=no-user-gesture-required
   --noerrdialogs
   --disable-translate
   --disable-features=Translate,TranslateUI
   --accept-lang=cs
   --lang=cs
   --disk-cache-dir=/tmp/chromium-cache
   --disk-cache-size=104857600
   --disable-session-crashed-bubble
   --simulate-outdated-no-au='Tue, 31 Dec 2099 23:59:59 GMT'
   --disable-component-update
   --overscroll-history-navigation=0
   --enable-features=Vulkan
   --ignore-gpu-blocklist
   --enable-gpu-rasterization
   --enable-zero-copy
)

# Force HDMI-2 to mirror HDMI-1 (uses EDID preferred mode if present, otherwise 1920x1080 fallback)
if xrandr | grep -q "^HDMI-1 "; then
    if xrandr | grep -A5 "^HDMI-1 " | tail -n +2 | grep -q "+"; then
        xrandr --output HDMI-1 --auto --output HDMI-2 --auto --same-as HDMI-1
    else
        xrandr --output HDMI-1 --mode 1920x1080 --output HDMI-2 --mode 1920x1080 --same-as HDMI-1
    fi
elif xrandr | grep -q "^HDMI-A-1 "; then
    if xrandr | grep -A5 "^HDMI-A-1 " | tail -n +2 | grep -q "+"; then
        xrandr --output HDMI-A-1 --auto --output HDMI-A-2 --auto --same-as HDMI-A-1
    else
        xrandr --output HDMI-A-1 --mode 1920x1080 --output HDMI-A-2 --mode 1920x1080 --same-as HDMI-1
    fi
fi

# Ensure PulseAudio combined sink is active and unmuted for both HDMI + 3.5mm jack
if command -v pactl >/dev/null 2>&1; then
    if ! pactl list short sinks 2>/dev/null | grep -q "combined"; then
        pactl load-module module-combine-sink sink_name=combined >/dev/null 2>&1 || true
    fi
    pactl set-default-sink combined >/dev/null 2>&1 || true
    pactl set-sink-mute combined 0 >/dev/null 2>&1 || true
    pactl set-sink-volume combined 100% >/dev/null 2>&1 || true
fi

export LC_ALL=cs_CZ.UTF-8
export LANG=cs_CZ.UTF-8
export LANGUAGE=cs_CZ.UTF-8

# Remove stale Chromium profile locks (protects against power cuts and SD card cloning)
rm -f /home/pi/.config/chromium/Singleton*
chromium-browser "${flags[@]}" --app=$(/opt/custompios/scripts/get_url)
exit;
EOF
sudo chmod +x /opt/custompios/scripts/start_chromium_browser
```

---

## Phase 6: Master Image Preparation & Shrinking (`prepare-master-image.sh`)

Before cloning the SD card for new fire stations, the system must be stripped of saved Wi-Fi networks and station-specific pairing tokens (`device_uuid` and `refresh_token` in Chromium `Local Storage`), while **preserving** installed Chromium extensions (**uBlock Origin** and **h264ify** in `IndexedDB/chrome-extension_*`).

### 1. Install One-Command Master Prep Script (`/usr/local/bin/prepare-master-image.sh`)

```bash
sudo tee /usr/local/bin/prepare-master-image.sh >/dev/null << 'EOF'
#!/bin/bash
set -e

echo "=== 1. Stopping GUI / Chromium & WiFi Connect ==="
systemctl stop wifi-connect.service || true
systemctl stop lightdm.service || true
killall -9 chromium chromium-browser 2>/dev/null || true
sleep 2

echo "=== 2. Removing Saved Wi-Fi Networks ==="
nmcli --terse --fields UUID,TYPE connection show | awk -F: '$2 == "802-11-wireless" {print $1}' | while read -r uuid; do
    if [ -n "$uuid" ]; then
        echo "Deleting Wi-Fi profile: $uuid"
        nmcli connection delete uuid "$uuid" || true
    fi
done
rm -f /etc/NetworkManager/system-connections/PozarniPoplach.cz* \
      /etc/NetworkManager/system-connections/Kiosk-Setup*

echo "=== 3. Wiping Chromium Device Token (Local Storage, Cookies, Session, Locks) ==="
rm -rf /home/pi/.config/chromium/Singleton*
rm -rf "/home/pi/.config/chromium/Default/Local Storage"/*
rm -rf "/home/pi/.config/chromium/Default/Session Storage"/*
rm -rf "/home/pi/.config/chromium/Default/IndexedDB"/https_*
rm -rf "/home/pi/.config/chromium/Default/Cookies"*
rm -rf "/home/pi/.config/chromium/Default/Sessions"/*
rm -rf "/home/pi/.config/chromium/Crash Reports"/*
rm -rf /tmp/chromium-cache/*

echo "=== 4. Cleaning apt cache, logs, and bash history ==="
apt-get clean
journalctl --rotate || true
journalctl --vacuum-time=1s || true
rm -f /home/pi/.bash_history /root/.bash_history

echo "=== 5. Syncing filesystem and shutting down for SD card imaging ==="
sync
echo "Master image preparation complete! System is shutting down now..."
shutdown -h now
EOF
sudo chmod +x /usr/local/bin/prepare-master-image.sh
```

### 2. Create & Shrink the Master `.img` File

1. Run `sudo prepare-master-image.sh` on the Raspberry Pi and wait for it to power off.
2. Read the SD card to a `.img` file using **Win32 Disk Imager** (`Read` mode).
3. Shrink the image using **PiShrink** (`sudo pishrink.sh master_image.img`):
   - Shrinks the image from **31.2 GB** down to **~6.16 GB** (`version_3_master.img`).
   - Injects auto-expansion into `/etc/rc.local` so the root partition automatically expands to 100% of the target SD card on first boot and reboots into the kiosk.
4. Flash `version_3_master.img` onto any **16 GB or 32 GB High Endurance** microSD card (8 GB minimum) using **Win32 Disk Imager** or **Raspberry Pi Imager**.
