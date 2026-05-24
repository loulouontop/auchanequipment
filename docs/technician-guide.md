# Auchan Equipment Management — Technician guide

For **technicians and Assets staff** using the GLPI **central** interface: computers, tickets, interventions, and service cards.

Self-service users follow the [User guide](user-guide.md). Configuration is in the [Administrator guide](administrator-guide.md).

---

## 1. Overview

| Area | Your tasks |
|------|------------|
| **Computers** | Maintain acquisition, warranty, position; review service card |
| **Tickets** | Handle self-service requests; fill intervention on close |
| **Service card** | Review repair costs vs acquisition; export PDF |
| **Import** | Usually done by admin (FAR CSV) — you may verify imported assets |

---

## 2. Computers — additional fields

Path: **Assets → Computers** → create or edit.

### 2.1 Mandatory plugin fields

| Field | Rule |
|-------|------|
| **Acquisition date** | Required on save |
| **Acquisition price** | Required |
| **Warranty period (months)** | Required |
| **Warranty expiry date** | **Read-only** — calculated from date + months |
| **Position** | Required — position in store (plugin dropdown) |

These appear in an extra block on the computer form. Empty mandatory fields **block save** with an error message.

### 2.2 Warranty expiry

- Do not type expiry manually — it is computed when you save.
- To change expiry: adjust **acquisition date** and/or **warranty months**, then save.

### 2.3 After self-service registration tickets

When a user registers new equipment via a ticket:

1. Validate the ticket information.
2. Create or update the **computer** (or ask admin to run FAR import).
3. Fill all mandatory plugin fields on the computer record.
4. Link the computer to the ticket if not already linked.

---

## 3. Tickets from self-service

### 3.1 What you may see on a new ticket

- **Linked computer** (Items tab) if serial was validated on the form.
- **Follow-up** starting with `--- Echipament asociat ---` and equipment details (serial, model, location, warranty, etc.).
- **Category** chosen by the user — drives manager notification and intervention rules.

### 3.2 Equipment status

When a form ticket links a computer:

- Status may move to **Under repair** automatically.
- When you **close** the ticket (solved/closed), status may return to **In service**.

If status does not update, check GLPI states named **Under Repair** and **In Service** exist.

### 3.3 Manager email

If the ticket category is mapped to a manager in plugin config, an email is sent on ticket creation (requires SMTP configured in GLPI).

---

## 4. Ticket intervention block

Visible on tickets in the **central** interface when:

- The ticket **category** is in the plugin’s monitored category list, and
- SN monitoring is enabled in config (at least one category checked).

If you change category to a non-monitored one, the block **hides** — saved data remains in the database.

### 4.1 Fields overview

| Field | Notes |
|-------|--------|
| **Solution type** | Repair, replacement, inspection, other |
| **Labour type** | **Internal** or **External** — toggles cost sections |
| **Covered by warranty** | Yes / No |

**Internal labour:** supplier, product code, internal labour cost, hours (hourly rate calculated).

**External labour:** partner name, invoice no., partner cost, travel cost, distance (km).

**Total cost:** computed, read-only on form — used on the **service card**.

### 4.2 Closing a ticket (monitored category)

Before setting status to **closed/solved**, fill:

| Labour type | Required on close |
|-------------|-------------------|
| All | Solution type, labour type |
| Internal | Labour cost, hours worked |
| External | Partner cost (and related rules) |

GLPI blocks closure if mandatory intervention data is missing.

### 4.3 Linking equipment

Use **Items** on the ticket to link the **Computer**. Service card totals include intervention costs from tickets linked to that computer.

---

## 5. Service card

Path: open a **Computer** → tab **Service card**.

### 5.1 On-screen content

- **Equipment** — core + plugin fields (serial, location, acquisition, warranty, comment).
- **Repair cost summary** — sum of intervention costs vs **acquisition price** and admin **threshold %**.
  - Green: below threshold.
  - Red: at/above threshold — consider replacement.
- **Associated tickets** — ID, title, category, dates, cost, warranty flag.

### 5.2 PDF document

- **Generate document** — builds PDF (banner + data), attaches to computer **Documents**.
- **Download latest** — quick link to the most recent PDF.

Regenerate after significant ticket/cost changes.

### 5.3 Using the threshold

Administrators set the replacement threshold in plugin config (default 30%). Use the alert as a **decision aid**, not an automatic workflow.

---

## 6. Helpdesk interface (optional)

If you also create tickets in the **helpdesk** (non-Form) interface:

- Monitored categories show **Serial number** + **Check SN**.
- Same logic as self-service: found → link; not found → message with registration guidance.

Central interface tickets use the intervention block instead of this SN widget on create.

---

## 7. Daily checklist

| Task | Action |
|------|--------|
| New self-service ticket | Read equipment follow-up; confirm link and category |
| Work in progress | Update ticket as usual |
| Before close | Complete intervention block |
| New computer | Fill acquisition, warranty, position |
| High repair spend | Open service card; consider PDF for audit |

---

## 8. Support

Escalate to administrator if:

- Intervention block missing for a category that should be monitored
- Serial exists but form/ticket did not link
- Service card totals look wrong
- PDF generation fails

Log file: `files/_log/plugin_auchanequipment.log`
