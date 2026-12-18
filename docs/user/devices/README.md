# Devices — User Guide

## Overview

WidelyHR supports three types of clocking devices. This guide explains each type, how to set them up, and how to manage them from the web admin panel.

| Device Type | Where | Who Uses It | Clock Method |
|-------------|-------|-------------|-------------|
| **Kiosk App** | Shared office tablet | All employees | Face recognition or PIN |
| **Clock App** | Employee's personal phone | Individual employees | Tap button with GPS |
| **Third-Party Biometric** | Wall-mounted terminal | All employees | Fingerprint, face, card, or PIN |

---

## Quick Setup Guide

> **Download page:** All available APKs are listed at **`/downloads/`** (e.g., `https://acme.widelyhr.com/downloads/`). This page auto-lists every APK in the `public/downloads/` folder with its size and last-updated date — no login required.

### Kiosk App (Office Tablet)

1. **Download** the APK from **Devices → Kiosk Devices** (click "Download Kiosk APK")
2. **Install** the APK on the Android tablet (allow "Install from unknown sources" in Settings)
3. **Create a kiosk record** in the SaaS: Devices → Kiosk Devices → Add
4. **Activate** the kiosk:
   - **Option A (Manual):** Type the 6-character activation code shown in the kiosk table
   - **Option B (QR):** Tap "Scan QR" on the tablet, point at the QR code (click the QR icon on any kiosk row)
5. The kiosk auto-downloads employees and is ready to use

### Clock App (Employee Phone)

1. **Download** the APK from **My Portal** (scroll to "Download Clock App" widget)
2. **Install** the APK on your Android phone
3. **Open** the app and enter your company's server URL (e.g., `acme.widelyhr.com`)
4. **Login** with your employee number and password
5. You're ready to clock in/out from the Clock tab

The Clock tab shows your **last 5 events** for today, with a **View All Attendance** button that opens a full history screen (filters: Today, 7 days, This month, Custom) grouped by day with per-day hours. Times are shown in your phone's local timezone.

> **See also:** [Clock App Guide](../clock-app/README.md) for the full employee walkthrough.

### Third-Party Biometric Device (ZKTeco / Hikvision / DES)

1. **Register** the device in **Devices → Third-Party Devices** → Add
2. Copy the auto-generated **API Key** from the device record
3. **Configure the device:**
   - **ZKTeco:** Go to Cloud Server Settings on the device, enter the Server URL and API Key
   - **Hikvision:** Go to Network → HTTP Listening, enter the webhook URL with `?sn=DEVICE_SERIAL&api_key=YOUR_KEY`
   - **DES:** Same as ZKTeco if compatible (test with local agent if not)
4. The device starts pushing punches — check **Last Seen** to confirm
5. **Map employee PINs** so the system knows which device PIN belongs to which employee

---

## Device Comparison

| Feature | Kiosk App | Clock App | Third-Party (ZKTeco/Hikvision) |
|---------|-----------|-----------|-------------------------------|
| Hardware | Android tablet | Android phone | Dedicated biometric terminal |
| Setup | Install APK + activate with code | Install APK + employee login | Configure device URL + register in SaaS |
| Offline mode | ✅ Yes (stores locally) | ❌ No (requires internet) | ✅ Yes (device buffers internally) |
| Face recognition | ✅ Yes | ❌ No | ✅ Yes (on supported models) |
| Fingerprint | ❌ No | ❌ No | ✅ Yes |
| PIN fallback | ✅ Yes | ❌ No | ✅ Yes |
| GPS geofencing | ✅ Yes | ✅ Yes | ❌ No (fixed location) |
| Multi-company | ✅ Yes (configurable) | ❌ No (per employee) | ✅ Yes (PIN range partitioning) |
| Cost | Tablet + free app | Employee's own phone | ₦85,000–200,000 per terminal |

---

## Managing Devices (Web Admin)

Navigate to **Devices** in the top navigation bar. The sidebar shows:

| Menu Item | What It Shows |
|-----------|--------------|
| **Overview** | Dashboard with device stats, clock method breakdown, recent events, device health |
| **Kiosk Devices** | Manage Android kiosk tablets (activation codes, status, config) |
| **Device Registrations** | Employee phone registrations from the Clock App |
| **Third-Party Devices** | ZKTeco, Hikvision, and DES biometric terminals |

### Devices Overview Dashboard

The dashboard provides at-a-glance visibility:

- **Active Kiosks** — number of kiosk tablets currently active
- **Face Recognitions Today** — face-based clock-ins today
- **PIN Entries Today** — PIN-based clock-ins today
- **Bound Devices** — number of registered employee phones
- **Clock Method Breakdown** — doughnut chart of face vs PIN vs device
- **Clock Events by Device** — trend chart (last 7 days)
- **Recent Clock Events** — latest 10 events with device info
- **Kiosk Device Health** — status, battery, and last seen for each kiosk

---

## Kiosk Device Management

### Activating a New Kiosk

1. Go to **Devices → Kiosk Devices**
2. Click **Add** to create a new kiosk device record
3. Fill in:
   - **Company** — which company this kiosk belongs to
   - **Device Name** — a friendly label (e.g., "Reception Kiosk")
   - **Status** — set to "Pending" initially
4. An **activation code** is auto-generated (6 characters, e.g., `A3F-K9M`)
5. On the kiosk tablet, enter this activation code to link the device
6. Once activated, the status changes to "Active"

### Kiosk Configuration

| Setting | Description |
|---------|-------------|
| **Require Geofence** | Block clock-in if the kiosk is outside its assigned location |
| **Allowed Clock Methods** | Face recognition, PIN entry, or both |
| **Face Match Threshold** | Sensitivity (0.3 = lenient, 0.9 = strict). Default: 0.65 |
| **Sync Interval** | How often the kiosk syncs data with the server (minutes) |
| **Kiosk Mode** | Lock the kiosk to full-screen mode |

### Kiosk Statuses

| Status | Meaning |
|--------|---------|
| ⏳ **Pending** | Created but not yet activated |
| 🟢 **Active** | Activated and working |
| 🟡 **Suspended** | Temporarily disabled |
| 🔴 **Decommissioned** | Permanently retired |

---

## Third-Party Biometric Device Setup

### Supported Devices

| Brand | Models | Protocol | Setup |
|-------|--------|----------|-------|
| **ZKTeco** | K40, MB160, iClock 880 | ADMS (ICLOCK) | Enter server URL in device's Cloud Server Settings |
| **Hikvision** | DS-K1T331W, DS-K1T804AMF | ISAPI HTTP Listening | Enter webhook URL in Network → HTTP Listening |
| **DES** | DES20, DES30 | ZKTeco-compatible (test first) | Same as ZKTeco if compatible |

### Setup Steps

1. **Register the device** in the SaaS:
   - Go to **Devices → Third-Party Devices**
   - Click **Add**
   - Enter: Device Type, Serial Number, Device Name, Model, Protocol
   - An **API Key** is auto-generated

2. **Get the setup card:**
   - The system generates a setup card with:
     - Server URL (your company's subdomain)
     - Endpoint path
     - Device API Key
     - PIN ranges (if multi-company)

3. **Configure the device:**
   - Share the setup card with your IT person or device installer
   - They enter the server URL and API key on the device
   - The device starts pushing attendance logs to the server

4. **Map employees to device PINs:**
   - Each employee needs a device PIN that matches what's enrolled on the device
   - Go to the employee's profile and set their **Device PIN**
   - Or bulk import via CSV

5. **Verify connection:**
   - The device's **Last Seen** timestamp updates when it sends data
   - Clock events appear in **Time → Clock Events** with `method = 'biometric'`

### Unassigned Punches

If a device sends a punch for a PIN that doesn't match any employee, it's stored in the **Unassigned Punches** queue. An admin can:

1. See the unassigned punch in the dashboard
2. Click **Assign** to link it to an employee
3. All past punches for that PIN are automatically credited

### Troubleshooting

| Issue | Solution |
|-------|----------|
| Device not sending data | Check the device's network connection. Verify the server URL and API key are correct. |
| "No default attendance policy" warning | Create an attendance policy in **Policies → Attendance Policies**. Until then, attendance is calculated with basic hours only. |
| Punches not appearing | Check **Devices → Third-Party Devices** — is the device status "Active"? Check the **Last Seen** timestamp. |
| Duplicate punches | The system automatically deduplicates. If you see duplicates, check if the device is configured to retry failed uploads. |
