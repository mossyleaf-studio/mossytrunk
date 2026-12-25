<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Presentation\Web;

use App\Identity\Domain\UserRepository;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\FakeAccounts;
use App\Tests\Support\Json;
use App\Tests\Support\SignsInClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class AuthenticationTest extends WebTestCase
{
    use SignsInClient;

    public function testAnonymousPagesRedirectToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/products');

        self::assertResponseRedirects('/login');
    }

    public function testSignedInUsersSkipTheLogin(): void
    {
        $client = self::signedInClient();

        $client->request('GET', '/login');

        self::assertResponseRedirects('/dashboard');
    }

    public function testSignedOutVisitorsSignInWithTheirMossyleafAccount(): void
    {
        $client = self::createClient();

        $client->request('GET', '/login');

        $query = $this->authorizeQuery($client);
        self::assertSame(['code', 'mossytrunk', 'http://localhost/login/check', 'openid email profile', 'S256'], [$query['response_type'], $query['client_id'], $query['redirect_uri'], $query['scope'], $query['code_challenge_method']]);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22,}$/', $query['state']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $query['code_challenge']);
    }

    public function testANewAccountSignsInAndLandsWhereItWasGoing(): void
    {
        $client = self::createClient();
        $client->request('GET', '/products');
        $client->request('GET', '/login');
        $state = $this->authorizeQuery($client)['state'];

        $client->request('GET', '/login/check', ['state' => $state, 'code' => FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com', 'name' => 'Fern', 'mossytrunk_workspace' => 'Atelier Mousse'])]);

        self::assertResponseRedirects('/products');
        $client->jsonRequest('GET', '/api/products');
        self::assertResponseIsSuccessful();
        self::assertSame('Atelier Mousse', self::getContainer()->get(UserRepository::class)->findByAccountId('account-1')?->workspace()->name());
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));
    }

    public function testAFailedRequestKeepsTheSessionOfAUserWhoSignedIn(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'code' => FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com', 'mossytrunk_workspace' => 'Atelier Mousse'])]);

        $client->jsonRequest('POST', '/api/categories', ['name' => '']);
        self::assertResponseStatusCodeSame(422);
        $client->request('GET', '/products');

        self::assertResponseIsSuccessful();
        self::assertNotNull(self::getContainer()->get(UserRepository::class)->findByAccountId('account-1'));
    }

    public function testAnExistingUserSignsInWithTheirEmail(): void
    {
        $client = self::createClient();
        $user = self::createMemberFromBeforeAccounts('Atelier', 'louis@example.com');
        $client->request('GET', '/login');

        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'code' => FakeAccounts::code(['sub' => 'account-1', 'email' => 'louis@example.com', 'email_verified' => true])]);

        self::assertResponseRedirects('/dashboard');
        self::assertSame((string) $user->id(), (string) self::getContainer()->get(UserRepository::class)->findByAccountId('account-1')?->id());
    }

    public function testAnUnknownStateIsRefused(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        $client->request('GET', '/login/check', ['state' => 'forged', 'code' => FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com'])]);
        self::assertResponseRedirects('/login?failed=1');
        $client->followRedirect();

        self::assertSame('This sign-in took too long or was opened in another tab, please try again.', Json::string(self::props($client), 'error'));
        $client->jsonRequest('GET', '/api/products');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAStateIsUsedOnlyOnce(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        $state = $this->authorizeQuery($client)['state'];
        $client->request('GET', '/login/check', ['state' => $state, 'code' => 'not-a-code']);
        $client->followRedirect();
        self::assertSame('Unable to sign in, please try again.', Json::string(self::props($client), 'error'));

        $client->request('GET', '/login/check', ['state' => $state, 'code' => FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com'])]);
        $client->followRedirect();

        self::assertSame('This sign-in took too long or was opened in another tab, please try again.', Json::string(self::props($client), 'error'));
    }

    public function testTooManyPendingSignInsRefuseTheOldest(): void
    {
        $client = self::createClient();
        $states = [];
        for ($attempt = 0; $attempt < 6; ++$attempt) {
            $client->request('GET', '/login');
            $states[] = $this->authorizeQuery($client)['state'];
        }
        $code = FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com']);

        $client->request('GET', '/login/check', ['state' => $states[0], 'code' => $code]);
        self::assertResponseRedirects('/login?failed=1');
        $client->followRedirect();
        self::assertSame('This sign-in took too long or was opened in another tab, please try again.', Json::string(self::props($client), 'error'));

        $client->request('GET', '/login/check', ['state' => $states[1], 'code' => $code]);
        self::assertResponseRedirects('/dashboard');
    }

    public function testAnAccountWithoutAccessSeesWhy(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'error' => 'access_denied']);
        $client->followRedirect();

        self::assertSame('Your mossyleaf account does not have access to MossyTrunk yet: ask the person who manages mossyleaf accounts to give you access.', Json::string(self::props($client), 'error'));
    }

    public function testAFailedSignInStaysExplainedAcrossLanguagesUntilARetry(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'error' => 'access_denied']);
        $client->followRedirect();
        $english = Json::string(self::props($client), 'error');

        $client->getCookieJar()->set(new Cookie('locale', 'fr'));
        $client->request('GET', '/login?failed=1');
        $french = Json::string(self::props($client), 'error');
        $client->getCookieJar()->expire('locale');
        $client->request('GET', '/login?failed=1');

        self::assertSame($english, Json::string(self::props($client), 'error'));
        self::assertNotSame($english, $french);
        $client->request('GET', '/login');
        self::assertArrayHasKey('state', $this->authorizeQuery($client));
        $client->request('GET', '/login?failed=1');
        self::assertArrayHasKey('state', $this->authorizeQuery($client));
    }

    public function testAnEmailTakenByAnotherAccountIsExplained(): void
    {
        $client = self::createClient();
        self::createMember('Atelier', 'louis@example.com');
        $client->request('GET', '/login');

        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'code' => FakeAccounts::code(['sub' => 'account-2', 'email' => 'louis@example.com'])]);
        $client->followRedirect();

        self::assertSame('A user already exists with the address “louis@example.com”.', Json::string(self::props($client), 'error'));
        $client->getCookieJar()->set(new Cookie('locale', 'fr'));
        $client->request('GET', '/login?failed=1');
        $french = Json::string(self::props($client), 'error');
        self::assertStringContainsString('louis@example.com', $french);
        self::assertStringNotContainsString('A user already exists', $french);
    }

    public function testSigningOutAlsoSignsOutOfTheMossyleafAccount(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        $code = FakeAccounts::code(['sub' => 'account-1', 'email' => 'fern@example.com']);
        $client->request('GET', '/login/check', ['state' => $this->authorizeQuery($client)['state'], 'code' => $code]);

        $client->request('POST', '/logout', ['_csrf_token' => $this->logoutToken($client)]);

        self::assertResponseRedirects('https://accounts.test/end-session?client_id=mossytrunk&id_token_hint=id.'.$code.'&post_logout_redirect_uri=http%3A%2F%2Flocalhost%2F');
        $client->jsonRequest('GET', '/api/products');
        self::assertResponseStatusCodeSame(401);
    }

    public function testSigningOutOfASessionWithoutIdTokenOnlyEndsTheMossyleafSession(): void
    {
        $client = self::createClient();
        $client->loginUser(SecurityUser::fromUser(self::createMember()));

        $client->request('POST', '/logout', ['_csrf_token' => $this->logoutToken($client)]);

        self::assertResponseRedirects('https://accounts.test/end-session?client_id=mossytrunk');
        $client->jsonRequest('GET', '/api/products');
        self::assertResponseStatusCodeSame(401);
    }

    public function testCrossSiteApiWritesAreRejected(): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print'], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print'], ['HTTP_ORIGIN' => 'https://evil.example']);
        self::assertResponseStatusCodeSame(403);

        $client->jsonRequest('POST', '/api/categories', ['name' => 'Print'], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseStatusCodeSame(201);
    }

    #[DataProvider('encodedApiPaths')]
    public function testCrossSiteWritesToAnEncodedApiPathAreRejected(string $path): void
    {
        $client = self::signedInClient();

        $client->jsonRequest('POST', $path, ['name' => 'Print'], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame(['title' => 'Request refused', 'status' => 403, 'detail' => 'Request from another origin refused.'], Json::decode((string) $client->getResponse()->getContent()));
    }

    /** @return iterable<string, array{string}> */
    public static function encodedApiPaths(): iterable
    {
        yield 'plain' => ['/api/categories'];
        yield 'encoded letter' => ['/%61pi/categories'];
        yield 'encoded slash' => ['/api%2Fcategories'];
    }

    private function logoutToken(KernelBrowser $client): string
    {
        $client->request('GET', '/settings');
        $session = Json::decode((string) $client->getCrawler()->filter('#app-session')->text());
        self::assertSame('https://accounts.test', Json::string($session, 'accountsUrl'));

        return Json::string($session, 'logoutToken');
    }

    /**
     * @return array<string, string>
     */
    private function authorizeQuery(KernelBrowser $client): array
    {
        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://accounts.test/authorize?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);

        $strings = [];
        foreach ($query as $name => $value) {
            $strings[(string) $name] = \is_string($value) ? $value : '';
        }

        return $strings;
    }

    /**
     * @return array<mixed>
     */
    private static function props(KernelBrowser $client): array
    {
        return Json::decode((string) $client->getCrawler()->filter('[data-symfony--ux-vue--vue-props-value]')->attr('data-symfony--ux-vue--vue-props-value'));
    }
}
