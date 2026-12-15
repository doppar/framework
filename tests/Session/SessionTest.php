<?php

namespace Tests\Unit\Session;

use Phaseolies\Http\Request;
use Phaseolies\Http\ServerBag;
use Phaseolies\Http\Response;
use Phaseolies\Http\InputBag;
use Phaseolies\Session\Stores\ArrayStore;
use Phaseolies\Session\Stores\FileStore;
use Phaseolies\Support\Session;
use PHPUnit\Framework\TestCase;

class SessionTest extends TestCase
{
    private const COOKIE = 'test_session';

    private string $path;

    private array $config;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/doppar_session_' . bin2hex(random_bytes(6));
        $this->config = [
            'driver' => 'file',
            'lifetime' => 120,
            'expire_on_close' => false,
            'cookie' => self::COOKIE,
            'path' => '/',
            'domain' => null,
            'secure' => false,
            'http_only' => true,
            'same_site' => 'lax',
            'stateless' => ['api/*'],
            'lottery' => [0, 100],
        ];
    }

    protected function tearDown(): void
    {
        (new FileStore($this->path))->flush();

        foreach (glob($this->path . '/*') ?: [] as $entry) {
            is_dir($entry) ? @rmdir($entry) : @unlink($entry);
        }

        @rmdir($this->path);
    }

    private function store(): FileStore
    {
        return new FileStore($this->path, 7200);
    }

    /**
     * Build a request for the given path carrying the given cookies.
     */
    private function request(string $path = '/', array $cookies = [], array $server = []): Request
    {
        $request = new class extends Request {
            public string $fakePath = '/';

            public function __construct()
            {
                //
            }

            public function getPath(): string
            {
                return $this->fakePath;
            }
        };

        $request->fakePath = $path;
        $request->cookies = new InputBag($cookies);
        $request->server = new ServerBag($server);

        return $request;
    }

    private function session(?Request $request = null, ?FileStore $store = null): Session
    {
        $session = new Session($store ?? $this->store(), $this->config);
        $session->attach($request ?? $this->request());

        return $session;
    }

    private function commit(Session $session): Response
    {
        $response = new Response();
        $session->commit($response);

        return $response;
    }

    private function sessionCookie(Response $response): ?\Phaseolies\Http\Response\Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === self::COOKIE) {
                return $cookie;
            }
        }

        return null;
    }

    private function storedFiles(): array
    {
        return glob($this->path . '/*/*') ?: [];
    }

    public function test_a_request_that_never_uses_the_session_stores_nothing_and_sends_no_cookie(): void
    {
        $session = $this->session();

        $response = $this->commit($session);

        $this->assertNull($this->sessionCookie($response));
        $this->assertDirectoryDoesNotExist($this->path);
    }

    public function test_reading_without_a_cookie_does_not_create_a_session(): void
    {
        $session = $this->session();

        $this->assertNull($session->get('missing'));
        $this->assertFalse($session->has('missing'));
        $this->assertSame([], $session->all());

        $this->assertNull($this->sessionCookie($this->commit($session)));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_writing_creates_one_session_and_sends_a_cookie(): void
    {
        $session = $this->session();
        $session->put('user', 7);

        $cookie = $this->sessionCookie($this->commit($session));

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertCount(1, $this->storedFiles());

        $next = $this->session($this->request('/', [self::COOKIE => $cookie->getValue()]));
        $this->assertSame(7, $next->get('user'));
    }

    public function test_a_second_request_with_the_cookie_reuses_the_same_session(): void
    {
        $first = $this->session();
        $first->put('a', 1);
        $cookie = $this->sessionCookie($this->commit($first));

        for ($i = 0; $i < 3; $i++) {
            $session = $this->session($this->request('/', [self::COOKIE => $cookie->getValue()]));
            $session->put('i', $i);
            $this->commit($session);
        }

        $this->assertCount(1, $this->storedFiles());
    }

    public function test_cookieless_requests_that_only_read_never_pile_up_files(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $session = $this->session();
            $session->get('anything');
            $this->commit($session);
        }

        $this->assertSame([], $this->storedFiles());
    }

    public function test_csrf_token_is_created_lazily_and_is_stable(): void
    {
        $session = $this->session();
        $token = $session->token();
        $cookie = $this->sessionCookie($this->commit($session));

        $this->assertSame(32, strlen($token));
        $this->assertSame($token, $session->token());

        $next = $this->session($this->request('/', [self::COOKIE => $cookie->getValue()]));
        $this->assertSame($token, $next->token());
    }

    public function test_stateless_paths_work_in_memory_but_store_nothing(): void
    {
        $session = $this->session($this->request('/api/users'));
        $session->put('a', 1);

        $this->assertTrue($session->isStateless());
        $this->assertSame(1, $session->get('a'));
        $this->assertNotEmpty($session->token());

        $this->assertNull($this->sessionCookie($this->commit($session)));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_stateless_requests_ignore_an_incoming_session_cookie(): void
    {
        $first = $this->session();
        $first->put('secret', 'x');
        $cookie = $this->sessionCookie($this->commit($first));

        $api = $this->session($this->request('/api/me', [self::COOKIE => $cookie->getValue()]));

        $this->assertNull($api->get('secret'));
    }

    public function test_disable_turns_persistence_off_for_a_route(): void
    {
        $session = $this->session($this->request('/webhook'));
        $session->disable();
        $session->put('a', 1);

        $this->assertNull($this->sessionCookie($this->commit($session)));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_regenerate_moves_the_data_to_a_new_id_and_removes_the_old_one(): void
    {
        $first = $this->session();
        $first->put('user', 7);
        $old = $this->sessionCookie($this->commit($first))->getValue();

        $session = $this->session($this->request('/', [self::COOKIE => $old]));
        $session->regenerate();
        $new = $this->sessionCookie($this->commit($session))->getValue();

        $this->assertNotSame($old, $new);
        $this->assertCount(1, $this->storedFiles());
        $this->assertNull($this->store()->read($old));
        $this->assertSame(7, $this->store()->read($new)['data']['user']);
    }

    public function test_invalidate_empties_the_session_and_expires_the_cookie(): void
    {
        $first = $this->session();
        $first->put('user', 7);
        $old = $this->sessionCookie($this->commit($first))->getValue();

        $session = $this->session($this->request('/', [self::COOKIE => $old]));
        $session->invalidate();
        $cookie = $this->sessionCookie($this->commit($session));

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(1, $cookie->getExpiresTime());
    }

    public function test_destroy_removes_the_stored_session(): void
    {
        $first = $this->session();
        $first->put('user', 7);
        $old = $this->sessionCookie($this->commit($first))->getValue();

        $session = $this->session($this->request('/', [self::COOKIE => $old]));
        $session->destroy();
        $this->commit($session);

        $this->assertNull($this->store()->read($old));
        $this->assertSame([], $session->all());
    }

    public function test_logout_style_invalidate_then_new_token_keeps_one_clean_session(): void
    {
        $first = $this->session();
        $first->put('user', 7);
        $old = $this->sessionCookie($this->commit($first))->getValue();

        $session = $this->session($this->request('/', [self::COOKIE => $old]));
        $session->invalidate();
        $session->regenerateToken();
        $new = $this->sessionCookie($this->commit($session))->getValue();

        $this->assertNotSame($old, $new);
        $this->assertNull($this->store()->read($old));
        $this->assertArrayNotHasKey('user', $this->store()->read($new)['data']);
        $this->assertCount(1, $this->storedFiles());
    }

    public function test_a_forged_or_unknown_cookie_is_treated_as_no_session(): void
    {
        foreach (['../../../etc/passwd', str_repeat('a', 40), 'x'] as $value) {
            $session = $this->session($this->request('/', [self::COOKIE => $value]));

            $this->assertNull($session->get('user'));
            $session->put('user', 1);
            $cookie = $this->sessionCookie($this->commit($session));

            $this->assertNotSame($value, $cookie->getValue());
            $this->assertMatchesRegularExpression(FileStore::ID_PATTERN, $cookie->getValue());
        }
    }

    public function test_set_id_ignores_ids_that_are_not_well_formed(): void
    {
        $session = $this->session();
        $before = $session->getId();

        $session->setId('../../x');

        $this->assertSame($before, $session->getId());
    }

    public function test_an_old_session_id_is_rotated_but_keeps_its_data(): void
    {
        $id = bin2hex(random_bytes(20));
        $this->store()->write($id, ['user' => 7, 'last_regenerated' => time() - 99999]);

        $session = $this->session($this->request('/', [self::COOKIE => $id]));
        $this->assertSame(7, $session->get('user'));
        $new = $this->sessionCookie($this->commit($session))->getValue();

        $this->assertNotSame($id, $new);
        $this->assertSame(7, $this->store()->read($new)['data']['user']);

        // The old id only leads to the new one for a short while.
        $this->assertSame($new, $this->store()->read($id)['data']['_rotated_to']);
        $this->assertSame(7, $this->session($this->request('/', [self::COOKIE => $id]))->get('user'));
    }

    public function test_an_unchanged_session_is_not_rewritten(): void
    {
        $first = $this->session();
        $first->put('a', 1);
        $value = $this->sessionCookie($this->commit($first))->getValue();
        $file = $this->path . '/' . substr($value, 0, 2) . '/' . $value;
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Windows does not report stable inode numbers.');
        }

        $inode = fileinode($file);

        $session = $this->session($this->request('/', [self::COOKIE => $value]));
        $session->get('a');
        $this->commit($session);

        clearstatcache();
        $this->assertSame($inode, fileinode($file));
    }

    public function test_peek_data_survives_a_redirect_like_flash(): void
    {
        $first = $this->session();
        $first->flash('status', 'saved');
        $value = $this->sessionCookie($this->commit($first))->getValue();

        $next = $this->session($this->request('/', [self::COOKIE => $value]));
        $this->assertSame('saved', $next->getPeek('status'));
        $this->assertNull($next->get('status'));
    }

    public function test_the_secure_flag_follows_the_request_when_not_configured(): void
    {
        $this->config['secure'] = null;

        foreach ([['HTTPS' => 'on', true], ['HTTPS' => 'off', false]] as $case) {
            $expected = array_pop($case);
            $session = $this->session($this->request('/', [], $case));
            $session->put('a', 1);

            $this->assertSame($expected, $this->sessionCookie($this->commit($session))->isSecure());
        }
    }

    public function test_samesite_none_forces_a_secure_cookie(): void
    {
        $this->config['same_site'] = 'none';
        $session = $this->session();
        $session->put('a', 1);

        $this->assertTrue($this->sessionCookie($this->commit($session))->isSecure());
    }

    public function test_it_works_with_any_store_implementation(): void
    {
        $store = new ArrayStore();
        $session = new Session($store, $this->config);
        $session->attach($this->request());
        $session->put('a', 1);
        $cookie = $this->sessionCookie($this->commit($session));

        $next = new Session($store, $this->config);
        $next->attach($this->request('/', [self::COOKIE => $cookie->getValue()]));

        $this->assertSame(1, $next->get('a'));
    }

    public function test_the_deletion_cookie_is_secure_too_when_samesite_is_none(): void
    {
        $this->config['same_site'] = 'none';
        $this->config['secure'] = false;
        $session = $this->session();
        $session->put('a', 1);
        $cookie = $this->sessionCookie($this->commit($session));

        $next = $this->session($this->request('/', [self::COOKIE => $cookie->getValue()]));
        $next->invalidate();
        $expired = $this->sessionCookie($this->commit($next));

        $this->assertLessThan(time(), $expired->getExpiresTime());
        $this->assertTrue($expired->isSecure());
        $this->assertSame('none', strtolower((string) $expired->getSameSite()));
    }

    private function twoRequestsOnOneSession(): array
    {
        $first = $this->session();
        $first->put('user', 1);
        $first->put('_flash', ['kept' => 'yes']);
        $cookie = $this->sessionCookie($this->commit($first))->getValue();

        $make = fn() => $this->session($this->request('/', [self::COOKIE => $cookie]));
        $a = $make();
        $b = $make();
        $a->get('user');
        $b->get('user');

        return [$cookie, $a, $b];
    }

    public function test_concurrent_requests_do_not_overwrite_each_others_changes(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOnOneSession();

        $a->put('cart', ['apple']);
        $a->put('_flash', ['kept' => 'yes', 'from_a' => 'a']);
        $b->put('wishlist', ['pear']);
        $b->put('_flash', ['kept' => 'yes', 'from_b' => 'b']);
        $b->forget('user');

        $this->commit($a);
        $this->commit($b);

        $merged = $this->session($this->request('/', [self::COOKIE => $cookie]))->all();

        $this->assertSame(['apple'], $merged['cart']);
        $this->assertSame(['pear'], $merged['wishlist']);
        $this->assertArrayNotHasKey('user', $merged);
        $this->assertSame(['kept' => 'yes', 'from_a' => 'a', 'from_b' => 'b'], $merged['_flash']);
    }

    public function test_the_last_writer_wins_for_the_same_key(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOnOneSession();

        $a->put('user', 2);
        $b->put('user', 3);
        $this->commit($a);
        $this->commit($b);

        $this->assertSame(3, $this->session($this->request('/', [self::COOKIE => $cookie]))->get('user'));
    }

    public function test_an_invalidated_session_is_not_merged_with_concurrent_changes(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOnOneSession();

        $a->put('cart', ['apple']);
        $this->commit($a);

        $b->invalidate();
        $this->commit($b);

        $this->assertNull($this->session($this->request('/', [self::COOKIE => $cookie]))->get('cart'));
        $this->assertSame([], $this->storedFiles());
    }

    /**
     * Two requests that loaded the same stored session, which already holds the given data.
     */
    private function twoRequestsOn(array $data): array
    {
        $first = $this->session();
        $first->put($data);
        $cookie = $this->sessionCookie($this->commit($first))->getValue();

        $make = fn() => $this->session($this->request('/', [self::COOKIE => $cookie]));
        $a = $make();
        $b = $make();
        $a->all();
        $b->all();

        return [$cookie, $a, $b];
    }

    private function stored(string $cookie): array
    {
        return $this->session($this->request('/', [self::COOKIE => $cookie]))->all();
    }

    public function test_concurrent_appends_to_the_same_list_are_all_kept(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => ['x']]);

        $a->put('cart', ['x', 'apple']);
        $b->put('cart', ['x', 'pear']);
        $this->commit($a);
        $this->commit($b);

        $cart = $this->stored($cookie)['cart'];

        $this->assertTrue(array_is_list($cart));
        $this->assertSame(['apple', 'pear', 'x'], $this->sorted($cart));
    }

    public function test_concurrent_appends_are_kept_whichever_request_saves_first(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => ['x']]);

        $a->put('cart', ['x', 'apple']);
        $b->put('cart', ['x', 'pear']);
        $this->commit($b);
        $this->commit($a);

        $this->assertSame(['apple', 'pear', 'x'], $this->sorted($this->stored($cookie)['cart']));
    }

    public function test_a_concurrent_removal_and_append_on_a_list_are_both_applied(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => ['x', 'y']]);

        $a->put('cart', ['y']);
        $b->put('cart', ['x', 'y', 'z']);
        $this->commit($a);
        $this->commit($b);

        $this->assertSame(['y', 'z'], $this->sorted($this->stored($cookie)['cart']));
    }

    public function test_concurrent_appends_of_arrays_to_a_list_are_all_kept(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => [['id' => 1, 'qty' => 1]]]);

        $a->put('cart', [['id' => 1, 'qty' => 1], ['id' => 2, 'qty' => 1]]);
        $b->put('cart', [['id' => 1, 'qty' => 1], ['id' => 3, 'qty' => 1]]);
        $this->commit($a);
        $this->commit($b);

        $ids = array_column($this->stored($cookie)['cart'], 'id');
        sort($ids);

        $this->assertSame([1, 2, 3], $ids);
    }

    public function test_concurrent_appends_of_objects_to_a_list_are_all_kept(): void
    {
        // Objects read back from storage are new instances, so they must be
        // matched by content and not by identity.
        $item = fn (int $id) => (object) ['id' => $id];

        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => [$item(1)]]);

        $a->put('cart', [$a->get('cart')[0], $item(2)]);
        $b->put('cart', [$b->get('cart')[0], $item(3)]);
        $this->commit($a);
        $this->commit($b);

        $ids = array_map(fn ($o) => $o->id, $this->stored($cookie)['cart']);
        sort($ids);

        $this->assertSame([1, 2, 3], $ids);
    }

    public function test_two_requests_appending_the_same_value_each_add_it(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => ['apple']]);

        $a->put('cart', ['apple', 'apple']);
        $b->put('cart', ['apple', 'apple']);
        $this->commit($a);
        $this->commit($b);

        $this->assertSame(['apple', 'apple', 'apple'], $this->stored($cookie)['cart']);
    }

    public function test_two_requests_that_both_create_a_list_keep_both_items(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['user' => 1]);

        $a->put('basket', ['apple']);
        $b->put('basket', ['pear']);
        $this->commit($a);
        $this->commit($b);

        $this->assertSame(['apple', 'pear'], $this->sorted($this->stored($cookie)['basket']));
    }

    public function test_a_list_nested_in_an_array_is_merged_the_same_way(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['basket' => ['items' => ['x'], 'currency' => 'usd']]);

        $a->put('basket', ['items' => ['x', 'apple'], 'currency' => 'usd']);
        $b->put('basket', ['items' => ['x', 'pear'], 'currency' => 'eur']);
        $this->commit($a);
        $this->commit($b);

        $basket = $this->stored($cookie)['basket'];

        $this->assertSame(['apple', 'pear', 'x'], $this->sorted($basket['items']));
        $this->assertSame('eur', $basket['currency']);
    }

    public function test_a_list_changed_by_one_request_only_is_written_as_that_request_left_it(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['cart' => ['x'], 'other' => 1]);

        $a->put('cart', ['z', 'x']);
        $b->put('other', 2);
        $this->commit($b);
        $this->commit($a);

        $stored = $this->stored($cookie);

        $this->assertSame(['z', 'x'], $stored['cart']);
        $this->assertSame(2, $stored['other']);
    }

    public function test_a_request_that_finishes_after_logout_does_not_bring_the_session_back(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['user' => 1]);

        // A is the logout request, B was already running on the same session.
        $a->invalidate();
        $this->commit($a);

        $b->put('cart', ['apple']);
        $late = $this->commit($b);

        $this->assertNull($this->store()->read($cookie), 'The destroyed session was written back.');
        $this->assertSame([], $this->storedFiles());
        $this->assertNull($this->sessionCookie($late), 'The old session cookie was sent again.');
        $this->assertSame([], $this->stored($cookie));
    }

    public function test_a_request_that_finishes_after_logout_does_not_bring_the_session_back_either_way_round(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['user' => 1]);

        $b->put('cart', ['apple']);
        $this->commit($b);

        $a->invalidate();
        $this->commit($a);

        $this->assertNull($this->store()->read($cookie));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_a_request_on_a_session_that_was_destroyed_meanwhile_does_not_recreate_it(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['user' => 1]);

        $a->destroy();
        $this->commit($a);

        $b->put('flash', 'late');
        $this->commit($b);

        $this->assertNull($this->store()->read($cookie));
        $this->assertSame([], $this->storedFiles());
    }

    public function test_a_request_that_finishes_after_the_id_was_rotated_does_not_clobber_the_new_session(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['user' => 1]);

        // A is a login style request that rotates the id, B is still on the old one.
        $a->regenerate();
        $a->put('rotated', true);
        $rotated = $this->sessionCookie($this->commit($a))->getValue();

        $b->put('cart', ['apple']);
        $late = $this->commit($b);

        $this->assertNull($this->store()->read($cookie), 'The rotated-away id came back.');
        $this->assertNotNull($this->store()->read($rotated));
        $this->assertTrue($this->stored($rotated)['rotated']);

        // B must not send a cookie, which would replace or expire the one A issued.
        $this->assertNull($this->sessionCookie($late));
    }

    public function test_an_unchanged_request_still_slides_the_session(): void
    {
        [$cookie, $a] = $this->twoRequestsOn(['user' => 1]);

        $this->assertSame($cookie, $this->sessionCookie($this->commit($a))->getValue());
    }

    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    public function test_a_request_that_empties_the_session_does_not_delete_a_concurrent_save(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['url.intended' => '/x']);

        // A consumes the only key, so its session looks empty. B logs in and saves first.
        $a->forget('url.intended');
        $b->put('user', 7);
        $this->commit($b);

        $late = $this->commit($a);

        $this->assertSame(7, $this->stored($cookie)['user'] ?? null, 'The concurrent login was deleted.');
        $this->assertArrayNotHasKey('url.intended', $this->stored($cookie));

        $cookieSent = $this->sessionCookie($late);
        $this->assertNotNull($cookieSent);
        $this->assertGreaterThan(time(), $cookieSent->getExpiresTime(), 'The late request expired the cookie.');
    }

    public function test_a_request_that_empties_an_unchanged_session_still_removes_it(): void
    {
        [$cookie, $a] = $this->twoRequestsOn(['url.intended' => '/x']);

        $a->forget('url.intended');
        $response = $this->commit($a);

        $this->assertNull($this->store()->read($cookie), 'An emptied session was kept.');
        $this->assertSame([], $this->storedFiles());
        $this->assertLessThan(time(), $this->sessionCookie($response)->getExpiresTime());
    }

    public function test_a_request_that_empties_the_session_while_another_creates_a_list_keeps_the_list(): void
    {
        [$cookie, $a, $b] = $this->twoRequestsOn(['flash' => 'once']);

        // A consumes the flash message, which leaves its session empty. B adds a cart.
        $a->forget('flash');
        $b->put('cart', ['apple']);
        $this->commit($b);
        $this->commit($a);

        $stored = $this->stored($cookie);

        $this->assertArrayNotHasKey('flash', $stored);
        $this->assertSame(['apple'], $stored['cart'] ?? null);
    }

    public function test_regenerate_after_set_id_ends_both_sessions_it_replaced(): void
    {
        $first = $this->session();
        $first->put('a', 1);
        $a = $this->sessionCookie($this->commit($first))->getValue();

        $second = $this->session();
        $second->put('b', 2);
        $b = $this->sessionCookie($this->commit($second))->getValue();

        // Load A, switch to B, then regenerate: neither old id may stay valid.
        $session = $this->session($this->request('/', [self::COOKIE => $a]));
        $session->all();
        $session->setId($b);
        $session->regenerate();
        $new = $this->sessionCookie($this->commit($session))->getValue();

        $this->assertNotContains($new, [$a, $b]);
        $this->assertNull($this->store()->read($a), 'The first id is still valid.');
        $this->assertNull($this->store()->read($b), 'The id that was switched to is still valid.');
        $this->assertNotNull($this->store()->read($new));
    }

    public function test_set_id_on_a_rotated_id_uses_the_live_id(): void
    {
        // X was rotated to Y, so X only holds a pointer.
        $y = bin2hex(random_bytes(20));
        $x = bin2hex(random_bytes(20));
        $this->store()->write($y, ['user' => 7, 'last_regenerated' => time()]);
        $this->store()->write($x, ['_rotated_to' => $y, '_rotated_until' => time() + 60]);

        $session = $this->session();
        $session->setId($x);

        $this->assertSame($y, $session->getId(), 'getId() returned the pointer instead of the live session.');
        $this->assertSame(7, $session->get('user'));

        $session->put('seen', true);
        $cookie = $this->sessionCookie($this->commit($session))->getValue();

        $this->assertSame($y, $cookie);
        $this->assertTrue($this->stored($y)['seen']);
    }

    public function test_set_id_removes_the_session_it_replaces(): void
    {
        $session = $this->session();
        $session->put('a', 1);
        $old = $this->sessionCookie($this->commit($session))->getValue();

        $next = $this->session($this->request('/', [self::COOKIE => $old]));
        $new = bin2hex(random_bytes(20));
        $next->setId($new);
        $next->put('b', 2);
        $this->commit($next);

        $this->assertNull($this->store()->read($old));
        $this->assertNotNull($this->store()->read($new));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('disabledLotteries')]
    public function test_a_disabled_lottery_never_sweeps(mixed $lottery): void
    {
        $this->config['lottery'] = $lottery;
        $store = new class($this->path, 7200) extends FileStore {
            public int $sweeps = 0;

            public function sweep(int $maxLifetime): int
            {
                $this->sweeps++;

                return 0;
            }
        };

        for ($i = 0; $i < 60; $i++) {
            $session = $this->session(null, $store);
            $session->put('a', $i);
            $this->commit($session);
            $session->terminate();
        }

        $this->assertSame(0, $store->sweeps, 'The sweep ran although the lottery is switched off.');
    }

    public static function disabledLotteries(): array
    {
        return ['null' => [null], 'empty array' => [[]], 'false' => [false], 'zero chances' => [[0, 100]]];
    }

    public function test_set_id_ignores_an_id_that_ends_in_a_newline(): void
    {
        $session = $this->session();
        $before = $session->getId();

        $session->setId(bin2hex(random_bytes(20)) . "\n");

        $this->assertSame($before, $session->getId());
    }

    public function test_the_sweep_runs_after_the_response_not_while_saving(): void
    {
        $this->config['lottery'] = [1, 1];
        $store = new class($this->path, 7200) extends FileStore {
            public int $sweeps = 0;

            public function sweep(int $maxLifetime): int
            {
                $this->sweeps++;

                return 0;
            }
        };

        $session = $this->session(null, $store);
        $session->put('a', 1);
        $this->commit($session);

        $this->assertSame(0, $store->sweeps);

        $session->terminate();
        $session->terminate();

        $this->assertSame(1, $store->sweeps);
    }

    private function statelessSession(FileStore $store, array $cookies = []): Session
    {
        $session = new Session($store, $this->config);
        $session->attach($this->request('/api/user', $cookies));

        return $session;
    }

    private function seedSession(FileStore $store, array $data): string
    {
        $id = bin2hex(random_bytes(20));
        $store->write($id, $data + ['last_regenerated' => time()]);

        return $id;
    }

    public function testEnableLoadsAndSavesTheSessionOnAStatelessPath(): void
    {
        $store = $this->store();
        $id = $this->seedSession($store, ['user' => 7]);
        $session = $this->statelessSession($store, [self::COOKIE => $id]);

        $this->assertFalse($session->isStateful());

        $session->enable();

        $this->assertTrue($session->isStateful());
        $this->assertFalse($session->isStateless());
        $this->assertSame(7, $session->get('user'));

        $session->put('cart', 'apple');
        $session->commit(new Response());

        $this->assertSame('apple', $store->read($id)['data']['cart']);
    }

    public function testEnableReloadsASessionThatWasAlreadyUsedInMemory(): void
    {
        $store = $this->store();
        $id = $this->seedSession($store, ['user' => 7, '_token' => 'stored']);
        $session = $this->statelessSession($store, [self::COOKIE => $id]);

        $this->assertNull($session->get('user'));
        $session->put('locale', 'fr');
        $session->token();

        $session->enable();

        $this->assertSame(7, $session->get('user'));
        $this->assertSame('fr', $session->get('locale'));
        $this->assertSame('stored', $session->token());
    }

    public function testEnableKeepsTheTokenCreatedInMemoryWhenNothingIsStored(): void
    {
        $session = $this->statelessSession($this->store());
        $token = $session->token();

        $session->enable();

        $this->assertSame($token, $session->token());
    }

    public function testEnableDoesNotUndoASessionEndedInMemory(): void
    {
        $store = $this->store();
        $id = $this->seedSession($store, ['user' => 7]);
        $session = $this->statelessSession($store, [self::COOKIE => $id]);

        $session->flush();
        $session->enable();

        $this->assertNull($session->get('user'));

        $session->commit(new Response());

        $this->assertNull($store->read($id));
    }

    public function testEnableAppliesAnIdChangeRequestedInMemory(): void
    {
        foreach (['regenerate', 'invalidate'] as $method) {
            $store = $this->store();
            $id = $this->seedSession($store, ['cart' => 'apple']);
            $session = $this->statelessSession($store, [self::COOKIE => $id]);

            $session->{$method}();
            $session->put('user', 7);
            $session->enable();
            $session->commit(new Response());

            $this->assertNull($store->read($id), "The old id survived {$method}().");
            $this->assertNotSame($id, $session->getId());

            $data = $store->read($session->getId())['data'];

            $this->assertSame(7, $data['user']);
            $this->assertSame($method === 'regenerate' ? 'apple' : null, $data['cart'] ?? null);
        }
    }

    public function testDisableWinsOverAnEarlierEnable(): void
    {
        $session = $this->statelessSession($this->store());
        $session->enable();
        $session->disable();

        $this->assertFalse($session->isStateful());
        $this->assertTrue($session->isStateless());
    }
}
