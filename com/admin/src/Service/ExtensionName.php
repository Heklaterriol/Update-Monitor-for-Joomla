<?php

namespace Custom\Component\UpdateMonitor\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Readable extension names. Manifest names are often language keys ("PKG_FOO") or plain element
 * names ("pkg_foo", "com_joomlaupdate"); this returns the translated name or, failing that, a tidy fallback.
 */
final class ExtensionName
{
    public static function label(string $name, string $type, string $element, string $folder = '', int $client = 0): string
    {
        $name = trim($name);

        if ($name !== '' && !self::looksLikeKey($name)) {
            return $name;
        }

        $key        = $name !== '' ? $name : $element;
        $translated = self::translate($key, $type, $element, $folder, $client);

        return $translated !== '' ? $translated : self::pretty($key);
    }

    /** "PKG_FOO", "pkg_foo", "COM_JOOMLAUPDATE" or any UPPER_CASE_WITH_UNDERSCORES. Single words are real names. */
    private static function looksLikeKey(string $s): bool
    {
        return (bool) preg_match('/^(?:com|mod|plg|pkg|tpl|lib|files|file)_[A-Za-z0-9_]+$/i', $s)
            || (bool) preg_match('/^[A-Z0-9]+(?:_[A-Z0-9]+)+$/', $s);
    }

    /** "pkg_regularlabs_manager" -> "Regularlabs Manager" */
    public static function pretty(string $s): string
    {
        $s = (string) preg_replace('/^(?:com|mod|plg|pkg|tpl|lib|files|file)_/i', '', $s);

        return ucwords(strtolower(str_replace('_', ' ', $s)));
    }

    private static function translate(string $key, string $type, string $element, string $folder, int $client): string
    {
        try {
            $lang = Factory::getApplication()->getLanguage();
            $ext  = match ($type) {
                'plugin'   => 'plg_' . $folder . '_' . $element,
                'template' => 'tpl_' . $element,
                'library'  => 'lib_' . $element,
                'file'     => 'files_' . $element,
                default    => $element,   // components, modules and packages carry their prefix in the element
            };
            $base  = $client === 1 ? JPATH_ADMINISTRATOR : JPATH_SITE;
            $paths = [
                JPATH_ADMINISTRATOR,
                JPATH_ADMINISTRATOR . '/components/' . $element,
                $base . '/modules/' . $element,
                JPATH_PLUGINS . '/' . $folder . '/' . $element,
                $base . '/templates/' . $element,
            ];

            foreach ($paths as $path) {
                $lang->load($ext . '.sys', $path);
            }

            $text = Text::_($key);

            return $text !== $key ? $text : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}
