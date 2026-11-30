<?php
/**
 * Rutery Delivery carrier module for PrestaShop.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/RuteryApiClient.php';
require_once __DIR__ . '/classes/RuteryPhoneNormalizer.php';
require_once __DIR__ . '/classes/RuteryOrderRepository.php';
require_once __DIR__ . '/classes/RuteryWebhookSecurity.php';
require_once __DIR__ . '/classes/RuteryPaymentPolicy.php';

class Rutery extends CarrierModule
{
    private static $quoteCache = array();

    public function __construct()
    {
        $this->name = 'rutery';
        $this->tab = 'shipping_logistics';
        $this->version = '0.1.4';
        $this->author = 'Rutery';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array(
            'min' => '8.2.0',
            'max' => '9.99.99',
        );
        $this->controllers = array('webhook');

        parent::__construct();

        $this->displayName = $this->l('Rutery Delivery');
        $this->description = $this->l('Live Rutery delivery quotes, order handoff and delivery tracking.');
        $this->confirmUninstall = $this->l('The Rutery carrier will be deactivated. Existing order delivery records are preserved.');
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        $hooks = array(
            'actionValidateOrder',
            'actionOrderStatusUpdate',
            'actionOrderStatusPostUpdate',
            'actionCarrierUpdate',
            'displayAdminOrder',
            'displayOrderDetail',
            'displayOrderConfirmation',
        );

        foreach ($hooks as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }

        if (!RuteryOrderRepository::installSchema()) {
            return false;
        }

        if (!$this->installCarrier()) {
            return false;
        }

        if (!Configuration::get('RUTERY_API_URL')) {
            Configuration::updateValue('RUTERY_API_URL', 'https://rutery.com/api/v1');
        }
        if (Configuration::get('RUTERY_UNPAID_PAYMENT_MODULES') === false) {
            Configuration::updateValue('RUTERY_UNPAID_PAYMENT_MODULES', 'ps_cashondelivery');
        }

        return true;
    }

    public function uninstall()
    {
        $this->disconnectWebhookOnUninstall();
        $this->deactivateCarrier();

        $keys = array(
            'RUTERY_API_URL',
            'RUTERY_API_KEY',
            'RUTERY_WEBHOOK_SECRET',
            'RUTERY_WEBHOOK_SUBSCRIPTION_ID',
            'RUTERY_CARRIER_ID',
            'RUTERY_CARRIER_REFERENCE',
            'RUTERY_UNPAID_PAYMENT_MODULES',
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        // Order/tracking and webhook audit tables are deliberately preserved.
        return parent::uninstall();
    }

    public function getContent()
    {
        $output = '';

        // Existing installations receive this new event hook when an administrator
        // opens module configuration after updating the module files.
        if (!$this->isRegisteredInHook('actionOrderStatusPostUpdate') && !$this->registerHook('actionOrderStatusPostUpdate')) {
            $output .= $this->displayError(
                $this->l('Could not register the payment-confirmation hook. Rutery deliveries will remain pending until it is registered.')
            );
        }

        if (Tools::isSubmit('submitRuteryRepairCarrier')) {
            try {
                $carrierId = $this->ensureRuteryCarrier();
                $output .= $this->displayConfirmation(
                    $this->l('Rutery Delivery carrier is ready. Carrier ID: ') . (int) $carrierId
                );
            } catch (Throwable $exception) {
                $diagnostic = $exception->getMessage()
                    . ' | origin=' . basename($exception->getFile()) . ':' . (int) $exception->getLine();
                PrestaShopLogger::addLog('[Rutery] Carrier repair failed: ' . $diagnostic, 3);
                $output .= $this->displayError(
                    $this->l('Could not create or repair the Rutery carrier: ')
                    . Tools::safeOutput($diagnostic)
                );
            }
        }

        if (Tools::isSubmit('submitRuteryRetryOrder')) {
            $this->retryDelivery((int) Tools::getValue('id_order'));
        }

        if (Tools::isSubmit('submitRuteryRefreshOrderStatus')) {
            $this->refreshOrderStatus((int) Tools::getValue('id_order'));
        }

        if (Tools::isSubmit('submitRuterySettings')) {
            $output .= $this->saveSettings();
        }

        if (Tools::isSubmit('submitRuteryTestConnection')) {
            try {
                (new RuteryApiClient())->testConnection();
                $output .= $this->displayConfirmation($this->l('Rutery API connection successful.'));
            } catch (Exception $exception) {
                $output .= $this->displayError($this->l('Rutery connection failed: ') . Tools::safeOutput($exception->getMessage()));
            }
        }

        if (Tools::isSubmit('submitRuteryRegisterWebhook')) {
            $output .= $this->registerWebhook();
        }

        if (Tools::isSubmit('submitRuteryDeleteWebhook')) {
            $output .= $this->deleteWebhook();
        }

        return $output . $this->renderSettingsForm();
    }

    private function saveSettings()
    {
        $apiUrl = trim((string) Tools::getValue('RUTERY_API_URL'));
        $apiKey = trim((string) Tools::getValue('RUTERY_API_KEY'));
        $webhookSecret = trim((string) Tools::getValue('RUTERY_WEBHOOK_SECRET'));

        $parts = parse_url($apiUrl);
        if (
            !$parts
            || empty($parts['host'])
            || !isset($parts['scheme'])
            || strtolower($parts['scheme']) !== 'https'
        ) {
            return $this->displayError($this->l('The Rutery API URL must use HTTPS.'));
        }

        $unpaidModulesInput = Tools::getValue('RUTERY_UNPAID_PAYMENT_MODULES', 'ps_cashondelivery');
        $unpaidModules = RuteryPaymentPolicy::normalizeModuleList($unpaidModulesInput);
        if ($unpaidModules === false) {
            return $this->displayError(
                $this->l('Payment module names must contain only letters, numbers, underscores or hyphens, separated by commas.')
            );
        }

        Configuration::updateValue('RUTERY_API_URL', rtrim($apiUrl, '/'));
        if ($apiKey !== '') {
            Configuration::updateValue('RUTERY_API_KEY', $apiKey);
        }
        if ($webhookSecret !== '') {
            Configuration::updateValue('RUTERY_WEBHOOK_SECRET', $webhookSecret);
        }
        Configuration::updateValue('RUTERY_UNPAID_PAYMENT_MODULES', implode(',', $unpaidModules));

        return $this->displayConfirmation($this->l('Rutery settings saved.'));
    }

    private function renderSettingsForm()
    {
        $apiKeyConfigured = (string) Configuration::get('RUTERY_API_KEY') !== '';
        $secretConfigured = (string) Configuration::get('RUTERY_WEBHOOK_SECRET') !== '';
        $subscriptionId = (int) Configuration::get('RUTERY_WEBHOOK_SUBSCRIPTION_ID');
        $unpaidModules = Configuration::get('RUTERY_UNPAID_PAYMENT_MODULES');
        if ($unpaidModules === false) {
            $unpaidModules = 'ps_cashondelivery';
            Configuration::updateValue('RUTERY_UNPAID_PAYMENT_MODULES', $unpaidModules);
        }
        $webhookUrl = $this->context->link->getModuleLink($this->name, 'webhook', array(), true);
        $action = $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;

        $html = '<div class="panel">';
        $html .= '<h3><i class="icon-truck"></i> ' . $this->l('Rutery delivery integration') . '</h3>';
        $html .= '<p class="help-block">' . $this->l('Module build: ') . '0.1.4</p>';
        $carrierId = (int) Configuration::get('RUTERY_CARRIER_ID');
        $carrierReady = false;
        if ($carrierId > 0) {
            $configuredCarrier = new Carrier($carrierId);
            $carrierReady = Validate::isLoadedObject($configuredCarrier)
                && (int) $configuredCarrier->deleted === 0
                && (int) $configuredCarrier->active === 1
                && (int) $configuredCarrier->is_module === 1
                && (string) $configuredCarrier->external_module_name === $this->name;
        }
        $html .= '<p><strong>' . $this->l('Rutery carrier') . ':</strong> '
            . ($carrierReady
                ? $this->l('Active and linked (ID ') . (int) $carrierId . ')'
                : $this->l('Missing or inactive. Use the repair button below.'))
            . '</p>';
        $html .= '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<div class="form-group">';
        $html .= '<label>' . $this->l('API URL') . '</label>';
        $html .= '<input class="form-control" type="url" name="RUTERY_API_URL" value="'
            . htmlspecialchars((string) Configuration::get('RUTERY_API_URL'), ENT_QUOTES, 'UTF-8') . '" required>';
        $html .= '</div><div class="form-group">';
        $html .= '<label>' . $this->l('Merchant API key') . '</label>';
        $html .= '<input class="form-control" type="password" name="RUTERY_API_KEY" value="" autocomplete="new-password" placeholder="'
            . ($apiKeyConfigured ? $this->l('Configured. Leave blank to keep the current key.') : $this->l('Paste the merchant API key')) . '">';
        $html .= '</div><div class="form-group">';
        $html .= '<label>' . $this->l('Merchant webhook secret') . '</label>';
        $html .= '<input class="form-control" type="password" name="RUTERY_WEBHOOK_SECRET" value="" autocomplete="new-password" placeholder="'
            . ($secretConfigured ? $this->l('Configured. Leave blank to keep the current secret.') : $this->l('Paste the merchant webhook secret')) . '">';
        $html .= '</div><div class="form-group">';
        $html .= '<label>' . $this->l('Payment modules allowed to create Rutery deliveries before payment confirmation') . '</label>';
        $html .= '<input class="form-control" type="text" name="RUTERY_UNPAID_PAYMENT_MODULES" value="'
            . htmlspecialchars((string) $unpaidModules, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<p class="help-block">' . $this->l('Comma-separated technical module names. Default: ps_cashondelivery. Only listed gateways may dispatch before payment; all other gateways wait until the administrator moves the order to a paid status.') . '</p>';
        $html .= '</div><button class="btn btn-primary" type="submit" name="submitRuterySettings">'
            . $this->l('Save settings') . '</button>';
        $html .= '</form><hr>';

        $html .= '<p><strong>' . $this->l('Webhook endpoint') . ':</strong> <code>'
            . htmlspecialchars($webhookUrl, ENT_QUOTES, 'UTF-8') . '</code></p>';
        $html .= '<p><strong>' . $this->l('Webhook subscription') . ':</strong> '
            . ($subscriptionId > 0 ? '#' . (int) $subscriptionId : $this->l('Not registered')) . '</p>';
        $html .= '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '" class="form-inline">';
        $html .= '<button class="btn btn-default" type="submit" name="submitRuteryTestConnection">'
            . $this->l('Test Rutery connection') . '</button> ';
        $html .= '<button class="btn btn-default" type="submit" name="submitRuteryRegisterWebhook">'
            . $this->l('Register / refresh webhooks') . '</button> ';
        if ($subscriptionId > 0) {
            $html .= '<button class="btn btn-danger" type="submit" name="submitRuteryDeleteWebhook">'
                . $this->l('Disconnect webhook') . '</button>';
        }
        $html .= '</form>';
        $html .= '<p class="help-block">' . $this->l('The API key and webhook secret are stored server-side. The webhook secret is separate from the API key.') . '</p>';
        $html .= '<hr><form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<button class="btn btn-default" type="submit" name="submitRuteryRepairCarrier">'
            . $this->l('Create / repair Rutery carrier') . '</button>';
        $html .= '<p class="help-block">' . $this->l('Use this if Rutery Delivery is missing from Shipping > Carriers. It does not change your other carriers.') . '</p>';
        $html .= '</form>';
        $html .= '</div>';

        return $html;
    }

    private function registerWebhook()
    {
        if ((string) Configuration::get('RUTERY_WEBHOOK_SECRET') === '') {
            return $this->displayError($this->l('Save the merchant webhook secret before registering the subscription.'));
        }

        try {
            $url = $this->context->link->getModuleLink($this->name, 'webhook', array(), true);
            $response = (new RuteryApiClient())->createWebhookSubscription($url, array(
                'order.created',
                'order.assigned',
                'order.at_pickup',
                'order.on_way',
                'order.delivered',
                'order.cancelled',
            ));

            $newId = isset($response['id']) ? (int) $response['id'] : 0;
            if ($newId < 1) {
                throw new RuntimeException('Rutery did not return a webhook subscription ID.');
            }

            $oldId = (int) Configuration::get('RUTERY_WEBHOOK_SUBSCRIPTION_ID');
            Configuration::updateValue('RUTERY_WEBHOOK_SUBSCRIPTION_ID', $newId);
            if ($oldId > 0 && $oldId !== $newId) {
                try {
                    (new RuteryApiClient())->deleteWebhookSubscription($oldId);
                } catch (Exception $ignored) {
                    // Keep the new working subscription; the old one can be removed in Rutery.
                }
            }

            return $this->displayConfirmation($this->l('Rutery webhook subscription registered.'));
        } catch (Exception $exception) {
            return $this->displayError($this->l('Webhook registration failed: ') . Tools::safeOutput($exception->getMessage()));
        }
    }

    private function deleteWebhook()
    {
        $subscriptionId = (int) Configuration::get('RUTERY_WEBHOOK_SUBSCRIPTION_ID');
        if ($subscriptionId < 1) {
            return $this->displayError($this->l('No Rutery webhook subscription is registered.'));
        }

        try {
            (new RuteryApiClient())->deleteWebhookSubscription($subscriptionId);
            Configuration::deleteByName('RUTERY_WEBHOOK_SUBSCRIPTION_ID');
            return $this->displayConfirmation($this->l('Rutery webhook subscription disconnected.'));
        } catch (Exception $exception) {
            return $this->displayError($this->l('Webhook disconnection failed: ') . Tools::safeOutput($exception->getMessage()));
        }
    }

    private function installCarrier()
    {
        try {
            $this->ensureRuteryCarrier();
            return true;
        } catch (Throwable $exception) {
            PrestaShopLogger::addLog(
                '[Rutery] Carrier installation failed: ' . $exception->getMessage(),
                3
            );
            return false;
        }
    }

    /**
     * Idempotently create or repair the native carrier.
     *
     * This can run during installation or from the module configuration page.
     * Existing carriers are reactivated only after the administrator explicitly
     * requests a repair from the configuration page, or during module installation.
     *
     * @return int
     */
    private function ensureRuteryCarrier()
    {
        $carrierId = (int) Configuration::get('RUTERY_CARRIER_ID');
        $carrier = $carrierId > 0 ? new Carrier($carrierId) : null;

        if (!Validate::isLoadedObject($carrier)) {
            $orphanedCarrierId = (int) Db::getInstance()->getValue(
                'SELECT id_carrier FROM ' . bqSQL(_DB_PREFIX_ . 'carrier')
                . " WHERE external_module_name = '" . pSQL($this->name) . "'"
                . ' AND is_module = 1'
                . ' ORDER BY deleted ASC, active DESC, id_carrier DESC'
            );
            $carrier = $orphanedCarrierId > 0 ? new Carrier($orphanedCarrierId) : null;
        }

        if (!Validate::isLoadedObject($carrier)) {
            $carrier = new Carrier();
            $this->prepareRuteryCarrierFields($carrier);

            $carrier->id_tax_rules_group = 0;
            $carrier->is_free = 0;
            $carrier->shipping_handling = 0;
            $carrier->max_width = 0;
            $carrier->max_height = 0;
            $carrier->max_depth = 0;
            $carrier->max_weight = 0;
            $carrier->grade = 0;
            $carrier->url = 'https://rutery.com/rastrear/@';

            $this->preflightCarrierValidation($carrier, 'before Carrier::add');

            try {
                $added = $carrier->add();
            } catch (Throwable $exception) {
                throw new RuntimeException(
                    $this->formatCarrierOperationFailure('Carrier::add', $exception, $carrier),
                    0,
                    $exception
                );
            }
            if (!$added) {
                throw new RuntimeException(
                    'Carrier::add() returned false. ' . Db::getInstance()->getMsgError()
                    . ' | ' . $this->describeCarrierValidationFields($carrier)
                );
            }

            // CarrierCore::add() persists id_reference = id_carrier in SQL,
            // but does not refresh this in-memory property before save().
            $carrier->id_reference = (int) $carrier->id;
        }

        // Re-apply field types from the live PrestaShop model definition.
        // This also handles shops that have a Carrier override changing localization metadata.
        $this->prepareRuteryCarrierFields($carrier);

        $carrier->active = 1;
        $carrier->deleted = 0;
        $carrier->shipping_external = 1;
        $carrier->external_module_name = $this->name;
        $carrier->is_module = 1;
        $carrier->need_range = 1;
        $carrier->shipping_method = Carrier::SHIPPING_METHOD_WEIGHT;
        $carrier->range_behavior = 0;
        $carrier->url = 'https://rutery.com/rastrear/@';

        $this->preflightCarrierValidation($carrier, 'before Carrier::save');

        try {
            $saved = $carrier->save();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                $this->formatCarrierOperationFailure('Carrier::save', $exception, $carrier),
                0,
                $exception
            );
        }
        if (!$saved) {
            throw new RuntimeException(
                'Carrier::save() returned false. ' . Db::getInstance()->getMsgError()
                . ' | ' . $this->describeCarrierValidationFields($carrier)
            );
        }

        $existingZones = array();
        foreach ((array) $carrier->getZones() as $zone) {
            $existingZones[(int) $zone['id_zone']] = true;
        }

        $zones = Db::getInstance()->executeS(
            'SELECT id_zone FROM ' . bqSQL(_DB_PREFIX_ . 'zone') . ' WHERE active = 1'
        );
        if ($zones === false) {
            throw new RuntimeException(
                'Could not read active PrestaShop zones. ' . Db::getInstance()->getMsgError()
            );
        }

        foreach ((array) $zones as $zone) {
            $zoneId = (int) $zone['id_zone'];
            if (!isset($existingZones[$zoneId]) && !$carrier->addZone($zoneId)) {
                throw new RuntimeException(
                    'Could not associate Rutery carrier with zone ' . $zoneId . '. '
                    . Db::getInstance()->getMsgError()
                );
            }
        }

        $groupsAdded = Db::getInstance()->execute(
            'INSERT IGNORE INTO ' . bqSQL(_DB_PREFIX_ . 'carrier_group') . ' (id_carrier, id_group)
             SELECT ' . (int) $carrier->id . ', id_group FROM ' . bqSQL(_DB_PREFIX_ . 'group')
        );
        if (!$groupsAdded) {
            throw new RuntimeException(
                'Could not associate Rutery carrier with customer groups. '
                . Db::getInstance()->getMsgError()
            );
        }

        if (!$this->ensureWeightRange($carrier)) {
            throw new RuntimeException(
                'Could not create the technical weight range and delivery-zone rows. '
                . Db::getInstance()->getMsgError()
            );
        }

        Configuration::updateValue('RUTERY_CARRIER_ID', (int) $carrier->id);
        Configuration::updateValue('RUTERY_CARRIER_REFERENCE', (int) $carrier->id_reference);
        $this->id_carrier = (int) $carrier->id;

        return (int) $carrier->id;
    }

    /**
     * Build values using the live Carrier field definition instead of assuming
     * that every PrestaShop installation exposes the same localization metadata.
     */
    private function prepareRuteryCarrierFields(Carrier $carrier)
    {
        $definition = ObjectModel::getDefinition($carrier);
        $localizedValues = array(
            'name' => 'Rutery Delivery',
            'delay' => 'Live delivery quote calculated by Rutery',
        );

        foreach ($localizedValues as $field => $value) {
            if (!isset($definition['fields'][$field])) {
                throw new RuntimeException('PrestaShop Carrier definition is missing field: ' . $field);
            }

            if (!empty($definition['fields'][$field]['lang'])) {
                $translated = array();
                foreach (Language::getLanguages(false) as $language) {
                    $translated[(int) $language['id_lang']] = $value;
                }
                $carrier->{$field} = $translated;
            } else {
                $carrier->{$field} = $value;
            }
        }
    }

    /**
     * Run the exact model field validators before Carrier::add/save and turn
     * PHP TypeErrors into a field-specific diagnostic.
     */
    private function preflightCarrierValidation(Carrier $carrier, $stage)
    {
        $definition = ObjectModel::getDefinition($carrier);
        $defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');

        foreach ($definition['fields'] as $field => $fieldDefinition) {
            if (empty($fieldDefinition['validate'])) {
                continue;
            }

            $value = $carrier->{$field};
            if (!empty($fieldDefinition['lang'])) {
                $values = is_array($value)
                    ? $value
                    : array((int) (isset($carrier->id_lang) ? $carrier->id_lang : 0) => $value);
                if (!array_key_exists($defaultLangId, $values)) {
                    $values[$defaultLangId] = '';
                }

                foreach ($values as $languageId => $languageValue) {
                    try {
                        $valid = $carrier->validateField($field, $languageValue, (int) $languageId);
                    } catch (Throwable $exception) {
                        throw new RuntimeException(
                            $this->formatCarrierOperationFailure(
                                $stage . ' field ' . $field . '[' . (int) $languageId . ']',
                                $exception,
                                $carrier
                            ),
                            0,
                            $exception
                        );
                    }
                    if ($valid !== true) {
                        throw new RuntimeException(
                            $stage . ' failed validation for Carrier.' . $field
                            . '[' . (int) $languageId . ']: ' . (string) $valid
                            . ' | ' . $this->describeCarrierValidationFields($carrier)
                        );
                    }
                }
            } else {
                try {
                    $valid = $carrier->validateField($field, $value);
                } catch (Throwable $exception) {
                    throw new RuntimeException(
                        $this->formatCarrierOperationFailure(
                            $stage . ' field ' . $field,
                            $exception,
                            $carrier
                        ),
                        0,
                        $exception
                    );
                }
                if ($valid !== true) {
                    throw new RuntimeException(
                        $stage . ' failed validation for Carrier.' . $field
                        . ': ' . (string) $valid
                        . ' | ' . $this->describeCarrierValidationFields($carrier)
                    );
                }
            }
        }

        try {
            $carrier->validateFields();
            $carrier->validateFieldsLang();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                $this->formatCarrierOperationFailure($stage . ' full model validation', $exception, $carrier),
                0,
                $exception
            );
        }
    }

    /**
     * Include types only, never field contents, in carrier diagnostics.
     */
    private function describeCarrierValidationFields(Carrier $carrier)
    {
        $definition = ObjectModel::getDefinition($carrier);
        $parts = array();

        foreach ($definition['fields'] as $field => $fieldDefinition) {
            if (empty($fieldDefinition['validate'])) {
                continue;
            }

            $value = $carrier->{$field};
            if (!empty($fieldDefinition['lang']) && is_array($value)) {
                $types = array();
                foreach ($value as $languageId => $languageValue) {
                    $types[] = (int) $languageId . ':' . get_debug_type($languageValue);
                }
                $parts[] = $field . '=array{' . implode(',', $types) . '}';
            } else {
                $parts[] = $field . '=' . get_debug_type($value);
            }
        }

        return 'Carrier validation field types: ' . implode('; ', $parts);
    }

    private function formatCarrierOperationFailure($operation, Throwable $exception, Carrier $carrier)
    {
        $traceParts = array();
        foreach (array_slice($exception->getTrace(), 0, 5) as $frame) {
            $call = (isset($frame['class']) ? $frame['class'] . (isset($frame['type']) ? $frame['type'] : '::') : '')
                . (isset($frame['function']) ? $frame['function'] : 'unknown');
            $traceParts[] = $call;
        }

        return $operation . ' threw ' . get_class($exception) . ': ' . $exception->getMessage()
            . ' at ' . basename($exception->getFile()) . ':' . (int) $exception->getLine()
            . ' | ' . $this->describeCarrierValidationFields($carrier)
            . ' | trace=' . implode(' > ', $traceParts);
    }

    private function disconnectWebhookOnUninstall()
    {
        $subscriptionId = (int) Configuration::get('RUTERY_WEBHOOK_SUBSCRIPTION_ID');
        if ($subscriptionId < 1 || (string) Configuration::get('RUTERY_API_KEY') === '') {
            return;
        }

        try {
            (new RuteryApiClient())->deleteWebhookSubscription($subscriptionId);
        } catch (Exception $exception) {
            PrestaShopLogger::addLog(
                '[Rutery] Could not remove remote webhook subscription during module uninstall: ' . $exception->getMessage(),
                2
            );
        }
    }

    private function ensureWeightRange(Carrier $carrier)
    {
        $ranges = RangeWeight::getRanges((int) $carrier->id);
        if (empty($ranges)) {
            $weightRange = new RangeWeight();
            $weightRange->id_carrier = (int) $carrier->id;
            $weightRange->delimiter1 = 0;
            $weightRange->delimiter2 = 999999999;
            if (!$weightRange->add()) {
                return false;
            }
            $ranges = array(array('id_range_weight' => (int) $weightRange->id));
        }

        $db = Db::getInstance();
        $zones = $carrier->getZones();
        foreach ((array) $zones as $zone) {
            $zoneId = (int) $zone['id_zone'];
            foreach ($ranges as $range) {
                $rangeId = (int) $range['id_range_weight'];
                $exists = $db->getValue(
                    'SELECT id_delivery FROM ' . bqSQL(_DB_PREFIX_ . 'delivery')
                    . ' WHERE id_carrier = ' . (int) $carrier->id
                    . ' AND id_range_weight = ' . $rangeId
                    . ' AND id_zone = ' . $zoneId
                );
                if (!$exists && !$db->insert('delivery', array(
                    'id_carrier' => (int) $carrier->id,
                    'id_range_price' => 0,
                    'id_range_weight' => $rangeId,
                    'id_zone' => $zoneId,
                    'price' => 0,
                ))) {
                    return false;
                }
            }
        }

        return true;
    }

    private function deactivateCarrier()
    {
        $carrierId = (int) Configuration::get('RUTERY_CARRIER_ID');
        if ($carrierId < 1) {
            return;
        }

        $carrier = new Carrier($carrierId);
        if (Validate::isLoadedObject($carrier)) {
            $carrier->active = 0;
            $carrier->deleted = 1;
            $carrier->save();
        }
    }

    public function hookActionCarrierUpdate($params)
    {
        $oldId = isset($params['id_carrier']) ? (int) $params['id_carrier'] : 0;
        $newCarrier = isset($params['carrier']) ? $params['carrier'] : null;
        if (
            $oldId > 0
            && $oldId === (int) Configuration::get('RUTERY_CARRIER_ID')
            && is_object($newCarrier)
            && (int) $newCarrier->id > 0
        ) {
            Configuration::updateValue('RUTERY_CARRIER_ID', (int) $newCarrier->id);
            $this->id_carrier = (int) $newCarrier->id;
        }
    }

    private function getCountryName($country)
    {
        if (!Validate::isLoadedObject($country)) {
            return '';
        }

        $name = $country->name;
        if (is_array($name)) {
            $languageId = (int) $this->context->language->id;
            if (isset($name[$languageId])) {
                return (string) $name[$languageId];
            }
            $first = reset($name);
            return is_string($first) ? $first : (string) $country->iso_code;
        }

        return trim((string) $name) !== '' ? (string) $name : (string) $country->iso_code;
    }

    public function getOrderShippingCost($params, $shippingCost)
    {
        return $this->getOrderShippingCostExternal($params);
    }

    public function getOrderShippingCostExternal($params)
    {
        $carrierId = (int) ($this->id_carrier ?: Configuration::get('RUTERY_CARRIER_ID'));
        if ($carrierId < 1 || $carrierId !== (int) Configuration::get('RUTERY_CARRIER_ID')) {
            return false;
        }

        $cart = $params instanceof Cart ? $params : (isset($params['cart']) && $params['cart'] instanceof Cart ? $params['cart'] : $this->context->cart);
        if (!Validate::isLoadedObject($cart) || (int) $cart->id_address_delivery < 1) {
            return false;
        }

        try {
            $address = new Address((int) $cart->id_address_delivery);
            if (!Validate::isLoadedObject($address)) {
                return false;
            }

            $country = new Country((int) $address->id_country);
            $countryName = $this->getCountryName($country);

            $stateName = '';
            if ((int) $address->id_state > 0) {
                $state = new State((int) $address->id_state);
                if (Validate::isLoadedObject($state)) {
                    $stateName = (string) $state->name;
                }
            }

            $parts = array(
                $address->address1,
                $address->address2,
                $address->city,
                $stateName,
                $address->postcode,
                $countryName,
            );
            $destination = trim(implode(', ', array_filter(array_map('trim', $parts))));
            if ($destination === '') {
                return false;
            }

            $currency = new Currency((int) $cart->id_currency);
            $isoCode = strtoupper((string) $currency->iso_code);
            $cacheKey = hash('sha256', $destination . '|' . $isoCode);
            if (isset(self::$quoteCache[$cacheKey])) {
                return self::$quoteCache[$cacheKey];
            }

            $quote = (new RuteryApiClient())->quote(array('direccion_destino' => $destination));
            if (!isset($quote['costo_envio_usd'], $quote['costo_envio_ves'])) {
                return false;
            }

            if ($isoCode === 'USD') {
                $amount = (float) $quote['costo_envio_usd'];
            } elseif ($isoCode === 'VES') {
                $amount = (float) $quote['costo_envio_ves'];
            } else {
                return false;
            }

            if (!is_finite($amount) || $amount < 0) {
                return false;
            }

            self::$quoteCache[$cacheKey] = $amount;
            return $amount;
        } catch (Exception $exception) {
            PrestaShopLogger::addLog('[Rutery] Shipping quote unavailable: ' . $exception->getMessage(), 2);
            return false;
        }
    }

    public function hookActionValidateOrder($params)
    {
        if (empty($params['order']) || !($params['order'] instanceof Order)) {
            return;
        }

        $order = $params['order'];
        if (!$this->isRuteryOrder($order)) {
            return;
        }

        $existing = RuteryOrderRepository::getByOrderId((int) $order->id);
        if ($existing && (int) $existing['id_rutery_order'] > 0) {
            return;
        }

        $externalCode = $existing
            ? (string) $existing['codigo_externo']
            : $this->buildExternalCode((int) $order->id);

        if (!RuteryOrderRepository::createPending((int) $order->id, $externalCode)) {
            PrestaShopLogger::addLog('[Rutery] Could not persist the PrestaShop order link for order #' . (int) $order->id, 3);
            return;
        }

        $initialOrderStatus = isset($params['orderStatus']) ? $params['orderStatus'] : null;
        if (RuteryPaymentPolicy::isPaidStatus($initialOrderStatus)) {
            // The order-status post-update hook dispatches after PrestaShop has
            // persisted the initial paid state.
            return;
        }

        if (!RuteryPaymentPolicy::shouldDispatchAtValidation(
            (string) $order->module,
            $initialOrderStatus,
            $this->getUnpaidPaymentModules()
        )) {
            if (!RuteryOrderRepository::markAwaitingPayment((int) $order->id)) {
                PrestaShopLogger::addLog(
                    '[Rutery] Could not mark PrestaShop order #' . (int) $order->id . ' as awaiting payment.',
                    2
                );
            }
            PrestaShopLogger::addLog(
                '[Rutery] Delivery for PrestaShop order #' . (int) $order->id
                . ' deferred until payment confirmation (module=' . pSQL((string) $order->module) . ').',
                1
            );
            return;
        }

        // The default Cash on Delivery module is allowed to dispatch before
        // payment because collection happens at the customer's door.
        $this->dispatchPendingRuteryOrder($order);
    }

    /**
     * PrestaShop calls actionValidateOrder before applying the initial order state.
     * This post-update hook is therefore the payment-confirmation handoff for
     * transfer, cheque and other gateways that start in an unpaid state.
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        $newStatus = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;

        if (
            $orderId < 1
            || !RuteryPaymentPolicy::isPaidStatus($newStatus)
            || (int) $newStatus->id === (int) Configuration::get('PS_OS_CANCELED')
        ) {
            return;
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order) || !$this->isRuteryOrder($order)) {
            return;
        }

        $record = RuteryOrderRepository::getByOrderId($orderId);
        if ($record && (int) $record['id_rutery_order'] > 0) {
            return;
        }

        $this->dispatchPendingRuteryOrder($order);
    }

    private function getUnpaidPaymentModules()
    {
        $configured = Configuration::get('RUTERY_UNPAID_PAYMENT_MODULES');
        if ($configured === false) {
            return array('ps_cashondelivery');
        }

        $modules = RuteryPaymentPolicy::normalizeModuleList((string) $configured);
        if ($modules === false) {
            PrestaShopLogger::addLog(
                '[Rutery] Invalid RUTERY_UNPAID_PAYMENT_MODULES setting. No unpaid payment module is allowed to dispatch.',
                2
            );
            return array();
        }

        return $modules;
    }

    private function canDispatchCurrentOrder(Order $order)
    {
        $currentStatus = new OrderState((int) $order->current_state);
        return RuteryPaymentPolicy::shouldDispatchAtValidation(
            (string) $order->module,
            $currentStatus,
            $this->getUnpaidPaymentModules()
        );
    }

    private function dispatchPendingRuteryOrder(Order $order)
    {
        $orderId = (int) $order->id;
        $existing = RuteryOrderRepository::getByOrderId($orderId);
        if ($existing && (int) $existing['id_rutery_order'] > 0) {
            return;
        }

        $externalCode = $existing
            ? (string) $existing['codigo_externo']
            : $this->buildExternalCode($orderId);

        if (!RuteryOrderRepository::createPending($orderId, $externalCode)) {
            PrestaShopLogger::addLog(
                '[Rutery] Could not persist the PrestaShop order link before dispatch for order #' . $orderId,
                3
            );
            return;
        }

        if (!RuteryOrderRepository::markDispatchPending($orderId)) {
            PrestaShopLogger::addLog(
                '[Rutery] Could not mark PrestaShop order #' . $orderId . ' ready for Rutery dispatch.',
                2
            );
            return;
        }

        $this->createRuteryDelivery($order, $externalCode);
    }

    private function isRuteryOrder(Order $order)
    {
        $carrier = new Carrier((int) $order->id_carrier);
        $carrierReference = Validate::isLoadedObject($carrier) ? (int) $carrier->id_reference : 0;
        $configuredReference = (int) Configuration::get('RUTERY_CARRIER_REFERENCE');

        return (
            (int) $order->id_carrier === (int) Configuration::get('RUTERY_CARRIER_ID')
            || ($configuredReference > 0 && $carrierReference === $configuredReference)
        );
    }

    private function createRuteryDelivery(Order $order, $externalCode)
    {
        try {
            $payload = $this->buildOrderPayload($order, $externalCode);
            $response = (new RuteryApiClient())->createOrder($payload);
            if (empty($response['orden']) || !is_array($response['orden'])) {
                throw new RuntimeException('Rutery returned an incomplete order response.');
            }

            RuteryOrderRepository::saveCreated((int) $order->id, $response['orden'], $externalCode);
            $this->saveTrackingNumber($order, isset($response['orden']['tracking_url']) ? $response['orden']['tracking_url'] : '');
        } catch (Exception $exception) {
            RuteryOrderRepository::saveError((int) $order->id, $exception->getMessage());
            PrestaShopLogger::addLog('[Rutery] Order #' . (int) $order->id . ' could not be handed off. ' . $exception->getMessage(), 3);
        }
    }

    private function retryDelivery($orderId)
    {
        $order = new Order((int) $orderId);
        $record = $orderId > 0 ? RuteryOrderRepository::getByOrderId($orderId) : false;

        if (
            !Validate::isLoadedObject($order)
            || !$record
            || (int) $record['id_rutery_order'] > 0
            || !$this->isRuteryOrder($order)
            || !$this->canDispatchCurrentOrder($order)
        ) {
            $this->context->controller->errors[] = $this->l('This order is not eligible for a Rutery delivery retry. Confirm payment first, unless its payment module is explicitly allowed to dispatch before payment.');
            return;
        }

        $this->dispatchPendingRuteryOrder($order);
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminOrders', true, array(), array(
            'id_order' => (int) $orderId,
            'vieworder' => 1,
        )));
    }

    private function buildOrderPayload(Order $order, $externalCode)
    {
        $deliveryAddress = new Address((int) $order->id_address_delivery);
        $billingAddress = new Address((int) $order->id_address_invoice);
        $address = Validate::isLoadedObject($deliveryAddress) ? $deliveryAddress : $billingAddress;
        if (!Validate::isLoadedObject($address)) {
            throw new RuntimeException('The PrestaShop order has no valid delivery address.');
        }

        $country = new Country((int) $address->id_country);
        $countryName = $this->getCountryName($country);

        $stateName = '';
        if ((int) $address->id_state > 0) {
            $state = new State((int) $address->id_state);
            if (Validate::isLoadedObject($state)) {
                $stateName = (string) $state->name;
            }
        }

        $shippingPhone = trim((string) $deliveryAddress->phone) !== '' ? (string) $deliveryAddress->phone : (string) $deliveryAddress->phone_mobile;
        $phoneCountry = new Country((int) $deliveryAddress->id_country);
        if (trim($shippingPhone) === '') {
            $shippingPhone = trim((string) $billingAddress->phone) !== '' ? (string) $billingAddress->phone : (string) $billingAddress->phone_mobile;
            $phoneCountry = new Country((int) $billingAddress->id_country);
        }

        $phone = RuteryPhoneNormalizer::normalize($shippingPhone, $phoneCountry);
        if ($phone === '') {
            throw new RuntimeException('The customer phone number is missing.');
        }

        $parts = array(
            $address->address1,
            $address->address2,
            $address->city,
            $stateName,
            $address->postcode,
            $countryName,
        );
        $destination = trim(implode(', ', array_filter(array_map('trim', $parts))));
        if ($destination === '') {
            throw new RuntimeException('The customer delivery address is missing.');
        }

        return array(
            'codigo_externo' => (string) $externalCode,
            'cliente_final_nombre' => trim((string) $address->firstname . ' ' . (string) $address->lastname),
            'cliente_final_telefono' => $phone,
            'direccion_destino' => $destination,
        );
    }

    private function buildExternalCode($orderId)
    {
        $domain = (string) Configuration::get('PS_SHOP_DOMAIN_SSL');
        if ($domain === '') {
            $domain = (string) Configuration::get('PS_SHOP_DOMAIN');
        }
        $baseUri = (string) Configuration::get('PS_BASE_URI');
        $fingerprint = substr(hash('sha256', strtolower(rtrim($domain, '/') . '/' . trim($baseUri, '/'))), 0, 12);

        return 'PS-' . $fingerprint . '-' . (int) $orderId;
    }

    private function saveTrackingNumber(Order $order, $trackingUrl)
    {
        $trackingUrl = (string) $trackingUrl;
        if ($trackingUrl === '') {
            return;
        }

        $path = parse_url($trackingUrl, PHP_URL_PATH);
        $token = is_string($path) ? basename(rtrim($path, '/')) : '';
        if ($token === '') {
            return;
        }

        $orderCarrierId = (int) $order->getIdOrderCarrier();
        if ($orderCarrierId < 1) {
            return;
        }

        $orderCarrier = new OrderCarrier($orderCarrierId);
        if (Validate::isLoadedObject($orderCarrier)) {
            $orderCarrier->tracking_number = pSQL($token);
            $orderCarrier->save();
        }
    }

    public function hookActionOrderStatusUpdate($params)
    {
        $newStatus = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        $cancelledStateId = (int) Configuration::get('PS_OS_CANCELED');

        if (
            $orderId < 1
            || !is_object($newStatus)
            || (int) $newStatus->id !== $cancelledStateId
        ) {
            return;
        }

        $record = RuteryOrderRepository::getByOrderId($orderId);
        if (
            !$record
            || (int) $record['id_rutery_order'] < 1
            || (int) $record['cancel_requested'] === 1
            || $record['delivery_status'] === 'cancelled'
        ) {
            return;
        }

        try {
            (new RuteryApiClient())->cancelOrder(
                (int) $record['id_rutery_order'],
                'PrestaShop order cancelled by the store.'
            );
            RuteryOrderRepository::markCancellationRequested($orderId);
        } catch (Exception $exception) {
            RuteryOrderRepository::saveError($orderId, $exception->getMessage());
            PrestaShopLogger::addLog('[Rutery] Cancellation for PrestaShop order #' . $orderId . ' was not confirmed: ' . $exception->getMessage(), 2);
        }
    }

    private function refreshOrderStatus($orderId)
    {
        $record = $orderId > 0 ? RuteryOrderRepository::getByOrderId($orderId) : false;
        if (!$record || (int) $record['id_rutery_order'] < 1) {
            $this->context->controller->errors[] = $this->l('This PrestaShop order has no linked Rutery delivery.');
            return;
        }

        try {
            $response = (new RuteryApiClient())->getOrderStatus((int) $record['id_rutery_order']);
            $ruteryOrder = isset($response['orden']) && is_array($response['orden']) ? $response['orden'] : array();
            if (
                (int) (isset($ruteryOrder['id']) ? $ruteryOrder['id'] : 0) !== (int) $record['id_rutery_order']
                || empty($ruteryOrder['estatus'])
            ) {
                throw new RuntimeException('Rutery returned an incomplete or mismatched status response.');
            }

            $status = RuteryOrderRepository::mapApiStatus($ruteryOrder['estatus']);
            if ($status === 'unknown') {
                throw new RuntimeException('Rutery returned an unsupported delivery status.');
            }

            RuteryOrderRepository::updateStatus($orderId, $status, 'manual_status_refresh');
            if ($status === 'cancelled') {
                RuteryOrderRepository::markCancellationRequested($orderId);
            }
            Tools::redirectAdmin($this->context->link->getAdminLink('AdminOrders', true, array(), array(
                'id_order' => $orderId,
                'vieworder' => 1,
            )));
        } catch (Exception $exception) {
            RuteryOrderRepository::saveError($orderId, $exception->getMessage());
            $this->context->controller->errors[] = $this->l('Rutery status refresh failed: ') . Tools::safeOutput($exception->getMessage());
        }
    }

    public function hookDisplayAdminOrder($params)
    {
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        $record = $orderId > 0 ? RuteryOrderRepository::getByOrderId($orderId) : false;
        if (!$record) {
            return '';
        }

        $refreshAction = $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;

        $this->context->smarty->assign(array(
            'rutery_status_label' => $this->l(RuteryOrderRepository::labelForStatus($record['delivery_status'])),
            'rutery_tracking_url' => (string) $record['tracking_url'],
            'rutery_order_id' => (int) $record['id_rutery_order'],
            'rutery_last_sync' => (string) $record['last_sync'],
            'rutery_last_error' => (string) $record['last_error'],
            'rutery_refresh_action' => $refreshAction,
            'rutery_order_id_local' => $orderId,
            'rutery_can_retry' => ((int) $record['id_rutery_order'] < 1 && (string) $record['last_error'] !== ''),
        ));

        return $this->fetch('module:' . $this->name . '/views/templates/hook/admin_order.tpl');
    }

    public function hookDisplayOrderDetail($params)
    {
        return $this->renderCustomerTracking($params);
    }

    public function hookDisplayOrderConfirmation($params)
    {
        return $this->renderCustomerTracking($params);
    }

    private function renderCustomerTracking($params)
    {
        $orderId = 0;
        if (isset($params['order']) && $params['order'] instanceof Order) {
            $orderId = (int) $params['order']->id;
        } elseif (isset($params['id_order'])) {
            $orderId = (int) $params['id_order'];
        }
        $record = $orderId > 0 ? RuteryOrderRepository::getByOrderId($orderId) : false;
        if (!$record || empty($record['tracking_url'])) {
            return '';
        }

        $this->context->smarty->assign(array(
            'rutery_tracking_url' => (string) $record['tracking_url'],
            'rutery_status_label' => $this->l(RuteryOrderRepository::labelForStatus($record['delivery_status'])),
        ));

        return $this->fetch('module:' . $this->name . '/views/templates/hook/customer_tracking.tpl');
    }
}
