# Auchan Equipment Management - documentation

Plugin version **2.0.12** for GLPI **11.0+** (PHP **8.1+**).

## Guides

| Document | Audience |
|----------|----------|
| [User guide (self-service)](user-guide.md) | Store staff — tickets and GLPI Forms |
| [Technician guide](technician-guide.md) | Technicians in the **central** interface |
| [Administrator guide](administrator-guide.md) | Install, configuration, import, troubleshooting |
| [Technical architecture](technical-architecture.md) | Developers and technical maintainers |

## Key features (v2.0.x)

- **Serial number check** on standard tickets and **GLPI Forms** (monitored ITIL categories)
- **Check** button with **Equipment identified** success card (Type, Name, Model, Location)
- Server-side validation on ticket submit
- Asset extension fields, ticket interventions, FAR CSV import, service card, manager notifications
- **Asset deployment diagnostics** for troubleshooting JS/CSS loading on UAT/production

## Quick links

| Resource | Path |
|----------|------|
| **Configuration** | *Setup → Plugins → Auchan Equipment → Configure* |
| **Asset diagnostics** | `/plugins/auchanequipment/front/debug.assets.php` |
| **Sample CSV** | `tools/sample_far_glpi.csv` |
| **Plugin log** | `files/_log/plugin_auchanequipment.log` |

## UAT and feedback

Report issues with:

- Steps to reproduce
- Expected vs actual behaviour
- Screenshot of **Asset deployment diagnostics** (if SN field or assets fail to load)
