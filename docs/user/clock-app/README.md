# Clock App — User Guide

## Overview

The WidelyHR Clock App is an Android application that employees install on their personal phones. It allows clocking in/out with GPS location tracking, viewing your daily timeline, and accessing the ESS (Employee Self-Service) portal.

---

## For Employees

### Getting Started

1. **Download** the Clock App from your company's **`/downloads/`** page (e.g., `https://acme.widelyhr.com/downloads/`) — or from the **My Portal** widget
2. **Install** the APK on your Android phone (allow "Install from unknown sources" in Settings)
3. **Log in** with your employee credentials (employee number + password)
4. The app opens to the **Clock** tab — your main clock-in/out screen

### Clocking In / Out

1. Open the app and ensure you're on the **Clock** tab
2. Tap the large **Clock In** button to start your work day
3. The button changes to **Clock Out** — tap it when you finish
4. Your current status and last event time are shown on screen

### GPS Location

The app captures your GPS location when you clock in/out:
- A **green GPS badge** means your location is accurate and within your work geofence
- A **yellow GPS badge** means location is being acquired
- A **red GPS badge** means GPS is unavailable — clock-in may be blocked if your company requires geofencing

### Timeline

The Clock tab shows your **recent activity** — the last 5 clock events for today, newest first:
- Each clock-in/out event with time and type
- Visual indicators for clock-in (green) and clock-out (red)
- Times are shown in your **device's local timezone** (e.g., a Lagos phone shows Lagos time)

### Viewing Full Attendance History

Tap **View All Attendance** below the timeline to open the full **My Attendance** screen:

| Filter | What It Shows |
|--------|--------------|
| **Today** | Just today's events |
| **7 days** | The last 7 days |
| **This month** | The current calendar month |
| **Custom** | Pick any date range with the calendar picker |

Events are **grouped by day**, each with a per-day total (e.g., `8.2h`), so you can see your hours at a glance:

```
── Mon, 15 Dec ──────────  8.2h
  🟢 Clocked In    9:10 AM
  🔴 Clocked Out   5:22 PM
```

### ESS Portal

Tap the **ESS** tab at the bottom to access the full Employee Self-Service portal:
- View your attendance records
- Request leave
- View payslips
- Update your profile
- Access all HR self-service features

> **Note:** The ESS portal opens in your device's browser for the best experience. All features (menus, dropdowns, forms) work fully in the browser.

---

## For Administrators

### Device Registration

When an employee logs into the Clock App for the first time, their device is automatically registered. You can view registered devices at:

**Devices → Device Registrations**

| Column | Description |
|--------|-------------|
| Employee | Employee number and name |
| Device ID | Unique device identifier |
| Last Login | When the employee last used the app |
| Status | Active or inactive |

### Managing Device Access

- **Unbind a device:** If an employee loses their phone or leaves the company, go to Device Registrations and unbind their device. This prevents the old device from accessing the system.
- **View clock events:** All clock events from the Clock App appear in **Time → Clock Events** with `method = 'device'`.

### Clock App vs Kiosk App

| Feature | Clock App (Phone) | Kiosk App (Tablet) |
|---------|-------------------|-------------------|
| Device | Employee's personal phone | Shared office tablet |
| Authentication | Employee login (username + password) | Activation code + face/PIN |
| Clock method | Tap button | Face recognition or PIN |
| GPS | Phone GPS | Tablet GPS |
| ESS access | Yes (browser) | No (clock-in/out only) |
| Offline | No (requires internet) | Yes (stores locally, syncs later) |

---

## Troubleshooting

| Issue | Solution |
|-------|----------|
| "Unable to connect to server" | Check your internet connection. Ensure the server URL is correct in Settings. |
| GPS not working | Enable location services on your phone. Ensure the app has location permission. |
| "Outside geofence" error | You may be too far from your assigned work location. Contact HR if you believe this is an error. |
| ESS tab shows blank screen | Tap "Open in Browser" to open the ESS portal in Chrome. This gives full functionality. |
| App keeps logging out | Your session may have expired. Log in again. |
| Clock button not responding | Close and reopen the app. If the issue persists, clear the app cache. |
| Times look wrong by an hour | The app uses your phone's timezone. Check **Settings → Date & Time → Time zone** on your phone is set correctly (e.g., "Lagos" for Nigeria). |

---

## How Times Are Handled

The Clock App records each event with your **phone's timezone** (e.g., `Africa/Lagos`). This means:

- The time you see on your phone matches the time stored on the server
- Admins viewing **Time → Clock Events** see the same local time you clocked in
- For multi-country companies, each employee's events are stored in **their own local time** — so a UK employee and a Nigerian employee each see their own correct local time

> **Note:** If your phone's timezone is wrong, your clock events will be recorded with the wrong time. Always keep your phone's automatic date & time setting enabled.
