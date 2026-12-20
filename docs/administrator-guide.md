# Auchan Equipment Management - Administrator guide

For **GLPI administrators**: installation, plugin configuration, CSV import, integrations, and troubleshooting.

| Audience | Guide |
|----------|--------|
| Self-service users | [User guide](user-guide.md) |
| Technicians | [Technician guide](technician-guide.md) |
| Developers | [Technical architecture](technical-architecture.md) |

**Version:** 2.0.7 · **GLPI:** 11.0.0 - 11.9.x · **PHP:** 8.1+

---

## 1. Installation and upgrade

### 1.1 Install

1. Copy the **entire** `auchanequipment` folder to `<glpi>/plugins/auchanequipment/`.
2. Confirm the `public/` directory is present with `public/js/` and `public/css/` subfolders.
3. *Setup → Plugins* → **Install** then **Enable** on *Auchan Equipment Management*.

`install/install.sql` creates tables and seeds default dropdowns. On enable, existing databases are migrated automatically.

**Important (GLPI 11):** Assets are served from `plugins/auchanequipment/public/`. Do **not** create separate `js/` or `css/` folders at the plugin root — GLPI does not use them.

Verify `setup.php` starts with `<?php` only (no text or JSON before it).

### 1.2 Upgrade

Replace the full plugin folder → *Disable* → *Enable* (or your change process). Schema migration and asset sync run on load if needed.

### 1.3 Uninstall

*Disable* → *Uninstall* — drops plugin tables. **GLPI assets and tickets are kept.**

### 1.4 Requirements

| Component | Requirement |
|-----------|-------------|
| GLPI | 11.0.0+ |
| PHP | 8.1+ |
| SMTP | Recommended for manager notifications |

---

## 2. Permissions

| Action | GLPI right |
|--------|------------|
| Open **Configure** | `config` READ |
| Save settings / mappings | `config` UPDATE |
| Asset deployment diagnostics | `config` READ |
| FAR CSV import | CREATE on selected **asset type** |
| Asset plugin fields | UPDATE on each asset type |
| Ticket interventions | `ticket` UPDATE |

**Configure:** *Setup → Plugins → Auchan Equipment → Configure* (wrench), or *Setup → Configuration → Auchan Equipment*.

---

## 3. Configuration page

### 3.1 Service card

| Setting | Default | Purpose |
|---------|---------|---------|
| **Replacement threshold (%)** | 30 | Alert when repair cost ÷ acquisition price × 100 ≥ threshold (computers) |

### 3.2 Categories — serial number check

Check categories where:

- **Serial number** is required on **ticket create** (monitored categories).
- Central ticket **intervention** block applies.

Use the search/filter bar to find categories quickly (show all / show only checked / show only unchecked).

**At least one** category should be checked in production, or SN validation is disabled (warning on config page).

### 3.3 Manager email notifications

Map **Category** → **Manager (GLPI user)**. Email on ticket creation; requires SMTP.

### 3.4 FAR CSV import

See section 4.

### 3.5 Asset deployment diagnostics

Link on the config page (or direct URL):

`/plugins/auchanequipment/front/debug.assets.php`

Use this when JS/CSS assets fail to load. It shows:

- whether source files exist in `public/js` and `public/css`
- HTTP status for each asset URL (expect **200**)
- plugin version, GLPI version, filesystem paths

---

## 4. FAR CSV import

### 4.1 Asset type

Choose **Asset type** before mapping columns: Computer, Monitor, Printer, Phone, Network equipment, or Peripheral.

### 4.2 Entity

Import uses the **active GLPI entity** in session (entity **0** is valid).

### 4.3 File format

- Header row required; comma or semicolon (auto-detected); UTF-8 with optional BOM.
- Sample: `tools/sample_far_glpi.csv`.

### 4.4 Default column mapping (computers)

| CSV column (example) | Maps to |
|----------------------|---------|
| Magazin | Location (native GLPI `locations_id`) |
| Locatie in magazin | Position (plugin `auchan_position_id`) |
| Serial number | Asset serial |
| Model cantar | Model |
| OBS | Comments |
| Physical container | Auchan Asset Tracker physical container (`plugin_auchanassettracker_containers_id`). Accepts container id, code, name, or `Name (CODE)`. The asset must have a location. |

**Required in mapping:** serial and model.

### 4.5 Behaviour

| Rule | Result |
|------|--------|
| Same serial + entity + asset type | Update |
| New serial | Create |
| Duplicate serial in same file | All matching rows skipped |
| Serial on another asset type | Row skipped |
| Missing model/serial | Skip + error |
| Manufacturer / User | Matched by name, login, full name, or email, then written on create and update |

---

## 5. Plugin dropdowns

| Dropdown | Purpose |
|----------|---------|
| **Position** | Asset position in store |
| **Resolution type** | Ticket intervention — Incident tickets only (central UI; mandatory on solve / add solution) |
| **Solution type** | Ticket intervention — plugin-selected (monitored) categories |
| **Labour type** | `internal` / `external` |
| **Warranty answer** | Yes / No for covered by warranty |
| **Replaced part** | Catalog of parts technicians can mark as replaced; assign per ITIL category in plugin config |

---

## 6. Serial number check

Works on **both** interfaces:

| Interface | UI location | Script |
|-----------|-------------|--------|
| **Standard ticket create** | Top of new ticket form (`pre_item_form`) | `ticket-sn.js` |
| **GLPI Forms (self-service)** | Injected when monitored ITIL category is selected | `form-sn.js` |

### 6.1 User experience

1. User selects a monitored category.
2. **Serial number** field + **Check** button appear.
3. User enters serial and clicks **Check**.
4. On success: green card **Equipment identified** with Type, Name, Model, Location (if available).
5. On submit: server validates again (`Tickethook::preTicketAdd`) — ticket blocked if invalid.

### 6.2 Server endpoints

| URL | Purpose |
|-----|---------|
| `/plugins/auchanequipment/sncheck.php?sn=...` | AJAX serial lookup |
| `/plugins/auchanequipment/ajax/snconfig.php` | Forms client config JSON |

Opening `sncheck.php` without `?sn=` returns `{"ok":false,"reason":"empty"}` — this is normal.

### 6.3 Post-create

- SN field becomes **read-only** on existing tickets.
- Asset linked via `postTicketAdd`.
- Equipment status may change to **Under Repair**.

---

## 7. Database tables

| Table | Role |
|-------|------|
| `glpi_plugin_auchanequipment_computerfields` | 1:1 asset extension (`itemtype` + `items_id`) |
| `glpi_plugin_auchanequipment_ticketinterventions` | 1:1 ticket costs |
| `glpi_plugin_auchanequipment_pluginconfig` | Settings + CSV mappings JSON |
| `glpi_plugin_auchanequipment_sncategories` | Monitored categories |
| `glpi_plugin_auchanequipment_categorymanagers` | Category → manager |
| `glpi_plugin_auchanequipment_positions` | Positions |
| `glpi_plugin_auchanequipment_resolutiontypes` | Resolution types |
| `glpi_plugin_auchanequipment_solutiontypes` | Solution types |
| `glpi_plugin_auchanequipment_labourtypes` | Labour types |
| `glpi_plugin_auchanequipment_warrantyanswers` | Warranty yes/no |
| `glpi_plugin_auchanequipment_replacedparts` | Replaced parts catalog |
| `glpi_plugin_auchanequipment_categoryreplacedparts` | Category → replaced parts |
| `glpi_plugin_auchanequipment_ticketreplacedparts` | Ticket → selected replaced parts |

### 7.1 Replaced parts — Power BI / reporting

Use these tables and columns when building reports (Power BI, SQL, exports).

| Table | Column | Meaning |
|-------|--------|---------|
| `glpi_plugin_auchanequipment_replacedparts` | `id` | Part id |
| | `name` | Part label shown on the ticket form (e.g. Battery) |
| `glpi_plugin_auchanequipment_categoryreplacedparts` | `itilcategories_id` | GLPI ITIL category id (`glpi_itilcategories.id`) |
| | `replacedparts_id` | Part id allowed for that category |
| `glpi_plugin_auchanequipment_ticketreplacedparts` | `tickets_id` | Ticket id (`glpi_tickets.id`) |
| | `replacedparts_id` | Part selected on that ticket |

**Ticket form field name (POST):** `auchan_replaced_parts[]` (multi-select checkboxes).

**Useful joins**

```sql
-- Parts selected on each ticket (with labels)
SELECT
    t.id AS tickets_id,
    t.name AS ticket_title,
    p.id AS replacedparts_id,
    p.name AS replaced_part_name
FROM glpi_plugin_auchanequipment_ticketreplacedparts trp
INNER JOIN glpi_tickets t
    ON t.id = trp.tickets_id
INNER JOIN glpi_plugin_auchanequipment_replacedparts p
    ON p.id = trp.replacedparts_id;

-- Parts configured per category
SELECT
    c.id AS itilcategories_id,
    c.completename AS category_name,
    p.id AS replacedparts_id,
    p.name AS replaced_part_name
FROM glpi_plugin_auchanequipment_categoryreplacedparts crp
INNER JOIN glpi_itilcategories c
    ON c.id = crp.itilcategories_id
INNER JOIN glpi_plugin_auchanequipment_replacedparts p
    ON p.id = crp.replacedparts_id;
```

Parts are added manually in plugin config (Add / Edit / Remove). There is no automatic default catalog.

---

## 8. Logs

| File | Content |
|------|---------|
| `plugin_auchanequipment.log` | General plugin |
| `plugin_auchanequipment_manager_mail.log` | Mail stub when SMTP off |

---

## 9. Troubleshooting

| Symptom | Check |
|---------|--------|
| SN field missing on forms/tickets | Open **Asset deployment diagnostics** — all HTTP columns must be **200** |
| JS/CSS 404 in browser console | Deploy full `public/` folder; upgrade to **2.0.12+** (PHP wrappers); do **not** create root `js/`/`css/` |
| `{"ok":false,"reason":"empty"}` on every page | `setup.php` corrupted — first line must be `<?php` only |
| SN Check returns not found | Category monitored? Serial in correct entity? |
| SN field appears twice | Clear GLPI cache; redeploy 2.0.11+ |
| `obj[name].push is not a function` in console | Known GLPI **Fields** plugin issue; update Fields plugin |
| Import all zeros | Mappings vs headers; asset type; entity |
| No manager email | SMTP; mapping; user email |
| Intervention not shown | Category in monitored list |

### 9.1 Asset deployment checklist

1. Files on disk: `public/js/*.js`, `public/css/*.css`, `public/js/*.php` wrappers.
2. Diagnostic page: all HTTP = **200**.
3. Test URL: `/plugins/auchanequipment/js/ticket-sn.php` → JavaScript content.
4. Empty GLPI cache + hard browser refresh.

---

## 10. UAT handover

Handover checklist:

- [ ] Plugin **2.0.7** enabled on GLPI 11
- [ ] Asset deployment diagnostics — all HTTP **200**
- [ ] Monitored categories configured
- [ ] SN Check works on standard ticket + GLPI Forms
- [ ] Manager mappings + SMTP tested
- [ ] FAR mappings tested per asset type
- [ ] User + technician guides shared
