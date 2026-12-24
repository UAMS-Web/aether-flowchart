<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-flowchart`), so
| `config('aether-flowchart.some_key')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-flowchart-config
|
| The add-on has no settings yet, so the array is empty. Give each setting
| added later a comment saying what it does and which values it takes, and a
| default that is safe to leave unset.
|
| Turning the Flowchart block off is not a setting here: list its handle,
| `uamsweb_block_flowchart`, in the page builder's own
| `aether-page-builder.blocks.disabled` config.
|
*/

return [];
