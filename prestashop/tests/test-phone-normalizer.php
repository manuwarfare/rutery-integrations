<?php
define('_PS_VERSION_', 'test');

class Validate
{
    public static function isLoadedObject($object)
    {
        return is_object($object) && !empty($object->id);
    }
}

class Country
{
    public $id;
    public $call_prefix;
    public $iso_code;

    public function __construct($id, $prefix, $iso)
    {
        $this->id = (int) $id;
        $this->call_prefix = $prefix;
        $this->iso_code = $iso;
    }
}

require_once dirname(__DIR__) . '/rutery/classes/RuteryPhoneNormalizer.php';

function rutery_phone_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        exit(1);
    }
}

$cases = array(
    array('04142300408', new Country(1, '58', 'VE'), '+584142300408', 'Venezuela national mobile with trunk zero'),
    array('4142300408', new Country(1, '58', 'VE'), '+584142300408', 'Venezuela national mobile without trunk zero'),
    array('+58 414-230-0408', new Country(1, '58', 'VE'), '+584142300408', 'explicit Venezuelan international number'),
    array('0058 414 230 0408', new Country(1, '58', 'VE'), '+584142300408', '00-prefixed international number'),
    array('584142300408', new Country(1, '58', 'VE'), '+584142300408', 'country prefix without plus'),
    array('020 7946 0018', new Country(2, '44', 'GB'), '+442079460018', 'United Kingdom trunk prefix'),
    array('02 1234 5678', new Country(3, '39', 'IT'), '+390212345678', 'Italy significant leading zero'),
    array('202-555-0147', new Country(4, '1', 'US'), '+12025550147', 'United States national number'),
    array('+1 (202) 555-0147', new Country(1, '58', 'VE'), '+12025550147', 'explicit international number overrides address country'),
);

foreach ($cases as $case) {
    $actual = RuteryPhoneNormalizer::normalize($case[0], $case[1]);
    rutery_phone_assert($actual === $case[2], $case[3] . ' (expected ' . $case[2] . ', received ' . $actual . ')');
}

rutery_phone_assert(RuteryPhoneNormalizer::hasPhone('04142300408', ''), 'accepts the main address phone field');
rutery_phone_assert(RuteryPhoneNormalizer::hasPhone('', '04142300408'), 'accepts the mobile address phone field');
rutery_phone_assert(RuteryPhoneNormalizer::hasPhone(' ', ' 04142300408 '), 'ignores whitespace and accepts a populated mobile field');
rutery_phone_assert(!RuteryPhoneNormalizer::hasPhone('', '   '), 'rejects an address with both phone fields empty');
rutery_phone_assert(!RuteryPhoneNormalizer::hasPhone('phone please', 'call me'), 'rejects text-only phone values');

rutery_phone_assert(
    RuteryPhoneNormalizer::resolveCheckoutPhone(
        array('rutery_delivery_phone' => '+1 212 555 0100'),
        'address phone'
    ) === '+1 212 555 0100',
    'uses the phone explicitly entered in Rutery carrier extra content'
);
rutery_phone_assert(
    RuteryPhoneNormalizer::resolveCheckoutPhone(
        array('rutery_delivery_phone' => ''),
        'address phone'
    ) === '',
    'does not silently replace an explicitly cleared carrier phone with an address phone'
);
rutery_phone_assert(
    RuteryPhoneNormalizer::resolveCheckoutPhone(array(), '04142300408') === '04142300408',
    'uses an address phone only when the carrier-specific field was not submitted'
);
rutery_phone_assert(
    RuteryPhoneNormalizer::resolveCheckoutPhone(
        array('rutery_delivery_phone' => array('unexpected')),
        'address phone'
    ) === '',
    'rejects non-scalar carrier phone input'
);

echo 'PASS: ' . (count($cases) + 9) . " PrestaShop phone normalization and checkout contact checks" . PHP_EOL;
