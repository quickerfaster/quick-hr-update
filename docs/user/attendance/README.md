# Attendance Module — User Guide

## Overview

The Attendance module allows employees to record their working time (clock in/out), report unplanned absences, and administrators to manage attendance policies, shifts, work patterns, locations, and geofencing rules.

> **New**: [Absence Report Guide](absence-report.md) — how to quickly notify your manager of an unplanned absence
> **See also**: [Devices Guide](../devices/README.md) — Kiosk, Clock App, and Third-Party Biometric devices
> **See also**: [Clock App Guide](../clock-app/README.md) — personal phone clock-in/out app

---

## For Employees

### Clocking In / Out

1. Navigate to **My Portal** from the sidebar or dashboard.
2. Locate the **Clock In / Out** card.
3. Click **Clock In** when you start work.
4. Click **Clock Out** when you finish.

The card shows your current state:
- **Not Clocked In** — you haven't started your work day
- **Clocked In** — shows the time you clocked in (e.g., "Clocked in at 8:00 AM")

### Location Permission

When you click Clock In or Clock Out, your browser may ask for permission to use your location. This is used to:

1. **Verify you're at an approved work location** (geofencing) — clocking in from outside the office radius is blocked
2. **Record your location for audit** — every clock event stores GPS coordinates and accuracy for record-keeping

| Action | What happens |
|--------|-------------|
| You **allow** location | Your GPS coordinates are captured with high accuracy and validated |
| You **deny** location | Clock-in still works (depending on company policy), but no location is recorded |
| Browser on **HTTP** | Location is blocked by the browser — clock-in works without GPS |

> **Tip**: For best accuracy, use a mobile device with GPS or ensure your desktop browser has WiFi enabled. The system requests high-accuracy mode and waits up to 10 seconds for a precise fix. If you consistently get "outside geofence" errors from the same location, contact your HR administrator — the geofence radius may need adjustment.

> **Note**: If your company requires location verification and you deny permission, you may be unable to clock in. Contact your HR administrator.

### Geofence Rules

- Clocking in **outside** your assigned work location's geofence radius is **blocked** — you'll see a message like "Outside geofence (Main Office: 2174.7m > 200m)"
- Clocking out is **always allowed**, even outside the geofence — so you're never stuck clocked in
- Remote work locations are exempt from geofencing

### Understanding Your Attendance Record

- Navigate to **My Attendance** in the sidebar to see your daily records
- Each day shows:
  - **Status**: present, absent, late, half_day, leave, holiday
  - **Net Hours**: total payable hours
  - **Sessions**: individual clock-in/clock-out periods
  - **Minutes Late / Early Departure**: flagged deviations from your schedule

### Overnight Shifts

If you clock in before midnight and clock out after, the system tracks the session across days. The Clock In/Out card will still show "Clocked In" after midnight until you clock out.

---

## For Administrators (HR Role)

### Attendance Without a Policy

If an employee clocks in but no attendance policy is assigned to them, the system still records their attendance with a **basic calculation**:

- Status shows: **⚠️ Present (No Policy)**
- Calculation method: **⚠️ Basic (No Policy)**
- The record is flagged **Needs Review**
- A warning note explains: "No attendance policy assigned — basic calculation only. Overtime, lateness, and break deductions not applied."

**To fix this:** Create an attendance policy in **Policies → Attendance Policies** and assign it to the employee, their department, or their shift. Once a policy is assigned, future attendance records will use the full calculation with overtime, lateness, and break rules.

### Clock Events Log

Navigate to **Attendance → Clock Events** to see all raw clock events:

| Column | Description |
|--------|-------------|
| Employee | Employee number and name |
| Company | Company the employee belongs to |
| Event Type | Clock In / Clock Out |
| Event Time | Timestamp of the event (in the employee's local timezone) |
| Clock Method | `web` (browser) or `device` (Android app) |
| Latitude / Longitude | GPS coordinates captured at the event |
| Location Name | The matched work location (if within a geofence) |
| Timezone | Timezone at the time of the event |

> **Timezone note:** Event times are stored in the **employee's local timezone** (captured from their device or browser). This means a Lagos employee's clock-in shows Lagos time, and a London employee's shows London time — each in their own local time. The **Timezone** column records which timezone was used. For multi-country deployments, this keeps each employee's records meaningful without manual conversion.

### Managing Work Locations (Geofencing)

Navigate to **Organization → Locations** to manage work locations.

| Setting | Description |
|---------|-------------|
| **Name** | Display name (e.g., "Head Office", "Warehouse") |
| **Type** | office, warehouse, branch, etc. |
| **Latitude / Longitude** | GPS coordinates of the location |
| **Geofence Radius** | Allowable distance in meters (default: 100m) |
| **Is Headquarters** | Used as fallback for employees without an assigned location |
| **Is Remote** | If checked, geofencing is skipped for this location |
| **Is Active** | Inactive locations are excluded from validation |

#### Geofence Validation Priority

When an employee clocks in, the system validates in this order:

1. **Employee's assigned Location** (`EmployeePosition.location_id`)
2. **Company's headquarters** (if no assigned location)
3. **Any active, non-remote company location** with coordinates
4. **Skip validation** (if no locations have coordinates configured)

### Setting Up Attendance Policies

Navigate to **Attendance → Attendance Policies**:

| Setting | Description |
|---------|-------------|
| **Grace Period** | Minutes after shift start before an arrival is considered late |
| **Early Departure Grace** | Minutes before shift end that count as early departure |
| **Unpaid Break Minutes** | Break time deducted from payable hours |
| **Overtime Daily Threshold** | Hours before daily overtime begins |
| **Overtime Weekly Threshold** | Hours before weekly overtime begins |
| **Max Daily Overtime** | Cap on daily overtime hours |
| **Double Time Threshold** | Hours before double-time rates apply |

### Company Holidays & Pay

Holidays are managed at **Organization → Holidays**. Each holiday can be configured with payroll settings:

| Setting | Description |
|---------|-------------|
| **Paid Holiday** | If checked, employees receive credited hours for the holiday |
| **Affects Payroll** | If unchecked, the holiday is excluded from payroll entirely |
| **Holiday Pay Rate** | Multiplier for employees who work on the holiday (future) |
| **Minimum Hours for Pay** | Hours credited for paid holidays (default: 8) |
| **Half Day** | If checked, only half the minimum hours are credited |

> **How holidays affect pay**: Paid holidays credit `minimum_hours_for_pay` as regular hours for hourly employees and count as worked days for salaried daily employees. Unpaid holidays produce zero-hour records. Holidays always take priority over leave and clock events — if a date is a holiday, it's always marked as holiday regardless of other activity.

### Setting Up Shifts & Work Patterns

- **Shifts**: Define start/end times and duration (e.g., "Day Shift 9:00-17:00")
- **Work Patterns**: Define which days of the week a shift applies (e.g., Mon-Fri)
- **Shift Schedules**: Assign specific shifts to specific employees on specific dates
- **Policy Assignments**: Attach policies to employees, departments, shifts, locations, or companies

### Attendance Aggregation

The system automatically calculates attendance from clock events:

1. **Clock events** are recorded (web or device)
2. **ProcessAttendanceJob** runs to aggregate events
3. **AttendanceCalculator** processes events into **AttendanceSessions**
4. **Attendance** record is created/updated with hours, status, and violations

Special cases handled automatically:
- **Holidays**: Marked as `holiday` with zero hours
- **Approved Leave**: Marked as `leave` with standard hours
- **Unplanned Absence**: Marked as `absent` with hours deducted

### Attendance Approval & Payroll Impact

Attendance records must be **approved** (`is_approved = true`) before they count toward payroll:

- Unapproved records are excluded from payroll calculations — even if they have hours logged
- Records flagged with `needs_review = true` (violations, incomplete days) stay unapproved until an HR administrator reviews and approves them
- Approved leave days marked `is_paid_absence = true` count as worked days for `salaried_daily` employees

**Approval workflow**:
1. Filter attendance records by `needs_review = true`
2. Review each record's violations in the detail view
3. Click **Approve** to set `is_approved = true` — the record now counts for payroll
4. If corrections are needed, create an adjustment first, then approve

> **Important**: Running payroll before approving attendance records will result in reduced pay for `salaried_daily` and `hourly` employees. Always approve attendance before processing a payroll run covering that period.

### Recalculating Attendance

If clock events were added/corrected, you can recalculate:

1. Navigate to **Attendance → Attendances**
2. Find the record
3. Click **Recalculate Hours** (requires `hr_admin` or `system_admin` role)

> **Note**: Approved attendance records cannot be recalculated until unapproved. Recalculation also resets `is_approved` to `false`, requiring re-approval before the record counts for payroll.

---

## Geofencing — Technical Notes

### How Distance Is Calculated

The system uses the **Haversine formula** to calculate great-circle distance between the employee's GPS position and the location's coordinates, in meters.

### When GPS Is Unavailable

| Cause | Behavior |
|-------|----------|
| Browser denies permission | Clock-in allowed, no location recorded |
| HTTP (non-HTTPS) origin | Clock-in allowed, no location recorded |
| Device without GPS | Clock-in allowed, no location recorded |

**Future enhancement**: A configurable `geofence_policy` will allow companies to choose:
- `optional` — allow clock-in without GPS (current)
- `required` — block clock-in without GPS
- `warn` — allow but flag for manager review

### Audit Trail

Every clock event stores:
- GPS coordinates (when available)
- **GPS accuracy** in meters (lower = better; helps diagnose geofence rejections)
- Matched location name (when within geofence)
- IP address
- Device name (user agent)
- Timezone

This provides a complete audit trail for compliance and dispute resolution.

---

## Troubleshooting Clock-In Errors

### "No default attendance policy found"

**Cause**: No attendance policy with `is_default = true` exists for the employee's company. The system requires at least one default policy to calculate attendance metrics (grace periods, overtime thresholds, break rules).

**Resolution** (Admin):
1. Navigate to **Attendance → Policies → Attendance Policies**
2. Click **Add New** (or edit an existing policy)
3. Fill in the policy details (name, grace period, overtime thresholds, etc.)
4. Check the **"Default Policy"** checkbox — this sets `is_default = true`
5. Ensure the policy's **Company** matches the employee's company
6. Set **Effective Date** to today or earlier
7. Ensure **Active** is checked
8. Click **Save**

> **Important**: The default policy must belong to the **same company** the employee is clocking in under. If you have multiple companies, each needs its own default policy (or a company-level Policy Assignment).

> **Alternative**: Instead of a system-wide default, you can assign policies at specific levels via **Attendance → Policies → Policy Assignments**. The system resolves policies in this priority order: Employee → Shift → Department → Location → Company → System Default.

### "No job position is assigned to your profile"

**Cause**: The employee record exists but has no `EmployeePosition` record. A position is required for clock-in because it determines the employee's company, department, location, shift, and attendance policy.

**Resolution** (Admin):
1. Navigate to **HR → Employee Positions** (or **People → Positions**)
2. Click **Add New**
3. Select the **Employee**, **Company**, **Job Title**, and **Department**
4. Optionally assign a **Shift** and **Attendance Policy**
5. Save — the employee can now clock in

### "Employee or Position not found"

**Cause**: The employee record or their position could not be resolved. This typically occurs when:
- The employee's `company_id` is `NULL` and a specific company is selected in the company switcher
- The employee's position references a department/location that doesn't exist

**Resolution** (Admin):
1. Verify the employee has a **Company** assigned (edit the employee record)
2. Verify the employee has an **Employee Position** (see above)
3. Ensure the position's **Department** and **Location** exist and are active

### "Outside geofence" or "Clock-in failed: Outside allowed geofence area"

**Cause**: The employee's GPS coordinates are outside the configured geofence radius of their assigned work location.

**Resolution**:
- Employee must clock in from within the geofence radius of their assigned location
- Admin can increase the **Geofence Radius** on the location, or mark it as **Remote** to skip validation
- Clock-out is always allowed regardless of location

### Cross-Company Record Mismatch ("All Companies" Mode)

**Cause**: When an admin is in "All Companies" mode, the DataTable form shows a company dropdown on every record. If the admin selects different companies for related records (e.g., Employee = Company A, Employee Position = Company B), the records become mismatched.

**Impact**: Clock-in/out fails because the position's company doesn't match the employee's company. Attendance policies can't be resolved. Payroll can't determine the correct pay schedule.

**Prevention**: The system now **auto-sets** the `company_id` on new Employee Position records based on the selected Employee's company. When you select an Employee, the Company field is automatically populated and should not be changed.

> **Important**: Always verify that related records (Employee + Position) belong to the same company. If you notice a mismatch, edit the Position record and re-select the Employee — the company will auto-correct.

### Clock-In Requirements Checklist

For an employee to successfully clock in, ALL of the following must be in place:

| # | Requirement | Where to Configure |
|---|------------|-------------------|
| 1 | Employee has a **Company** assigned | HR → Employees → Edit |
| 2 | Employee has an **Employee Position** | HR → Employee Positions |
| 3 | Position has a **Department** | Organization → Departments |
| 4 | A **default Attendance Policy** exists for the company | Attendance → Policies |
| 5 | Employee is at an **approved work location** (if geofencing is active) | Organization → Locations |
