<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Preparation\Preparation;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/quote.php';

$base = quoteFlow();
$phases = [];
$inputs = [];
$steps = [];
foreach (['sanitize', 'validate', 'transform', 'construct'] as $phase) {
    $steps[$phase] = static function ($input) use ($base, $phase, &$phases, &$inputs) {
        $phases[] = $phase;
        $inputs[$phase] = $input;

        return ($base->preparation->{$phase})($input);
    };
}
$flow = new Flow(new Preparation(...$steps), $base->pipeline, $base->retention);
$raw = QuoteInput::decode(['label' => '  Order One  ', 'quantity' => 2, 'unitPrice' => 0, 'admin' => true]);
$result = $flow->run($raw);
if ($phases !== ['sanitize', 'validate', 'transform', 'construct']
    || $inputs['validate'] !== $inputs['transform']
    || $inputs['validate']->label !== 'Order One'
    || $raw->label !== '  Order One  '
    || $result->run?->state->data !== ['reference' => 'order-one', 'totalCentavos' => 2500, 'moeda' => 'BRL']) {
    throw new RuntimeException('Unexpected quote or preparation order');
}

$phases = [];
$invalid = $flow->run(new QuoteInput('   ', 101));
if ($phases !== ['sanitize', 'validate'] || !$invalid->isRejected()
    || array_column($invalid->errors, 'field') !== ['label', 'quantity']) {
    throw new RuntimeException('Invalid input should stop before transformation');
}
foreach ([[], ['label' => 'Order', 'quantity' => '2']] as $malformed) {
    try {
        QuoteInput::decode($malformed);
        throw new RuntimeException('Malformed body accepted');
    } catch (InvalidArgumentException) {
        // Rejected before constructing a typed input.
    }
}
echo "Quote passed: one clean object, two rejected fields, malformed input refused.\n";
