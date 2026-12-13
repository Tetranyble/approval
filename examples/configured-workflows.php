<?php

// Use as approval.catalog.workspaces[<host workspace identifier>].
// Position holders are assigned through the management API, not source code.
$definitions = require __DIR__.'/revisable-workflows.php';
$position = static fn (string $key, string $name, string $source = 'MANAGED'): array => [
    'key' => $key, 'name' => $name, 'source' => $source, 'required' => true,
];
$requisition = [
    $position('UNIT_HEAD', 'Selected Unit Head', 'REQUEST'),
    $position('INTERNAL_CONTROL_AUDIT', 'Internal Control & Audit'),
    $position('MD_CEO', 'MD/CEO'),
];
$change = [
    $position('CHANGE_MANAGER_CISO', 'Change Manager / CISO'),
    $position('PRODUCT_LEAD', 'Product Lead'),
    $position('HEAD_OF_OPERATIONS', 'Head of Operations'),
    $position('BUSINESS_SPONSOR', 'Business Sponsor'),
    $position('CTO', 'CTO'),
    $position('MD_CEO', 'MD/CEO'),
];
foreach ($definitions as $key => &$definition) {
    unset($definition['workspace_id']);
    $definition['stages'][0]['assignment'] = [
        'strategy' => 'CONFIGURED',
        'positions' => $key === 'payment_requisition' ? $requisition : $change,
    ];
}
unset($definition);

return array_values($definitions);
