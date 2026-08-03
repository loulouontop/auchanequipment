# Auchan Equipment Management (GLPI 11 plugin)

**Version 2.0.12** — asset extension fields, serial validation (tickets + GLPI Forms), interventions, FAR CSV import, service card, manager notifications.

## Requirements

- GLPI **11.0.0** or later (up to 11.9.x)
- PHP **8.1+**

## Features (summary)

- **Ticket create:** serial number + Check button (monitored categories), link asset, equipment follow-up
- **GLPI Forms:** SN field when monitored ITIL category is selected
- **Assets:** acquisition, warranty, position on Computer, Monitor, Printer, Phone, Network equipment, Peripheral
- **Ticket close:** intervention costs (monitored categories)
- **FAR CSV:** import by asset type; duplicate serial detection
- **Service card:** computer tab, PDF, repair vs acquisition threshold
- **Diagnostics:** asset deployment page for JS/CSS troubleshooting

## Documentation

| Guide | Audience |
|-------|----------|
| [Documentation index](docs/README.md) | Overview |
| [User guide](docs/user-guide.md) | Self-service (tickets + forms) |
| [Technician guide](docs/technician-guide.md) | Central interface |
| [Administrator guide](docs/administrator-guide.md) | Install, configuration, CSV import |
| [Technical architecture](docs/technical-architecture.md) | Developers |

## Install

1. Copy this folder to `<glpi>/plugins/auchanequipment/` (**include the `public/` directory**).
2. *Setup → Plugins* → **Install** then **Enable**.
3. Verify: *Configure* → **Open asset deployment diagnostics** — all HTTP columns should be **200**.

## Configuration

*Setup → Plugins → Auchan Equipment → Configure*

Sample CSV: [tools/sample_far_glpi.csv](tools/sample_far_glpi.csv)
