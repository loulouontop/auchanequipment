# Auchan Equipment Management — Administrator guide

For **GLPI administrators**: installation, plugin configuration, CSV import, integrations, and troubleshooting.

| Audience | Guide |
|----------|--------|
| Self-service users | [User guide](user-guide.md) |
| Technicians | [Technician guide](technician-guide.md) |
| Developers | [Technical architecture](technical-architecture.md) |

**Version:** 1.0.0 · **GLPI:** 11.0.0 – 11.9.x · **PHP:** 8.1+

---

## 1. Installation and upgrade

### 1.1 Install

1. Copy `auchanequipment` to `<glpi>/plugins/auchanequipment/`.
2. *Setup → Plugins* → **Install** then **Enable** on *Auchan Equipment Management*.

`install/install.sql` creates tables and seeds default dropdowns (solution type, labour type, warranty yes/no).

### 1.2 Upgrade

Replace files → *Disable* → *Enable* plugin (or your change process). Tables auto-create on load if missing.

### 1.3 Uninstall

*Disable* → *Uninstall* — drops plugin tables. **GLPI computers and tickets are kept.**

### 1.4 Requirements

| Component | Requirement |
|-----------|-------------|
| GLPI | 11.0.0+ |
| PHP | 8.1+ |
| SMTP | Recommended for manager notifications |
| GLPI Forms | Required for self-service serial validation flow |

---

## 2. Permissions

| Action | GLPI right |
|--------|------------|
| Open **Configure** | `config` READ |
| Save settings / mappings | `config` UPDATE |
| FAR CSV import | `computer` CREATE |
| Computer plugin fields | `computer` UPDATE |
| Ticket interventions | `ticket` UPDATE |

**Configure:** *Setup → Plugins → Auchan Equipment → Configure* (wrench), or *Setup → Configuration → Auchan Equipment*.

---

## 3. Configuration page

### 3.1 Service card

| Setting | Default | Purpose |
|---------|---------|---------|
| **Replacement threshold (%)** | 30 | Alert when repair cost ÷ acquisition price × 100 ≥ threshold |

### 3.2 Categories — serial number check

Check categories where:

- Self-service **form** validates serial (monitored categories).
- Central ticket **intervention** block is in scope.

**At least one** category should be checked in production, or SN validation is disabled (warning on config page).

### 3.3 Manager email notifications

Map **Category** → **Manager (GLPI user)**.

- Email sent on **ticket creation** for that category.
- User must have an email on their profile.
- Requires GLPI **SMTP** (not PHP `mail()` only). Otherwise messages go to stub log: `files/_log/plugin_auchanequipment_manager_mail.log`
- Each category only once across rows (UI prevents duplicates).

### 3.4 FAR CSV import

See section 4.

### 3.5 Import messages (last run)

Shows created/updated/skipped counts and line errors from the latest import.

---

## 4. FAR CSV import

### 4.1 Entity

Import uses the **active GLPI entity** in session (entity **0** is valid). On the config page, entity is resolved from session, user default, or profile.

Advise importers to select the correct entity (top right) before import.

### 4.2 File format

- Header row required; comma or semicolon (auto-detected); UTF-8 with optional BOM.
- Sample: `tools/sample_far_glpi.csv`

### 4.3 Default column mapping

| CSV column (example) | Maps to |
|----------------------|---------|
| Magazin | Location (store) |
| Locatie in magazin | Location (position in store) |
| Serial number | Computer serial |
| Model cantar | Computer model |
| OBS | Comments |

**Required in mapping:** serial, store, position, model.

### 4.4 Behaviour

| Rule | Result |
|------|--------|
| Same serial + entity | Update |
| New serial | Create (name = serial by default) |
| Missing store/position/model/serial | Skip + error line |
| Locations | Auto-create store and child `Store > Position` |
| Models | Auto-create if missing |

**Save mappings** before or during import (mappings saved on Import click).

### 4.5 Computer field mapping

Admins can map extra CSV columns to GLPI computer fields and plugin fields (acquisition date, price, warranty, position, etc.) via **Add mapping**.

---

## 5. Plugin dropdowns

Maintain under GLPI **Setup** (plugin-registered dropdowns):

| Dropdown | Purpose |
|----------|---------|
| **Position** | Computer position in store |
| **Solution type** | Ticket intervention |
| **Labour type** | `internal` / `external` (do not break `comment` codes) |
| **Warranty answer** | Yes / No for covered by warranty |

Defaults seeded on install.

---

## 6. GLPI Form integration

Edit `inc/formconfig.class.php` when the production form changes:

| Constant | Purpose |
|----------|---------|
| `REPORT_FORM_ID` | Self-service report form ID |
| `SN_QUESTION_ID` | Serial number question (`answers_X`) |
| `CATEGORY_QUESTION_ID` | Category question (0 = ticket category only) |
| `ASSET_QUESTION_ID` | Asset question |

Client script: `js/form-sn.js` (also under `public/js/`) — validates serial on form submit for monitored categories.

**Computer status:** *Under Repair* on form/link; *In Service* on ticket close (state names in `glpi_states`).

---

## 7. Database tables

| Table | Role |
|-------|------|
| `glpi_plugin_auchanequipment_computerfields` | 1:1 computer extension |
| `glpi_plugin_auchanequipment_ticketinterventions` | 1:1 ticket costs |
| `glpi_plugin_auchanequipment_pluginconfig` | Settings + CSV mappings JSON |
| `glpi_plugin_auchanequipment_sncategories` | Monitored categories |
| `glpi_plugin_auchanequipment_categorymanagers` | Category → manager |
| `glpi_plugin_auchanequipment_positions` | Positions |
| `glpi_plugin_auchanequipment_solutiontypes` | Solution types |
| `glpi_plugin_auchanequipment_labourtypes` | Labour types |
| `glpi_plugin_auchanequipment_warrantyanswers` | Warranty yes/no |

Plugin rows are **deleted** with computer/ticket (not FK set to 0).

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
| Import all zeros | Mappings vs CSV headers; entity; errors on config page |
| Form serial always fails | Category monitored? Serial in correct entity? `formconfig` IDs |
| Intervention not shown | Category in monitored list; central interface |
| Close ticket blocked | Intervention mandatory fields |
| No manager email | SMTP; mapping; user email; stub log |
| PDF no banner | `templates/servicecard-banner.jpeg` |
| Delete computer error | Plugin 1.0.0+ (delete hooks, empty `getDatabaseRelations`) |

---

## 10. UAT handover

Use [docs/README.md](README.md) testing schedule: users test this week, report next week for corrections.

Handover checklist:

- [ ] Plugin 1.0.0 enabled on GLPI 11
- [ ] Monitored categories configured
- [ ] Manager mappings + SMTP tested
- [ ] FAR mappings tested with sample CSV
- [ ] `formconfig.class.php` matches production form
- [ ] Positions populated
- [ ] User + technician guides shared with stores and IT
