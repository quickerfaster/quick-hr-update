# Employee Self-Service (ESS) — User Guide

## Overview

The Employee Self-Service (ESS) portal is your personal HR workspace in WidelyHR. From here you can view your profile, request leave, check your attendance, view payslips, apply for loans, read company policies, and more — all without needing to contact HR.

> **See also:** [Clock App Guide](../clock-app/README.md) — clock in/out from your phone with GPS, and view your attendance history on the go.

---

## Getting Started

### Logging In

1. Open your browser and go to your company's WidelyHR URL (e.g., `acme.widelyhr.com`)
2. Enter your **employee number** and **password**
3. If this is your first login, you'll be guided through a short onboarding wizard to set up your profile

### Finding Your Way Around

WidelyHR uses a **two-level navigation** system:

| Level | What It Is | Example |
|-------|-----------|---------|
| **Top Navigation** | Context groups — switch between major sections | **My Portal** is your ESS home |
| **Sidebar** | Pages within the current context | **Overview**, **My Profile**, **Leave** |

Most employees will spend their time in the **My Portal** context group. Click it in the top navigation bar to see all your self-service options.

---

## Sidebar Reference (My Portal Context)

| Menu Item | URL | What You Can Do |
|-----------|-----|-----------------|
| **Overview** | `/hr/my-portal` | Your personal HR dashboard — stats, actions, announcements |
| **My Profile** | `/hr/my-profile` | View and update your employee information |
| **Leave** | `/hr/leave-hub` | Request leave, report absence, view leave balances |
| **Team Calendar** | `/hr/team-calendar` | See who's on leave in your team |
| **Company Policies** | `/hr/my-policies` | Read and acknowledge company policies |
| **My Loans** | `/hr/my-loans` | View active loans, request new loans |

---

## My Portal — Your Dashboard

**URL:** `/hr/my-portal`

The My Portal dashboard is your landing page. It gives you a snapshot of everything important:

### Profile Header

At the top of the page, you'll see your:
- **Photo** (if uploaded)
- **Full Name**
- **Employee Number**
- **Department** and **Position**
- **Manager** name
- **Hire Date**

### Stat Cards

Four quick numbers show your current status:

| Stat | What It Shows |
|------|--------------|
| **Leave Balance** | Total leave days remaining across all leave types |
| **Hours This Week** | Total hours worked this week (Monday–Sunday) |
| **Pending Approvals** | Number of leave requests awaiting manager approval |
| **Upcoming Holidays** | Public holidays coming up |

### Quick-Action Cards

Four buttons for the most common tasks:

| Action | What Happens |
|--------|-------------|
| **Request Leave** | Opens a form to submit a new leave request |
| **Report Absence** | Notify your manager of an unplanned absence (sick day, emergency) |
| **View Payslip** | Navigates to your latest payslip |
| **Update My Info** | Opens a form to edit your personal details |

### Other Widgets

| Widget | Description |
|--------|-------------|
| **Quick Actions** | Shortcut buttons for common self-service tasks (searchable via `Cmd+K` / `Ctrl+K`) |
| **Company Announcements** | News and updates from your company — dismissible per announcement |
| **Quick Survey** | Occasional pulse survey about your work experience |
| **Team Who's Out** | See which team members are on leave today |
| **Clock In/Out** | (If enabled) Tap to clock in or out directly from the dashboard |

---

## My Profile — Your Employee Record

**URL:** `/hr/my-profile`

The My Profile page has **9 tabs** that organize your employee information:

### Tab Reference

| Tab | What It Shows |
|-----|--------------|
| **Overview** | Summary of your identity, employment details, and contact information |
| **Personal** | Your first name, last name, and personal details |
| **Contact** | Work email, phone number, and emergency contact |
| **Employment** | Job title, department, location, hire date, and employment status |
| **History** | Your job history — past positions, promotions, transfers |
| **Payslips** | All your payslips, newest first. Click any to view the breakdown |
| **Workpatterns** | Your assigned work pattern (shift schedule, working days) |
| **Attendance** | Your attendance records — clock-ins, clock-outs, hours worked |
| **Documents** | Documents linked to your employee record (contract, ID, certificates) |

### What You Can Edit

As an employee, you can view all your information but can only edit **personal fields** (name, contact details, emergency contact). Employment details, job history, and work patterns are managed by HR.

---

## Leave Hub — Manage Your Leave

**URL:** `/hr/leave-hub`

The Leave Hub centralizes everything related to time off. It has **4 tabs**:

### Tab Reference

| Tab | What You Can Do |
|-----|----------------|
| **Overview** | Dashboard with leave balance, pending approvals, upcoming time off, recent requests |
| **My Leaves** | Full list of all your leave requests with status (Pending, Approved, Rejected) |
| **Apply** | Submit a new leave request using the wizard form |
| **Report Absence** | Report an unplanned absence (sick day, emergency) — notifies your manager |

### How to Request Leave

1. Go to **Leave Hub → Apply** (or click **Request Leave** from My Portal)
2. Fill in the wizard form:
   - **Leave Type** — annual, sick, casual, etc.
   - **Start Date** and **End Date**
   - **Reason** (optional)
3. Review the summary and click **Submit**
4. Your manager receives a notification and can approve or reject the request
5. You'll be notified of the decision

### How to Report an Absence

1. Go to **Leave Hub → Report Absence** (or click **Report Absence** from My Portal)
2. Select the **date(s)** you'll be absent
3. Provide a **reason** (e.g., "Feeling unwell, will see a doctor")
4. Click **Submit** — your manager is notified immediately

### Understanding Leave Statuses

| Status | Meaning |
|--------|---------|
| ⏳ **Pending** | Waiting for your manager to approve |
| ✅ **Approved** | Your leave has been approved |
| ❌ **Rejected** | Your leave was not approved (check the rejection reason) |
| 🔄 **In Progress** | Moving through multi-step approval workflow |

---

## My Loans — Manage Your Loans

**URL:** `/hr/my-loans`

If your company offers employee loans, you can view and request them here. The page has **3 tabs**:

### Tab Reference

| Tab | What It Shows |
|-----|--------------|
| **Overview** | Dashboard with active loans count, outstanding balance, next payment amount, and upcoming payment date |
| **My Loans** | Full list of all your loan applications with status, amount, balance, and repayment progress |
| **Request** | Submit a new loan application using the wizard form |

### How to Request a Loan

1. Go to **My Loans → Request**
2. Fill in the wizard form:
   - **Loan Amount**
   - **Purpose** (reason for the loan)
   - **Repayment Terms** (if configurable)
3. Review and click **Submit**
4. Your request goes through the approval workflow
5. You'll be notified at each stage

### Understanding Loan Statuses

| Status | Meaning |
|--------|---------|
| 📝 **Draft** | You started but haven't submitted yet — click to resume |
| ⏳ **Pending** | Submitted and awaiting approval |
| ✅ **Approved** | Loan approved and active — repayments in progress |
| ❌ **Rejected** | Loan was not approved |
| 💰 **Paid** | Loan fully repaid |

---

## Company Policies

**URL:** `/hr/my-policies`

This page lists all company policies that apply to you. You can:

- **Read** any policy by clicking on it
- **Acknowledge** policies that require your confirmation
- See which policies you've already acknowledged and which are pending

**Important:** Some policies must be acknowledged before you can access certain features. If a policy is marked as requiring acknowledgment, read it carefully and click **Acknowledge** to confirm.

---

## Team Calendar

**URL:** `/hr/team-calendar`

The Team Calendar shows who's on leave in your team or department. This helps you plan around colleagues' absences.

- **Color-coded** by leave type
- View by **month** or **week**
- Click any entry to see details (dates, type, duration)

---

## Quick Reference

### Keyboard Shortcuts

| Shortcut | Action |
|----------|--------|
| `Cmd+K` / `Ctrl+K` | Open Quick Actions search — type any action to jump to it |

### Common Tasks at a Glance

| I Want To... | Go To... |
|-------------|----------|
| Request leave | My Portal → **Request Leave** or Leave Hub → **Apply** |
| Report sick day | My Portal → **Report Absence** or Leave Hub → **Report Absence** |
| View my payslip | My Portal → **View Payslip** or My Profile → **Payslips** tab |
| Update my phone number | My Portal → **Update My Info** or My Profile → **Contact** tab |
| Check leave balance | My Portal (stat card) or Leave Hub → **Overview** |
| See who's on leave | Team Calendar |
| Apply for a loan | My Loans → **Request** |
| Read company policy | Company Policies → click the policy |
| See my attendance | My Profile → **Attendance** tab |
| Upload a document | My Profile → **Documents** tab |

### Getting Help

If you encounter issues or have questions:
- Contact your **HR department** or **manager**
- For technical issues (can't log in, page errors), contact your company's IT support

---

> **Tip:** Bookmark your My Portal page (`yourcompany.widelyhr.com/hr/my-portal`) for quick access every day.
