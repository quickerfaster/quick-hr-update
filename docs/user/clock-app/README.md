# Clock App — User Guide

## Overview

The WidelyHR Clock App is an Android application that employees install on their personal phones. It allows clocking in/out with GPS location tracking, viewing your daily timeline, and accessing the ESS (Employee Self-Service) portal.

---

## For Employees

### Getting Started

1. **Download** the Clock App from your company's app distribution channel
2. **Log in** with your employee credentials (employee number + password)
3. The app opens to the **Clock** tab — your main clock-in/out screen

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

The Clock tab shows your **daily timeline**:
- Each clock-in/out event with time and type
- Visual indicators for clock-in (green) and clock-out (red)
- Scroll to see your full day's activity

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
