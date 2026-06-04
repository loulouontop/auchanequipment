# Auchan Equipment Management (GLPI 11 plugin)

**Version 1.0.0** — asset extension fields, ticket serial validation, interventions, FAR CSV import (multi-asset), service card, manager notifications.

## Requirements

- GLPI **11.0.0** or later (up to 11.9.x)
- PHP **8.1+**

## Features (summary)

- **Ticket create:** serial number (monitored categories), link computer, equipment follow-up
- **Assets:** acquisition, warranty, position on Computer, Monitor, Printer, Phone, Network equipment, Peripheral
- **Ticket close:** intervention costs (monitored categories)
- **FAR CSV:** import by asset type; duplicate serial detection in file
- **Service card:** computer tab, PDF, repair vs acquisition threshold

## Documentation

| Guide | Audience |
|-------|----------|
| [Documentation index](docs/README.md) | Overview + UAT schedule |
| [User guide](docs/user-guide.md) | Self-service ticket creation |
| [Technician guide](docs/technician-guide.md) | Central interface |
| [Administrator guide](docs/administrator-guide.md) | Install, configuration, CSV import |
| [Technical architecture](docs/technical-architecture.md) | Developers |

## Install

1. Copy this folder to `<glpi>/plugins/auchanequipment/`.
2. *Setup → Plugins* → **Install** then **Enable**.

## Configuration

*Setup → Plugins → Auchan Equipment → Configure*

Sample CSV: [tools/sample_far_glpi.csv](tools/sample_far_glpi.csv)
