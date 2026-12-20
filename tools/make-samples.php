<?php

/**
 * Generates the evaluation set: ten synthetic invoices in three layouts, the
 * expected extraction for each, and the scripted model answers the fake
 * provider replays. Nothing here is customer data; the suppliers, addresses
 * and amounts are invented.
 *
 * Run with: php tools/make-samples.php
 */

require __DIR__.'/../vendor/autoload.php';

use Dompdf\Dompdf;

$root = dirname(__DIR__);

$invoices = [
    [
        'supplier' => 'Northwind Trading FZE',
        'number' => 'INV-2026-0031',
        'issuedAt' => '2026-11-04',
        'dueAt' => '2026-12-04',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'lines',
        'plan' => 'ok',
        'items' => [
            ['API integration package', 2, 250000],
            ['Developer training workshop', 1, 30000],
        ],
    ],
    [
        'supplier' => 'Cedar & Co',
        'number' => 'INV-2026-0032',
        'issuedAt' => '2026-11-06',
        'dueAt' => '2026-12-06',
        'currency' => 'USD',
        'taxBasisPoints' => 0,
        'layout' => 'lines',
        'plan' => 'ok',
        'items' => [
            ['Brand identity refresh', 1, 180000],
        ],
    ],
    [
        'supplier' => 'Levant Logistics SAL',
        'number' => 'INV-2026-0033',
        'issuedAt' => '2026-11-09',
        'dueAt' => '2026-12-09',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'table',
        'plan' => 'ok',
        'items' => [
            ['Freight forwarding, Beirut to Jebel Ali', 1, 145000],
            ['Customs clearance fee', 1, 62000],
            ['Warehouse handling, 3 days', 3, 15000],
        ],
    ],
    [
        'supplier' => 'Blue Harbor Ltd',
        'number' => 'INV-2026-0034',
        'issuedAt' => '2026-11-11',
        'dueAt' => '2026-12-11',
        'currency' => 'EUR',
        'taxBasisPoints' => 1900,
        'layout' => 'table',
        'plan' => 'ok',
        'items' => [
            ['Marine survey report', 1, 220000],
            ['Port agency retainer', 2, 95000],
        ],
    ],
    [
        'supplier' => 'Atlas Retail Group',
        'number' => 'INV-2026-0035',
        'issuedAt' => '2026-11-13',
        'dueAt' => '2026-12-13',
        'currency' => 'AED',
        'taxBasisPoints' => 500,
        'layout' => 'labels',
        'plan' => 'ok',
        'items' => [
            ['Store fixture installation', 1, 480000],
            ['POS terminal configuration', 4, 45000],
            ['Staff training session', 2, 60000],
            ['Onsite support, half day', 1, 75000],
        ],
    ],
    [
        'supplier' => 'Meridian Apps',
        'number' => 'INV-2026-0036',
        'issuedAt' => '2026-11-16',
        'dueAt' => '2026-12-16',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'labels',
        'plan' => 'ok',
        'items' => [
            ['Mobile app maintenance, November', 1, 160000],
            ['Crash triage and hotfix', 3, 24000],
        ],
    ],
    [
        'supplier' => 'Olive Branch Studio',
        'number' => 'INV-2026-0037',
        'issuedAt' => '2026-11-18',
        'dueAt' => '2026-12-18',
        'currency' => 'EUR',
        'taxBasisPoints' => 0,
        'layout' => 'lines',
        'plan' => 'repair',
        'items' => [
            ['Illustration set, 12 pieces', 1, 132000],
        ],
    ],
    [
        'supplier' => 'Sunspire Digital',
        'number' => 'INV-2026-0038',
        'issuedAt' => '2026-11-20',
        'dueAt' => '2026-12-20',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'table',
        'plan' => 'repair',
        'items' => [
            ['SEO audit', 1, 85000],
            ['Content production, 8 articles', 8, 18000],
            ['Analytics dashboard', 1, 120000],
        ],
    ],
    [
        'supplier' => 'Horizon Data Systems',
        'number' => 'INV-2026-0039',
        'issuedAt' => '2026-11-23',
        'dueAt' => '2026-12-23',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'lines',
        'plan' => 'fallback',
        'items' => [
            ['Database migration engagement', 1, 310000],
            ['Post-migration support, 10 hours', 10, 12000],
        ],
    ],
    [
        'supplier' => 'Cedrus Cloud Services',
        'number' => 'INV-2026-0041',
        'issuedAt' => '2026-11-27',
        'dueAt' => '2026-12-27',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'inline',
        'plan' => 'ok',
        'items' => [
            ['Cloud hosting, annual', 1, 420000],
            ['Backup storage, 2 TB', 2, 38000],
        ],
    ],
    [
        'supplier' => 'Harbourline Shipping Agency',
        'number' => 'INV-2026-0042',
        'issuedAt' => '2026-11-28',
        'dueAt' => '2026-12-28',
        'currency' => 'USD',
        'taxBasisPoints' => 1100,
        'layout' => 'wrapped',
        'plan' => 'ok',
        'items' => [
            ['Container handling and terminal charges for the Jebel Ali shipment', 2, 145000],
            ['Documentation and bill of lading', 1, 55000],
        ],
    ],
    [
        'supplier' => 'Zayed Facilities LLC',
        'number' => 'INV-2026-0040',
        'issuedAt' => '2026-11-25',
        'dueAt' => '2026-12-25',
        'currency' => 'AED',
        'taxBasisPoints' => 500,
        'layout' => 'labels',
        'plan' => 'ok',
        'items' => [
            ['AC maintenance, quarterly', 2, 38000],
            ['Emergency callout', 1, 95000],
        ],
    ],
];

$money = static function (int $cents): string {
    return number_format($cents / 100, 2, '.', ',');
};

$build = static function (array $invoice): array {
    $items = [];
    $subtotal = 0;

    foreach ($invoice['items'] as [$description, $quantity, $unitPriceCents]) {
        $amount = $quantity * $unitPriceCents;
        $subtotal += $amount;
        $items[] = [
            'description' => $description,
            'quantity' => $quantity,
            'unitPriceCents' => $unitPriceCents,
            'amountCents' => $amount,
        ];
    }

    $tax = intdiv($subtotal * $invoice['taxBasisPoints'] + 5_000, 10_000);

    return [
        'supplier' => $invoice['supplier'],
        'invoiceNumber' => $invoice['number'],
        'issuedAt' => $invoice['issuedAt'],
        'dueAt' => $invoice['dueAt'],
        'currency' => $invoice['currency'],
        'subtotalCents' => $subtotal,
        'taxCents' => $tax,
        'totalCents' => $subtotal + $tax,
        'lineItems' => $items,
    ];
};

$renderHtml = static function (array $invoice, array $expected) use ($money): string {
    $rows = '';

    if ($invoice['layout'] === 'table') {
        foreach ($expected['lineItems'] as $item) {
            $rows .= sprintf(
                '<tr><td>%s</td><td align="right">%d</td><td align="right">%s</td><td align="right">%s</td></tr>',
                htmlspecialchars($item['description']),
                $item['quantity'],
                $money($item['unitPriceCents']),
                $money($item['amountCents']),
            );
        }

        $table = '<table width="100%" cellpadding="6" style="border-collapse: collapse; border: 1px solid #999;">
            <tr style="background:#eee;"><th align="left">Description</th><th align="right">Qty</th><th align="right">Unit price</th><th align="right">Amount</th></tr>'
            .$rows.'</table>';
    } elseif ($invoice['layout'] === 'inline') {
        foreach ($expected['lineItems'] as $item) {
            $rows .= sprintf(
                '<p>%d x %s @ %s = %s</p>',
                $item['quantity'],
                htmlspecialchars($item['description']),
                $money($item['unitPriceCents']),
                $money($item['amountCents']),
            );
        }

        $table = $rows;
    } elseif ($invoice['layout'] === 'wrapped') {
        foreach ($expected['lineItems'] as $item) {
            $rows .= sprintf(
                '<p>%s<br>%d %s %s</p>',
                htmlspecialchars($item['description']),
                $item['quantity'],
                $money($item['unitPriceCents']),
                $money($item['amountCents']),
            );
        }

        $table = $rows;
    } else {
        foreach ($expected['lineItems'] as $item) {
            $separator = $invoice['layout'] === 'lines' ? ' | ' : '&nbsp;&nbsp;&nbsp;';
            $rows .= sprintf(
                '<p>%s%s%d%s%s%s%s</p>',
                htmlspecialchars($item['description']),
                $separator,
                $item['quantity'],
                $separator,
                $money($item['unitPriceCents']),
                $separator,
                $money($item['amountCents']),
            );
        }

        $table = $rows;
    }

    $labels = $invoice['layout'] === 'labels'
        ? ['supplier' => 'Bill from', 'number' => 'Invoice #', 'issued' => 'Issued', 'due' => 'Payment due', 'total' => 'Amount due']
        : ['supplier' => 'Supplier', 'number' => 'Invoice number', 'issued' => 'Invoice date', 'due' => 'Due date', 'total' => 'Total'];

    $taxLabel = $invoice['taxBasisPoints'] === 0
        ? 'Tax'
        : sprintf('Tax (%s%%)', rtrim(rtrim(number_format($invoice['taxBasisPoints'] / 100, 2, '.', ''), '0'), '.'));

    return sprintf(
        '<html><body style="font-family: Helvetica, Arial, sans-serif; font-size: 12px; color: #111;">
            <h1 style="font-size: 20px; margin-bottom: 2px;">%s</h1>
            <p style="color:#666; margin-top:0;">%s<br>Beirut, Lebanon</p>
            <h2 style="font-size: 16px;">Invoice</h2>
            <p>%s: %s<br>%s: %s<br>%s: %s<br>%s: %s<br>Currency: %s</p>
            %s
            <p style="margin-top: 18px;">Subtotal: %s<br>%s: %s<br>%s: %s</p>
            <p style="color:#666; font-size: 10px;">Payment terms: 30 days. Thank you for your business.</p>
        </body></html>',
        htmlspecialchars($invoice['supplier']),
        htmlspecialchars($invoice['supplier']),
        $labels['supplier'],
        htmlspecialchars($invoice['supplier']),
        $labels['number'],
        htmlspecialchars($expected['invoiceNumber']),
        $labels['issued'],
        $expected['issuedAt'],
        $labels['due'],
        $expected['dueAt'],
        $expected['currency'],
        $table,
        $money($expected['subtotalCents']),
        $taxLabel,
        $money($expected['taxCents']),
        $labels['total'],
        $money($expected['totalCents']),
    );
};

/**
 * The scripted answers the fake provider replays. "ok" answers correctly on the
 * first attempt. "repair" answers with a defect that validation catches and
 * then corrects it. "fallback" gets it wrong twice, which is the case the
 * rule-based parser has to rescue.
 */
$scriptedAnswer = static function (array $expected, string $defect): array {
    $answer = $expected;

    return match ($defect) {
        'date_format' => array_merge($answer, ['issuedAt' => str_replace('-', '/', $expected['issuedAt'])]),
        'total_mismatch' => array_merge($answer, ['totalCents' => $expected['totalCents'] + 100]),
        'missing_currency' => array_merge($answer, ['currency' => '']),
        'not_json' => [],
        default => $answer,
    };
};

$created = 0;

foreach ($invoices as $invoice) {
    $expected = $build($invoice);

    $html = $renderHtml($invoice, $expected);
    $dompdf = new Dompdf(['isRemoteEnabled' => false]);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4');
    $dompdf->render();

    file_put_contents($root.'/eval/invoices/'.$invoice['number'].'.pdf', $dompdf->output());
    file_put_contents(
        $root.'/eval/expected/'.$invoice['number'].'.json',
        json_encode($expected, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
    );

    $attempts = match ($invoice['plan']) {
        'repair' => [
            ['defect' => 'date_format', 'latencyMs' => 980],
            ['defect' => 'none', 'latencyMs' => 1010],
        ],
        'fallback' => [
            ['defect' => 'not_json', 'latencyMs' => 870],
            ['defect' => 'total_mismatch', 'latencyMs' => 915],
        ],
        default => [
            ['defect' => 'none', 'latencyMs' => 940],
        ],
    };

    $fixture = ['invoiceNumber' => $invoice['number'], 'attempts' => []];

    foreach ($attempts as $attempt) {
        $answer = $scriptedAnswer($expected, $attempt['defect']);

        $fixture['attempts'][] = [
            'content' => $attempt['defect'] === 'not_json'
                ? 'I am sorry, I cannot read this document.'
                : json_encode($answer, JSON_UNESCAPED_SLASHES),
            'promptTokens' => 940,
            'completionTokens' => 180,
            'latencyMs' => $attempt['latencyMs'],
        ];
    }

    file_put_contents(
        $root.'/eval/fixtures/'.$invoice['number'].'.json',
        json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
    );

    $created++;
}

echo "generated {$created} sample invoices in eval/invoices, eval/expected and eval/fixtures\n";
