<?php
/**
 * Cache-bust the Rutery icon URL in PrestaShop's Module Manager presenter.
 */
class RuteryModuleLogo
{
    /**
     * Add or refresh the version query parameter without changing the asset path.
     *
     * @param string $imageUrl
     * @param string $version
     *
     * @return string
     */
    public static function versionedUrl($imageUrl, $version)
    {
        $imageUrl = (string) $imageUrl;
        $version = (string) $version;

        if ($imageUrl === '' || $version === '') {
            return $imageUrl;
        }

        $versionParameter = 'v=' . rawurlencode($version);
        if (preg_match('/([?&])v=[^&]*/', $imageUrl)) {
            return preg_replace(
                '/([?&])v=[^&]*/',
                '$1' . $versionParameter,
                $imageUrl,
                1
            );
        }

        if (strpos($imageUrl, '?') === false) {
            $separator = '?';
        } elseif (substr($imageUrl, -1) === '?' || substr($imageUrl, -1) === '&') {
            $separator = '';
        } else {
            $separator = '&';
        }

        return $imageUrl . $separator . $versionParameter;
    }

    /**
     * Change only Rutery's image in the array passed by PrestaShop's
     * actionPresentModule hook.
     *
     * @param array $presentedModule
     * @param string $moduleName
     * @param string $version
     *
     * @return bool
     */
    public static function applyVersionedLogo(&$presentedModule, $moduleName, $version)
    {
        if (
            !is_array($presentedModule)
            || !isset($presentedModule['attributes'])
            || !is_array($presentedModule['attributes'])
            || !isset($presentedModule['attributes']['name'])
            || (string) $presentedModule['attributes']['name'] !== (string) $moduleName
            || !isset($presentedModule['attributes']['img'])
        ) {
            return false;
        }

        $imageUrl = (string) $presentedModule['attributes']['img'];
        if ($imageUrl === '') {
            return false;
        }

        $presentedModule['attributes']['img'] = self::versionedUrl($imageUrl, $version);

        return true;
    }
}
