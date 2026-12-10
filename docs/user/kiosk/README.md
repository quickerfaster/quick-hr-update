# Kiosk App — User Guide

## Overview

The WidelyHR Kiosk App is an Android application that runs on a dedicated tablet/device at office entrances. Employees clock in and out using **face recognition** or a **PIN code**. The app works offline — clock events are stored locally and synced to the server when connectivity is available.

> **See also:** [Devices Guide](../devices/README.md) — overview of all device types (Kiosk, Clock App, Third-Party Biometric)
> **See also:** [Clock App Guide](../clock-app/README.md) — personal phone clock-in/out app

---

## For Employees

### Clocking In / Out

1. **Walk up to the kiosk** — the camera will detect your face automatically
2. If your face is recognized, you'll see a **green confirmation** with your name and "Clocked In" or "Clocked Out"
3. If your face is not recognized, tap **"Use PIN Instead"** and enter your 4-6 digit PIN

### Face Not Recognized?

- Make sure you're looking directly at the camera
- Ensure your face is well-lit
- Remove sunglasses, hats, or masks that may obstruct your face
- If still not recognized, use your **PIN** (set by your HR administrator)
- Contact HR if you need your face re-enrolled

### Sound Feedback

The kiosk plays sounds to confirm actions:
- 🎵 **Welcome chime** — clock-in successful
- 🎵 **Goodbye chime** — clock-out successful
- 🔔 **Alert** — face not recognized (try again or use PIN)

### Idle Screen

If no one uses the kiosk for 60 seconds, an **idle screen** appears showing the current time. Walk up to the camera to wake it up.

---

## For Administrators

### Web-Based Kiosk Management

Kiosk devices can be managed from the web admin panel at **Devices → Kiosk Devices**:

- **Create new kiosk records** — generates activation codes
- **Configure settings** — geofence, clock methods, face match threshold, sync interval
- **Monitor health** — battery level, storage, last seen, app version
- **Suspend/Decommission** — remotely disable a kiosk
- **View QR code** — for easy activation on the tablet

See the [Devices Guide](../devices/README.md) for full details.

### Accessing Settings (On the Kiosk Tablet)

Tap the **⚙️ gear icon** at the bottom of the kiosk screen to open Settings.

### Settings Reference

| Setting | Description |
|---------|-------------|
| **Server URL** | The backend server address (default: `http://localhost:8000` for development) |
| **Kiosk Mode (Lock Screen)** | When enabled, the kiosk app runs in full-screen locked mode |
| **Auto Clock-Out (8pm)** | Automatically clocks out all employees at 8 PM daily |
| **Require Geofence for Clock-In** | When enabled, employees must be within their assigned work location's radius to clock in |
| **Sound Effects** | Toggle all kiosk sounds on/off |
| **Match Threshold** | Face recognition sensitivity (0.3 = lenient, 0.9 = strict). Default: 0.65 |
| **Download Employees** | Syncs employee data (names, photos, face embeddings, PINs) from the server |
| **Sync Events** | Uploads pending clock events to the server |
| **Attendance Records** | View all locally stored clock events with search, date filter, and CSV export |
| **Enroll Employee Faces** | Capture face data for employees who will use the kiosk |
| **Test Auto Clock-Out Now** | Manually trigger auto clock-out for testing |
| **Clear Local Data** | Delete all local data (use before re-syncing) |
| **Logout** | Return to activation screen |

### Enrolling Employee Faces

1. Go to **Settings → Enroll Employee Faces**
2. Search for the employee by name, ID, or department
3. Tap the employee to open the enrollment camera
4. Capture **3 face images** (different angles recommended)
5. Tap **Save** — the face embedding is stored locally
6. Set a **PIN** (4-6 digits) for PIN fallback

Employees with enrolled faces show a **green ✓** in the list.

### Managing Attendance Records

1. Go to **Settings → Attendance Records**
2. Use the **search bar** to find specific employees
3. Tap **Filter** to filter by:
   - Event type (All / Clock In / Clock Out)
   - Date range (Start Date / End Date)
4. Scroll down to load more records (50 per page)
5. Tap **Export CSV** to share records via email or other apps

### Geofencing

When **Require Geofence for Clock-In** is enabled:

1. The kiosk captures the device's GPS location
2. Compares it against the employee's assigned work location
3. If outside the allowed radius, clock-in is **blocked** with a red error message
4. Clock-out is always allowed regardless of location

**To configure work locations**: Use the web admin panel at **Organization → Locations**. Set latitude, longitude, and geofence radius for each office.

### Offline Queue Indicator

When the kiosk is offline, clock events are stored locally. An **orange indicator** appears above the settings gear showing the number of pending events:

```
● 3 pending sync
 ⚙️
```

Go to **Settings → Sync Events** to upload them when connectivity is restored.

### Employee Detail View

In the employee enrollment list, tap the **ℹ️ info icon** on any employee row to see:
- Full name and employee number
- Department and company
- Face enrollment status
- Enrollment date
- Quick action: **Enroll Face**

---

## Technical Notes

### How Face Recognition Works

1. Camera captures your face using **CameraX + ML Kit**
2. A **TFLite model** (MobileFaceNet) extracts a 128-dimensional face embedding
3. The embedding is compared against stored embeddings using **cosine similarity**
4. If similarity exceeds the match threshold, the employee is recognized

### How PIN Verification Works

1. Employee enters PIN on the kiosk
2. PIN is sent to the server for verification against the stored bcrypt hash
3. If matched, the clock event is recorded

### Offline Operation

- Clock events are stored in a local **Room database**
- A **WorkManager** background task syncs pending events when connectivity is available
- The pending sync count is shown on the kiosk screen

### Data Synced from Server

| Data | Description |
|------|-------------|
| Employee list | Names, numbers, departments, companies |
| Profile pictures | Employee photos (shown in lists and confirmations) |
| Face embeddings | Pre-enrolled face data (if any) |
| Work locations | GPS coordinates and geofence radius for each employee |

### Timezone Handling

- All timestamps are stored in **UTC**
- Display times are converted to the employee's company timezone
- The web admin panel shows times in the logged-in user's timezone

---

## Troubleshooting

| Issue | Solution |
|-------|----------|
| "Unable to resolve host" | Check server is running and USB cable is connected (`adb reverse tcp:8000 tcp:8000`) |
| Face not recognized | Re-enroll face in Settings, adjust match threshold, or use PIN |
| Photos not showing | Re-sync employees from Settings → Download Employees |
| Sync not working | Check server connectivity, ensure auth token is valid |
| Geofence blocking clock-in | Verify employee's assigned location coordinates in web admin |
| App crashes on start | Clear local data and re-activate |
