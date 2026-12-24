<?php

/** What WHMCS's localAPI answers for the commands this module uses. Set as $GLOBALS['__local_api_handler']. */
final class WhmcsLocalApi
{
    /** @var array<string,array> command => answer, for one test */
    public static array $answers = [];

    public static function answer(string $command, array $vars): array
    {
        return self::$answers[$command] ?? match ($command) {
            'GetConfigurationValue' => ['result' => 'success', 'setting' => $vars['setting'], 'value' => 'https://billing.test/'],
            'GetEmailTemplates'     => ['result' => 'success', 'emailtemplates' => ['emailtemplate' => [
                ['id' => 9, 'name' => 'PanelDNS Reseller Welcome', 'subject' => 'x', 'custom' => true],
            ]]],
            'GetClientsProducts'    => ['result' => 'success', 'products' => ['product' => [
                ['id' => $vars['serviceid'], 'configoptions' => ['configoption' => []]],
            ]]],
            default => ['result' => 'success'],
        };
    }
}
