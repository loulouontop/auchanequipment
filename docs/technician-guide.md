# Auchan Equipment Management - Technician guide

For **technicians and Assets staff** using the GLPI **central** interface: assets, tickets, interventions, and service cards.

Self-service users follow the [User guide](user-guide.md). Configuration is in the [Administrator guide](administrator-guide.md).

---

## 1. Overview

| Area | Your tasks |
|------|------------|
| **Assets** | Maintain acquisition, warranty, position on supported asset types |
| **Tickets** | Handle requests; serial check on create; fill intervention on close |
| **Service card** | Review repair costs vs acquisition (computers); export PDF |
| **Import** | Usually admin (FAR CSV) — verify imported assets |

**Supported asset types for plugin fields:** Computer, Monitor, Printer, Phone, Network equipment, Peripheral.

---

## 2. Assets — additional fields

Path: **Assets →** open a supported asset type → create or edit.

### 2.1 Mandatory plugin fields

| Field | Rule |
|-------|------|
| **Acquisition date** | Required on save |
| **Acquisition price** | Required |
| **Warranty period (months)** | Required |
| **Warranty expiry date** | **Read-only** — calculated from date + months |
| **Position** | Required — position in store (plugin dropdown) |

These appear in an extra block on the asset form. Empty mandatory fields **block save** with an error message.

Validation applies only when you save the **asset** form — creating a **ticket** with a serial number does **not** trigger these messages.

### 2.2 Warranty expiry

- Do not type expiry manually — it is computed when you save.
- To change expiry: adjust **acquisition date** and/or **warranty months**, then save.

### 2.3 After registration tickets

When a user registers new equipment via a ticket:

1. Validate the ticket.
2. Create or update the **asset** (or ask admin to run FAR import).
3. Fill all mandatory plugin fields on the asset record.
4. Link the asset to the ticket if not already linked.

---

## 3. Tickets — create and serial number

### 3.1 New ticket (central or self-service advanced UI)

For **monitored** categories (configured in plugin):

- **Serial number** appears at the **top** of the create form (mandatory when visible).
- Enter the serial and submit — the plugin validates it when the ticket is saved.
- If valid: computer is linked, equipment follow-up added, status may go **Under repair**.

For **non-monitored** categories: no serial block from this plugin.

### 3.2 What you may see on a ticket

- **Linked computer** (Items tab) if serial was validated on create.
- **Follow-up** starting with `--- Echipament asociat ---` and equipment details.
- **Category** — drives manager notification and intervention rules.

### 3.3 Equipment status

- **Under repair** when a monitored-category ticket links a computer.
- **In service** when the ticket is closed (requires GLPI states with those exact names).

### 3.4 Manager email

If the category is mapped to a manager in plugin config, email is sent on ticket creation (SMTP required in GLPI).

---

## 4. Ticket intervention block

Shown when the ticket **category** is monitored and SN monitoring is enabled in config.

A separator line appears above the block: `--- Reserved for technician ---`.

If you change category to a non-monitored one, the block **hides** — saved data remains in the database.

### 4.1 Fields overview

| Field | Notes |
|-------|--------|
| **Solution type** | Repair, replacement, inspection, other |
| **Labour type** | **Internal** or **External** — toggles cost sections |
| **Covered by warranty** | Yes / No |

**Internal labour:** supplier, product code, internal labour cost, hours (hourly rate calculated).

**External labour:** partner name, invoice no., partner cost, travel cost, distance (km).

**Total cost:** computed, read-only — used on the **service card** (computers).

### 4.2 Closing a ticket (monitored category)

Before **closed/solved**, fill mandatory intervention fields (solution type, labour type, costs per rules).

GLPI blocks closure if data is missing.

### 4.3 Linking equipment

Use **Items** on the ticket to link a **Computer**. Service card totals use interventions from tickets linked to that computer.

---

## 5. Service card (computers only)

Path: **Assets → Computers** → open a computer → tab **Service card**.

### 5.1 On-screen content

- Equipment + plugin fields, repair cost summary vs acquisition and threshold %, associated tickets.

### 5.2 PDF

- **Generate document** — PDF with banner, attached to computer **Documents**.
- **Download latest** — most recent PDF.

### 5.3 Threshold

Administrators set replacement threshold % in plugin config (default 30%).

---

## 6. Daily checklist

| Task | Action |
|------|--------|
| New ticket with serial | Confirm link and equipment follow-up |
| Work in progress | Update ticket as usual |
| Before close | Complete intervention block |
| New / updated asset | Fill acquisition, warranty, position |
| High repair spend (computer) | Open service card; export PDF if needed |

---

## 7. Support

Escalate to administrator if:

- Serial block missing for a monitored category
- Serial exists but ticket did not link
- Asset save blocked unexpectedly on ticket create only (report steps)
- Service card totals wrong
- PDF generation fails

Log: `files/_log/plugin_auchanequipment.log`
