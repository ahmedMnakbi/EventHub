<?php

namespace App\Tests\Security;

class SecurityHeadersTest extends SecurityTestCase
{
    public function testContentSecurityPolicyBlocksInlineCode(): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();

        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $policy);
        self::assertStringContainsString("frame-ancestors 'none'", $policy);
        self::assertStringNotContainsString('unsafe', $policy);

        // Every inline script of the page carries the nonce announced in the header.
        $scripts = $crawler->filter('script:not([src])');
        self::assertGreaterThan(0, $scripts->count());
        foreach ($scripts as $script) {
            self::assertStringContainsString("'nonce-".$script->getAttribute('nonce')."'", $policy);
        }
        self::assertCount(0, $crawler->filter('[style], [onclick], [onsubmit]'));
    }

    public function testOtherSecurityHeaders(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHasHeader('Referrer-Policy');
    }

    public function testCssIsNotImportedFromJavaScript(): void
    {
        // AssetMapper would turn the import into a "data:" script, blocked by the policy with all our JavaScript.
        self::assertDoesNotMatchRegularExpression('/^import .*\.css/m', (string) file_get_contents(\dirname(__DIR__, 2).'/assets/app.js'));
    }
}
