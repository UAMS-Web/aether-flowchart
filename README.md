# Aether Flowchart

A Statamic add-on for a Flowchart page builder block that shows a process as numbered steps and a chart.

The add-on registers the Flowchart block (handle `uamsweb_block_flowchart`) in the page builder's Interactive group. The block holds only its heading and prints nothing yet: the steps, the fieldtype, the text version and the chart are filed as this repository's issues.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) 0.9 or later, which Composer installs with the add-on

## Installation

```bash
composer require uams-web/aether-flowchart
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-flowchart-config
```

To leave the block out of the page builder's picker, list `uamsweb_block_flowchart` in the page builder's `aether-page-builder.blocks.disabled` config.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
