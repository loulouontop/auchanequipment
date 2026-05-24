# Auchan Equipment Management — documentation

Plugin version **1.0.0** for GLPI **11.0+** (PHP **8.1+**).

## Guides

| Document | Audience |
|----------|----------|
| [User guide (self-service)](user-guide.md) | Store staff / end users submitting GLPI helpdesk **Forms** |
| [Technician guide](technician-guide.md) | Technicians in the **central** interface (tickets, computers, service card) |
| [Administrator guide](administrator-guide.md) | GLPI administrators (install, plugin configuration, import) |
| [Technical architecture](technical-architecture.md) | Developers and technical maintainers |

## UAT and feedback schedule

**This week:** test the plugin against your requirements document and real scenarios (forms, tickets, import, service card, notifications). Note anything that is missing, wrong, or does not behave as described in the requirements.

**Next week:** send your test report. Corrections and adjustments will be planned based on that report. Some gaps may be due to requirements not fully captured in the first version of the docs or plugin — the report helps align behaviour with what you expect.

Report to your project contact or administrator with:

- Steps to reproduce
- Expected vs actual behaviour
- Screenshots or ticket/computer IDs when useful

## Quick links

- **Configuration:** *Setup → Plugins → Auchan Equipment → Configure*
- **Sample CSV:** `tools/sample_far_glpi.csv`
- **Plugin log:** `files/_log/plugin_auchanequipment.log`
- **Changelog:** [../CHANGELOG.md](../CHANGELOG.md)
