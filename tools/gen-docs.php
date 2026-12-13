<?php

/**
 * This file is part of milpa/state-machine — zero-ORM declarative state transitions for Milpa apps.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/state-machine
 */

declare(strict_types=1);

/**
 * Generates the static API reference site for milpa/state-machine.
 *
 * Thin entry over the family docs generator (`Milpa\Docs\SiteGenerator`,
 * shipped inside the milpa/core dist and pulled in here as a dev-only tool):
 * reflects over `src/`, renders one `mui-api`-styled page per public type
 * wrapped in the `mui-docs` shell, a nav, a per-page table of contents, and
 * `index.html`.
 *
 * Usage: php tools/gen-docs.php --out <dir> [--css-base <url>] [--version <v>]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$opts = getopt('', ['out:', 'css-base:', 'version:']);
$out = is_string($opts['out'] ?? null) ? $opts['out'] : 'build/docs';
$cssBase = is_string($opts['css-base'] ?? null) ? $opts['css-base'] : 'https://cdn.jsdelivr.net/npm/@milpa/design@0.8.0';

$version = is_string($opts['version'] ?? null) ? $opts['version'] : null;
if ($version === null) {
    $manifest = dirname(__DIR__) . '/.github/.release-please-manifest.json';
    $data = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
    $version = is_array($data) && is_string($data['.'] ?? null) ? $data['.'] : 'dev';
}

$config = new Milpa\Docs\SiteConfig(
    brand: 'Milpa State Machine',
    nsPrefix: 'Milpa\\StateMachine\\',
    installCommand: 'composer require milpa/state-machine',
    repoUrl: 'https://github.com/getmilpa/state-machine',
    pagesUrl: 'https://getmilpa.github.io/state-machine/',
    heroParagraph: 'Zero-ORM declarative <strong>state machine</strong> and state-aware filtered queries '
        . 'for Milpa: immutable graphs, terminal states, guards, Open/Closed extensions, and typed '
        . 'refusal responses over <code>milpa/data</code> <code>RepositoryInterface</code>.',
    utmContent: 'state-machine',
);

$count = (new Milpa\Docs\SiteGenerator(dirname(__DIR__) . '/src', $out, $cssBase, $version, $config))->generate();

echo "generated {$count} page(s) to {$out} (v{$version}, css-base: {$cssBase})\n";
exit(0);
