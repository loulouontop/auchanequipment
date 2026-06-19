# Auchan Equipment Management - Administrator guide

For **GLPI administrators**: installation, plugin configuration, CSV import, integrations, and troubleshooting.

| Audience | Guide |
|----------|--------|
| Self-service users | [User guide](user-guide.md) |
| Technicians | [Technician guide](technician-guide.md) |
| Developers | [Technical architecture](technical-architecture.md) |

**Version:** 1.0.0 · **GLPI:** 11.0.0 - 11.9.x · **PHP:** 8.1+

---

## 1. Installation and upgrade

### 1.1 Install

1. Copy `auchanequipment` to `<glpi>/plugins/auchanequipment/`.
2. *Setup → Plugins* → **Install** then **Enable** on *Auchan Equipment Management*.

`install/install.sql` creates tables and seeds default dropdowns. On enable, existing databases are migrated automatically (`itemtype` + `items_id` on asset extension table).

### 1.2 Upgrade

Replace files → *Disable* → *Enable* plugin (or your change process). Schema migration runs on load if needed.

### 1.3 Uninstall

*Disable* → *Uninstall* — drops plugin tables. **GLPI assets and tickets are kept.**

### 1.4 Requirements

| Component | Requirement |
|-----------|-------------|
| GLPI | 11.0.0+ |
| PHP | 8.1+ |
| SMTP | Recommended for manager notifications |

**Note:** Serial validation uses the **standard ticket create** form (including self-service profiles with **advanced ticket creation**). GLPI Form builder integration is **not** used.

---

## 2. Permissions

| Action | GLPI right |
|--------|------------|
| Open **Configure** | `config` READ |
| Save settings / mappings | `config` UPDATE |
| FAR CSV import | CREATE on selected **asset type** (e.g. `computer`, `monitor`, …) |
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

**At least one** category should be checked in production, or SN validation is disabled (warning on config page).

### 3.3 Manager email notifications

Map **Category** → **Manager (GLPI user)**. Email on ticket creation; requires SMTP. Uses an Auchan-branded HTML template (red header, details table, ticket button) plus plain-text fallback.

### 3.4 FAR CSV import

See section 4.

### 3.5 Import messages (last run)

Shows created/updated/skipped counts and line errors from the latest import.

---

## 4. FAR CSV import

### 4.1 Asset type

Choose **Asset type** before mapping columns: Computer, Monitor, Printer, Phone, Network equipment, or Peripheral. Mappings and import apply to that type only.

### 4.2 Entity

Import uses the **active GLPI entity** in session (entity **0** is valid). Advise importers to select the correct entity before import.

### 4.3 File format

- Header row required; comma or semicolon (auto-detected); UTF-8 with optional BOM.
- CSV column names in **Asset field mapping** must match the file header **exactly** (e.g. `Magazin` and `Locatie in magazin` are distinct columns).
- Sample: `tools/sample_far_glpi.csv` (computer-oriented example; adapt headers for other types).

### 4.4 Default column mapping (computers)

| CSV column (example) | Maps to |
|----------------------|---------|
| Magazin | Location (native GLPI `locations_id`) |
| Locatie in magazin | Position (plugin `auchan_position_id`) |
| Serial number | Asset serial |
| Model cantar | Model |
| OBS | Comments |

**Required in mapping:** serial and model.

### 4.5 Behaviour

| Rule | Result |
|------|--------|
| Same serial + entity + asset type | Update |
| New serial | Create (name = serial by default) |
| **Duplicate serial in same file** | **All rows with that serial skipped** + one error per serial |
| **Serial on another asset type** | **Row skipped** + error (cross-type serial blocked) |
| Missing model/serial | Skip + error line |
| Location | Match by name or completename suffix (e.g. CSV `Leg-Fru` matches `Store > Leg-Fru`); create if missing |
| Position | Match or create plugin position |
| Models | Auto-create if missing |

**Save mappings** before or during import (mappings saved on Import click).

### 4.6 Asset field mapping

Map extra CSV columns to GLPI asset fields and plugin fields (acquisition date, price, warranty, position, etc.) via **Add mapping**. Plugin fields are available for **all** supported asset types in import.

---

## 5. Plugin dropdowns

| Dropdown | Purpose |
|----------|---------|
| **Position** | Asset position in store |
| **Solution type** | Ticket intervention |
| **Labour type** | `internal` / `external` (keep `comment` codes) |
| **Warranty answer** | Yes / No for covered by warranty |

---

## 6. Ticket serial number (no Form builder)

| Item | Detail |
|------|--------|
| UI | `pre_item_form` — serial field at top of **new ticket** |
| Script | `js/ticket-sn.js` — show/hide by category |
| Server | `Tickethook::preTicketAdd` — mandatory SN + lookup for monitored categories |
| Link | `Tickethook::postTicketAdd` — Item_Ticket + equipment follow-up |
| Status | `Computerstatus` — Under Repair / In Service by category |

**Computer status** state names in `glpi_states`: **Under Repair**, **In Service**.

---

## 7. Database tables

| Table | Role |
|-------|------|
| `glpi_plugin_auchanequipment_computerfields` | 1:1 asset extension (`itemtype` + `items_id`, unique) |
| `glpi_plugin_auchanequipment_ticketinterventions` | 1:1 ticket costs |
| `glpi_plugin_auchanequipment_pluginconfig` | Settings + CSV mappings JSON + `far_csv_asset_type` |
| `glpi_plugin_auchanequipment_sncategories` | Monitored categories |
| `glpi_plugin_auchanequipment_categorymanagers` | Category → manager |
| `glpi_plugin_auchanequipment_positions` | Positions |
| `glpi_plugin_auchanequipment_solutiontypes` | Solution types |
| `glpi_plugin_auchanequipment_labourtypes` | Labour types |
| `glpi_plugin_auchanequipment_warrantyanswers` | Warranty yes/no |

Legacy column `computers_id` may remain on upgraded installs; new data uses `itemtype` / `items_id`.

Plugin rows are **deleted** with asset/ticket (not FK set to 0).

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
| Plugin fails to enable | PHP error log; schema migration (`ensureSchema`) |
| Import all zeros | Mappings vs headers; asset type; entity; errors on config page |
| Duplicate serial in CSV | Fix file — all duplicate rows are skipped |
| Ticket SN always fails | Category monitored? Serial in correct entity? |
| Asset errors when saving **ticket** | Should not happen — report if acquisition/position errors appear on ticket create only |
| Intervention not shown | Category in monitored list |
| Close ticket blocked | Intervention mandatory fields |
| No manager email | SMTP; mapping; user email |
| PDF no banner | `templates/servicecard-banner.jpeg` |
| Asset fields missing | Asset type supported? Central interface? |

---

## 10. UAT handover

Use [docs/README.md](README.md) testing schedule.

Handover checklist:

- [ ] Plugin 1.0.0 enabled on GLPI 11
- [ ] Monitored categories configured
- [ ] Self-service profile uses advanced ticket creation (if applicable)
- [ ] Manager mappings + SMTP tested
- [ ] FAR mappings tested per asset type
- [ ] Positions populated
- [ ] User + technician guides shared
