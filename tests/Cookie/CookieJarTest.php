<?php

namespace Phaseolies\Support {
    use Tests\Cookie\CookieJarTest;

    if (! function_exists(__NAMESPACE__ . '\setcookie')) {
        function setcookie(string $name, string $value = '', array $options = []): bool
        {
            CookieJarTest::$sent[$name] = rawurlencode($value);

            return true;
        }
    }

    if (! function_exists(__NAMESPACE__ . '\setrawcookie')) {
        function setrawcookie(string $name, string $value = '', array $options = []): bool
        {
            CookieJarTest::$sent[$name] = $value;

            return true;
        }
    }
}

namespace Tests\Cookie {
    use Phaseolies\Support\CookieJar;
    use PHPUnit\Framework\TestCase;

    class CookieJarTest extends TestCase
    {
        /**
         * @var array<string, string>
         */
        public static array $sent = [];

        protected function setUp(): void
        {
            self::$sent = [];
            $_COOKIE = [];
        }

        protected function tearDown(): void
        {
            $_COOKIE = [];
        }

        public function testAStoredValueIsReadBackUnchanged(): void
        {
            $value = 'a b+c=100%25;é';
            $jar = new CookieJar();
            $jar->store('c', $value);

            $_COOKIE['c'] = rawurldecode(self::$sent['c']);

            $this->assertSame($value, $jar->get('c'));
            $this->assertSame(['c' => $value], $jar->all());
        }

        public function testARawValueIsSentWithoutEncoding(): void
        {
            (new CookieJar())->store('c', 'some=value', ['raw' => true]);

            $this->assertSame('some=value', self::$sent['c']);
        }
    }
}
