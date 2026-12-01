<?php
require_once dirname(__DIR__) . '/rutery/classes/RuteryModuleLogo.php';

function rutery_logo_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$presentedRutery = array(
    'attributes' => array(
        'name' => 'rutery',
        'img' => 'https://shop.example/modules/rutery/logo.png',
    ),
);
rutery_logo_assert(
    RuteryModuleLogo::applyVersionedLogo($presentedRutery, 'rutery', '0.1.11'),
    'recognizes the Rutery module presentation'
);
rutery_logo_assert(
    $presentedRutery['attributes']['img'] === 'https://shop.example/modules/rutery/logo.png?v=0.1.11',
    'adds the module version to the Rutery logo URL'
);

$otherModule = array(
    'attributes' => array(
        'name' => 'anothermodule',
        'img' => 'https://shop.example/modules/anothermodule/logo.png',
    ),
);
rutery_logo_assert(
    !RuteryModuleLogo::applyVersionedLogo($otherModule, 'rutery', '0.1.11'),
    'does not change other modules'
);
rutery_logo_assert(
    $otherModule['attributes']['img'] === 'https://shop.example/modules/anothermodule/logo.png',
    'preserves another module image URL'
);

rutery_logo_assert(
    RuteryModuleLogo::versionedUrl('/modules/rutery/logo.png?format=png', '0.1.11')
        === '/modules/rutery/logo.png?format=png&v=0.1.11',
    'appends the version when the URL already has another query parameter'
);
rutery_logo_assert(
    RuteryModuleLogo::versionedUrl('/modules/rutery/logo.png?v=0.1.10', '0.1.11')
        === '/modules/rutery/logo.png?v=0.1.11',
    'replaces an older version parameter instead of duplicating it'
);

echo "PASS: 5 PrestaShop module icon cache-busting checks" . PHP_EOL;
