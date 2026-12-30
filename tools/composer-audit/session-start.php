<?php

/*
 * composer audit when a Claude session starts (SessionStart hook of
 * .claude/settings.json): once a day, and again when composer.lock changes.
 *
 * Same file in every project: see the shared recipe claude-composer-audit.md.
 *
 * Prints nothing when all is well, else one line for the user (systemMessage)
 * and for Claude (additionalContext). Only counts, severities and package
 * names: the full list can be tens of KB. It reports, it never updates.
 *
 * Run it by hand: php tools/composer-audit/session-start.php --force
 */

const TIMEOUT_SECONDS = 20;

$root = dirname(__DIR__, 2);
$stampFile = $root.'/var/composer-audit.stamp';
$stamp = date('Y-m-d').' '.hash_file('xxh128', $root.'/composer.lock');

if (!in_array('--force', $argv, true) && is_file($stampFile) && file_get_contents($stampFile) === $stamp) {
    exit(0);
}

$report = static function (string $message): void {
    echo json_encode([
        'systemMessage' => $message,
        'hookSpecificOutput' => [
            'hookEventName' => 'SessionStart',
            'additionalContext' => $message.' (daily check, tools/composer-audit/session-start.php. The user sees this line too. Do not run composer update unless asked.)',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
};

// exit code ignored: composer returns 1 when it finds advisories, the JSON tells that apart from a failure
exec(sprintf(
    'cd %s && timeout %d php composer.phar audit --locked --abandoned=ignore --format=json --no-interaction 2>/dev/null',
    escapeshellarg($root),
    TIMEOUT_SECONDS,
), $output);
$audit = json_decode(implode("\n", $output), true);

if (!isset($audit['advisories'])) {
    // no stamp: the next session tries again
    $report('composer audit could not run (no network, or a blocked address?): security advisories not checked.');
    exit(0);
}

// var/ may be missing in a fresh checkout
if (is_dir(dirname($stampFile))) {
    file_put_contents($stampFile, $stamp);
}

if ([] === $audit['advisories']) {
    exit(0);
}

$severities = [];
foreach ($audit['advisories'] as $advisories) {
    foreach ($advisories as $advisory) {
        $severity = $advisory['severity'] ?? 'unknown';
        $severities[$severity] = ($severities[$severity] ?? 0) + 1;
    }
}
$order = ['critical', 'high', 'medium', 'low'];
uksort($severities, static fn ($a, $b) => (array_search($a, $order, true) === false ? 9 : array_search($a, $order, true)) <=> (array_search($b, $order, true) === false ? 9 : array_search($b, $order, true)));

$packages = array_keys($audit['advisories']);
$names = implode(', ', array_slice($packages, 0, 6));
if (count($packages) > 6) {
    $names .= sprintf(' and %d more', count($packages) - 6);
}

$report(sprintf(
    'composer audit: %d security advisories (%s) in %s. Details: php composer.phar audit --locked',
    array_sum($severities),
    implode(', ', array_map(static fn ($severity, $count) => "$count $severity", array_keys($severities), $severities)),
    $names,
));
