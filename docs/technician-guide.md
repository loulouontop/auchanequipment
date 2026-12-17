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

Validation applies only when you save the **asset** form — creating a **ticket** with a serial number does **not** trigger these messages.

### 2.2 After registration tickets

When a user registers new equipment via a ticket:

1. Validate the ticket.
2. Create or update the **asset** (or ask admin to run FAR import).
3. Fill all mandatory plugin fields on the asset record.
4. Link the asset to the ticket if not already linked.

---

## 3. Tickets — create and serial number

### 3.1 New ticket (central or self-service)

For **monitored** categories:

- **Serial number** + **Check** button appear on the create form (mandatory when visible).
- User clicks **Check** to verify — green **Equipment identified** card shows Type, Name, Model.
- On submit, the plugin validates again server-side.
- If valid: asset is linked, equipment follow-up added, status may go **Under repair**.

On **GLPI Forms**, the same SN block appears when the user selects a monitored ITIL category.

For **non-monitored** categories: no serial block from this plugin.

### 3.2 Existing tickets

- SN field is **read-only** after ticket creation.
- **Linked asset** on Items tab if serial was validated on create.
- **Follow-up** starting with `--- Echipament asociat ---`.

### 3.3 Equipment status

- **Under repair** when a monitored-category ticket links equipment.
- **In service** when the ticket is closed.

---

## 4. Ticket intervention block

Shown **after ticket creation**, on the **central** (technician) interface only — not on GLPI Forms or helpdesk.

Separator: `--- Reserved for technician ---`.

### 4.1 Fields overview

| Field | When shown | Notes |
|-------|------------|--------|
| **Resolution type** | **Incident** tickets only (all categories) | Plugin dropdown (Tip de rezolvare); mandatory only when solving or adding a solution |
| **Solution type** | Plugin-selected (monitored) categories | Native GLPI solution types |
| **Labour type** | Monitored categories | **Internal** or **External** |
| **Replaced parts** | Monitored categories | Multi-select of parts configured for the ticket category; changing category may clear incompatible selections. Stored in `glpi_plugin_auchanequipment_ticketreplacedparts` (`tickets_id`, `replacedparts_id`); labels in `glpi_plugin_auchanequipment_replacedparts.name` |
| **Covered by warranty** | Monitored categories | Yes / No |
| **Total cost** | Monitored categories | Computed, read-only — used on the **service card** |

**Internal labour** (monitored): supplier, product code, cost, hours (hourly rate calculated).

**External labour** (monitored): partner name, invoice, partner cost, travel cost, distance.

### 4.2 Closing a ticket

- **All Incident tickets:** fill **Resolution type** before solve / add solution.
- **Request tickets:** Resolution type is not shown and not required.
- **Monitored categories:** also complete Solution type and labour / cost fields.

---

## 5. Service card (computers only)

Path: **Assets → Computers** → tab **Service card**.

- Equipment + plugin fields, repair cost summary, associated tickets.
- **Generate document** — PDF attached to computer Documents.
- Threshold % set by administrator (default 30%).

---

## 6. Daily checklist

| Task | Action |
|------|--------|
| New ticket with serial | Confirm link and equipment follow-up |
| Before close | Complete intervention block |
| New / updated asset | Fill acquisition, warranty, position |
| High repair spend | Open service card; export PDF if needed |

---

## 7. Support

Escalate to administrator if:

- Serial block missing for a monitored category (on ticket **or** GLPI Form)
- Serial exists but ticket did not link
- Service card totals wrong
- Console shows JS/CSS 404 errors

Administrator tools: **Asset deployment diagnostics** at `/plugins/auchanequipment/front/debug.assets.php`.

Log: `files/_log/plugin_auchanequipment.log`
