# Aether Flowchart

A Statamic add-on for a Flowchart page builder block that shows a process as numbered steps and a chart.

The add-on holds no features yet. The block, its fieldtype, the Control Panel editor and the rendering are filed as this repository's issues, starting with [`UAMS-Web/aether-flowchart#4`](https://github.com/UAMS-Web/aether-flowchart/issues/4).

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-flowchart
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-flowchart-config
```

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
