# Auchan Equipment Management — Technical architecture

For developers maintaining the plugin. Functional behaviour is described in the [User](user-guide.md), [Technician](technician-guide.md), and [Administrator](administrator-guide.md) guides.

**Stack:** GLPI 11.x plugin, PHP 8.1+, MySQL/MariaDB, Twig (config UI), TCPDF (service card PDF), jQuery (central + forms).

---

## 1. Plugin layout

```
plugin/auchanequipment/
├── setup.php              # Version, bootstrap, plugin_init, hooks registration
├── hook.php               # install / uninstall / getDatabaseRelations (empty)
├── front/                 # HTTP entry points (config, export, dropdown CRUD)
├── ajax/                  # checkserial.php
├── inc/                   # PHP classes (domain logic)
├── templates/             # Twig (config, service card tab)
├── js/                    # custom-fields.js, form-sn.js, helpdesk-sn.js
├── css/
├── install/install.sql
├── templates/servicecard-banner.jpeg
└── docs/
```

Bootstrap (`plugin_auchanequipment_bootstrap`) loads all `inc/*.class.php` files listed in `setup.php`.

---

## 2. GLPI hooks

| Hook | Item | Handler | Role |
|------|------|---------|------|
| `post_item_form` | Computer, Ticket | `Formhook::postItemForm` | Render computer/ticket UI |
| `pre_item_add` | Computer, Ticket | `Formhook::pre*Add` | Validation; form SN on ticket add |
| `pre_item_update` | Computer, Ticket | `Formhook::pre*Update` | Validation; closure rules |
| `item_add` | Computer, Ticket, Item_Ticket, AnswersSet | various | Persist data, link assets, status |
| `item_update` | Computer, Ticket | `Formhook::post*Update` | Persist interventions/fields |
| `item_delete` / `item_purge` | Computer, Ticket | delete plugin rows | Avoid FK unique errors |
| `add_javascript` / `add_css` | central | custom-fields | Ticket/computer field sync |
| `config_page` | — | config.form.php | Plugin configure |
| `menu_toadd` | config | Menu | Optional config menu entry |

**Assets (central only):** `js/custom-fields.js` syncs `auchan_*` fields into GLPI asset form on save; skips computed warranty display field.

---

## 3. Data model

```mermaid
erDiagram
    glpi_computers ||--o| glpi_plugin_auchanequipment_computerfields : "1:1 computers_id"
    glpi_tickets ||--o| glpi_plugin_auchanequipment_ticketinterventions : "1:1 tickets_id"
    glpi_plugin_auchanequipment_sncategories }o--|| glpi_itilcategories : "monitored"
    glpi_plugin_auchanequipment_categorymanagers }o--|| glpi_itilcategories : "category"
    glpi_plugin_auchanequipment_categorymanagers }o--|| glpi_users : "manager"
    glpi_plugin_auchanequipment_computerfields }o--o| glpi_plugin_auchanequipment_positions : "position_id"
```

**Config storage:** `glpi_plugin_auchanequipment_pluginconfig` key/value:

- `repair_cost_threshold_percent`
- `far_csv_column_mappings` (JSON array of `{csv_column, field_key}`)

---

## 4. Self-service form flow

```mermaid
sequenceDiagram
    participant User
    participant FormJS as form-sn.js
    participant GLPI as GLPI Forms API
    participant Hook as Formanswerhook
    participant SN as Computersn

    User->>FormJS: Submit form
    FormJS->>FormJS: Category monitored?
    FormJS->>GLPI: SubmitAnswers (optional client check)
    GLPI->>Hook: preTicketAdd / validateFormSubmission
    Hook->>SN: findComputerBySerial
    alt not found
        Hook-->>User: Error message
    else found
        Hook->>Hook: SESSION validated computer id
        GLPI->>Hook: postTicketAdd
        Hook->>Hook: link computer + followup
        Hook->>Hook: Computerstatus Under Repair
    end
```

**Key classes:**

| Class | Role |
|-------|------|
| `Formconfig` | Hard-coded form/question IDs |
| `Formanswerhook` | Server validation, link, followup |
| `Computersn` | Serial lookup, autofill payload, RO messages |
| `Sncategory` | Monitored category IDs from DB |
| `Computerstatus` | State transitions |
| `Categorymanagernotify` | Deferred email on ticket create |

**Follow-up marker:** `--- Echipament asociat ---` (`Computersn::FOLLOWUP_MARKER`).

---

## 5. Central ticket / computer flow

```mermaid
flowchart LR
    subgraph Computer
        A[post_item_form] --> B[Computerfield UI]
        C[postComputerAdd/Update] --> D[saveForComputer]
    end
    subgraph Ticket
        E[post_item_form] --> F[Ticketintervention UI]
        G[preTicketUpdate close] --> H[validatePostForClosure]
        I[postTicketUpdate] --> J[saveForTicket]
    end
```

**Ticket intervention visibility:** `Formui::shouldShowTicketForm` + `Sncategory::isMonitored` + central interface only.

**Closure validation:** `Ticketintervention::validatePostForClosure` when status → closed/solved.

---

## 6. FAR CSV import

```mermaid
flowchart TD
    A[config.form.php POST import_far] --> B[Entityhelper::resolveImportEntityId]
    B --> C[FarCsvImport::importFromPath]
    C --> D[Farcsvconfig::buildHeaderIndexMap]
    D --> E{validateHeaderMap}
    E -->|fail| F[errors + return]
    E -->|ok| G[foreach row importCsvRow]
    G --> H[Location hierarchy]
    G --> I[Computer add/update]
    G --> J[Computerfield::saveForComputer]
```

| Class | Role |
|-------|------|
| `Farcsvconfig` | Mappings CRUD, field choices, header validation |
| `Farcsvimport` | Row processing, location/model resolution |
| `Entityhelper` | Active entity resolution (incl. entity 0) |

Delimiter detection: `FarCsvImport::detectCsvDelimiter`.

---

## 7. Service card

| Class | Role |
|-------|------|
| `Servicecard` | Tab UI data: `buildForComputer`, tickets, totals, threshold |
| `Servicecardpdf` | TCPDF build; banner from `templates/servicecard-banner.jpeg` |
| `Servicecarddocument` | Attach PDF to `glpi_documents` + link to computer |
| `Pluginconfig` | Threshold % |

Export entry: `front/servicecard.export.php`.

---

## 8. Helpdesk (legacy ticket create)

| Class | Role |
|-------|------|
| `Helpdesktickethook` | SN field + Check SN on new helpdesk ticket |
| `ajax/checkserial.php` | AJAX serial lookup |

Uses same `Sncategory` monitored list as forms.

---

## 9. Security

- CSRF on config POST actions.
- Import and config gated by GLPI rights.
- Serial search respects entity scope (`Computersn::getEntityScope`).
- No `getDatabaseRelations` FK nullify (prevents unique key violation on `computers_id`).

---

## 10. Extension points

| Change | Where |
|--------|--------|
| New form / question IDs | `inc/formconfig.class.php` |
| Monitored categories | Config UI → `Sncategory` |
| CSV columns | Config UI → `Farcsvconfig` |
| Not-found message | `Computersn::MSG_NOT_FOUND_DEFAULT` |
| Dropdown labels | Plugin dropdown tables + seed |
| PDF layout | `Servicecardpdf` |
| New computer/ticket fields | `Computerfield`, `Ticketintervention`, `Formui`, hooks |

---

## 11. Version

Declared in `setup.php`: `PLUGIN_AUCHANEQUIPMENT_VERSION` (currently **1.0.0**).
