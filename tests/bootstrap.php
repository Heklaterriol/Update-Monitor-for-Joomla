<?php
/**
 * Minimal stand-ins for the Joomla classes the services use, so that the security-relevant logic can be tested
 * with plain PHP (no Joomla, no database, no network). Run: tests/run.sh
 */

namespace Joomla\CMS\Http {
    class FakeResponse
    {
        public function __construct(public int $code, public string $body, public array $h = [])
        {
        }

        public function getStatusCode()
        {
            return $this->code;
        }

        public function getBody()
        {
            return $this->body;
        }

        public function getHeaderLine($n)
        {
            return $this->h[$n] ?? '';
        }
    }

    class HttpFactory
    {
        public static array $queue = [];
        public static array $calls = [];

        public static function getHttp($o = [])
        {
            return new class () {
                public function get($url, $h = [], $t = 10)
                {
                    HttpFactory::$calls[] = $url;

                    return array_shift(HttpFactory::$queue) ?? new FakeResponse(500, '');
                }

                public function post($url, $data, $h = [], $t = 10)
                {
                    HttpFactory::$calls[] = $url;

                    return array_shift(HttpFactory::$queue) ?? new FakeResponse(500, '');
                }
            };
        }
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static function getApplication()
        {
            return new class () {
                public function getLanguage()
                {
                    return new class () {
                        public function load()
                        {
                            return true;
                        }
                    };
                }

                public function get($k, $d = null)
                {
                    return $d;
                }
            };
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        /** key (upper case) => translation, set by tests */
        public static array $map = [];

        public static function _($k)
        {
            return self::$map[strtoupper($k)] ?? $k;
        }

        public static function sprintf($k, ...$a)
        {
            return $k . '|' . implode('|', $a);
        }
    }
}

namespace Joomla\Database {
    interface DatabaseInterface
    {
    }

    class ParameterType
    {
        public const STRING  = 'string';
        public const INTEGER = 'int';
    }
}

namespace Joomla\Registry {
    class Registry
    {
        public function __construct(private array $d = [])
        {
        }

        public function get($k, $d = null)
        {
            return $this->d[$k] ?? $d;
        }
    }
}

namespace Joomla\CMS\Mail {
    interface MailerFactoryInterface
    {
    }
}

namespace Joomla\CMS\User {
    interface UserFactoryInterface
    {
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function root()
        {
            return 'https://example.test/';
        }
    }
}

namespace {
    \define('_JEXEC', 1);
    \define('JVERSION', '5.4.0');
    \define('JPATH_ADMINISTRATOR', '/nonexistent/administrator');
    \define('JPATH_SITE', '/nonexistent');
    \define('JPATH_PLUGINS', '/nonexistent/plugins');

    $dir = \dirname(__DIR__) . '/com/admin/src/Service/';

    foreach (['Severity', 'VersionJump', 'Store', 'Stats', 'ExtensionName', 'Findings', 'Channels', 'Notifier', 'Monitor'] as $class) {
        require_once $dir . $class . '.php';
    }

    $bad = 0;
    $t   = function (string $name, bool $ok) use (&$bad): void {
        echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";

        if (!$ok) {
            $bad++;
        }
    };
}
