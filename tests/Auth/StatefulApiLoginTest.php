<?php

namespace Tests\Unit\Auth;

use Phaseolies\Auth\Authable;
use Phaseolies\Auth\Security\Authenticate;
use Phaseolies\Config\Config;
use Phaseolies\DI\Container;
use Phaseolies\Session\Stores\ArrayStore;
use Phaseolies\Support\Session;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class StatefulApiLoginUser extends Authable
{
    public static function find(string|int|array $primaryKey)
    {
        $user = new self();
        $user->id = $primaryKey;

        return $user;
    }
}

class StatefulApiLoginTest extends TestCase
{
    private Session $session;

    private Authenticate $auth;

    protected function setUp(): void
    {
        $GLOBALS['authenticateStubsActive'] = false;

        $this->session = new Session(new ArrayStore(), ['cookie' => 'test_session', 'lottery' => [0, 100]]);

        $container = new MockContainer();
        Container::setInstance($container);
        $container->instance('session', $this->session);
        $container->instance('request', new class {
            public function isApiRequest(): bool
            {
                return true;
            }
        });

        Config::set('app.key', 'base64:7n/+NIB4i3LQ6+ZbrclxuwyEqG5Uprufs90NJGL2pls=');

        $this->auth = new class('web', ['model' => StatefulApiLoginUser::class, 'session_key' => 'user']) extends Authenticate {
            public function hasTwoFactorEnabled(Authable $user): bool
            {
                return true;
            }
        };
    }

    protected function tearDown(): void
    {
        Container::forgetInstance();
    }

    public function testATokenApiLoginStillSkipsTheTwoFactorChallenge(): void
    {
        $this->auth->login(StatefulApiLoginUser::find(5));

        $this->assertSame(5, $this->session->get('user'));
        $this->assertNull($this->session->get('2fa_web_user_id'));
    }

    public function testAStatefulApiLoginWaitsForTheTwoFactorChallenge(): void
    {
        $this->session->enable();

        $this->auth->login(StatefulApiLoginUser::find(5));

        $this->assertNull($this->session->get('user'));
        $this->assertSame(5, $this->session->get('2fa_web_user_id'));
    }

    public function testSessionUserReadsTheSignedInUser(): void
    {
        $this->session->put('user', 9);

        $this->assertSame(9, $this->auth->sessionUser()->id);
    }
}
