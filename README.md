# Auchan Equipment Management (GLPI 11 plugin)

**Version 1.0.0** — equipment fields, ticket interventions, self-service serial validation, FAR CSV import, service card, manager notifications.

## Requirements

- GLPI **11.0.0** or later (tested up to 11.9.x)
- PHP **8.1+**
- GLPI **Forms** for self-service flows

## Documentation

| Guide | Audience |
|-------|----------|
| [Documentation index](docs/README.md) | Overview + UAT schedule |
| [User guide](docs/user-guide.md) | Self-service / helpdesk **Forms** |
| [Technician guide](docs/technician-guide.md) | Central interface: tickets, computers, service card |
| [Administrator guide](docs/administrator-guide.md) | Install, configuration, CSV import |
| [Technical architecture](docs/technical-architecture.md) | Developers |

## Install

1. Copy this folder to `<glpi>/plugins/auchanequipment/`.
2. *Setup → Plugins* → **Install** then **Enable**.

## Configuration

*Setup → Plugins → Auchan Equipment → Configure*

Sample CSV: [tools/sample_far_glpi.csv](tools/sample_far_glpi.csv)

## Changelog

[CHANGELOG.md](CHANGELOG.md)
