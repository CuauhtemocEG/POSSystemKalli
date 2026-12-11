<?php
namespace Tests\Unit\Saas;

use PHPUnit\Framework\TestCase;
use POS\Gateway\ApiKeyService;
use POS\Gateway\RateLimiter;
use POS\Gateway\RequestContext;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantAccess;
use POS\Saas\TenantResolver;

/** Reglas del modo SaaS y del API Gateway que no requieren base de datos. */
final class SaasCoreTest extends TestCase
{
    private function tenant(array $over = []): array
    {
        return $over + ['status' => 'active', 'sub_status' => 'trialing', 'trial_ends_at' => null, 'current_period_end' => null];
    }

    public function testTrialVigenteYTerminada(): void
    {
        $now = strtotime('2026-06-01 12:00:00');
        $ok = TenantAccess::evaluate($this->tenant(['trial_ends_at' => '2026-06-05 12:00:00']), $now);
        $this->assertTrue($ok['allowed']);
        $this->assertSame('trial', $ok['state']);
        $this->assertSame(4, $ok['days_left']);

        $ended = TenantAccess::evaluate($this->tenant(['trial_ends_at' => '2026-05-31 12:00:00']), $now);
        $this->assertFalse($ended['allowed']);
        $this->assertSame('trial_ended', $ended['state']);
    }

    public function testPeriodoPagadoGraciaYVencido(): void
    {
        $now = strtotime('2026-06-10 12:00:00');
        $t = $this->tenant(['sub_status' => 'active', 'current_period_end' => '2026-06-20 00:00:00']);
        $this->assertSame('active', TenantAccess::evaluate($t, $now)['state']);

        $t['current_period_end'] = '2026-06-09 00:00:00'; // venció ayer: dentro de la gracia
        $this->assertSame('grace', TenantAccess::evaluate($t, $now)['state']);
        $this->assertTrue(TenantAccess::evaluate($t, $now)['allowed']);

        $t['current_period_end'] = '2026-05-01 00:00:00';
        $this->assertSame('expired', TenantAccess::evaluate($t, $now)['state']);
        $this->assertFalse(TenantAccess::evaluate($t, $now)['allowed']);
    }

    public function testCanceladoConservaAccesoHastaFinDePeriodo(): void
    {
        $now = strtotime('2026-06-10 12:00:00');
        $t = $this->tenant(['sub_status' => 'canceled', 'current_period_end' => '2026-06-30 00:00:00']);
        $this->assertTrue(TenantAccess::evaluate($t, $now)['allowed']);
        $t['current_period_end'] = '2026-06-01 00:00:00';
        $this->assertSame('canceled', TenantAccess::evaluate($t, $now)['state']);
    }

    public function testSuspendidoYSinRestaurante(): void
    {
        $this->assertFalse(TenantAccess::evaluate($this->tenant(['status' => 'suspended', 'sub_status' => 'active']))['allowed']);
        $this->assertSame('not_found', TenantAccess::evaluate(null)['state']);
    }

    public function testSumaDeMesesNoDesborda(): void
    {
        $this->assertSame('2026-02-28 10:00:00', SubscriptionService::addMonths('2026-01-31 10:00:00', 1));
        $this->assertSame('2026-04-30 00:00:00', SubscriptionService::addMonths('2026-01-30 00:00:00', 3));
        $this->assertSame('2027-01-15 08:30:00', SubscriptionService::addMonths('2026-01-15 08:30:00', 12));
    }

    public function testSlugs(): void
    {
        $this->assertTrue(TenantResolver::isValidSlug('tacos-el-jaguar'));
        $this->assertFalse(TenantResolver::isValidSlug('ab'));
        $this->assertFalse(TenantResolver::isValidSlug('-malo'));
        $this->assertFalse(TenantResolver::isValidSlug('doble--guion'));
        $this->assertFalse(TenantResolver::isValidSlug('Mayus'));
        $this->assertTrue(TenantResolver::isReserved('admin'));
        $this->assertSame('cafe-la-nina', TenantResolver::slugify('  Café La Niña! '));
    }

    public function testCookieDeRestauranteFirmada(): void
    {
        $value = TenantResolver::cookieValue('demo');
        $this->assertStringStartsWith('demo.', $value);
        $this->assertNotSame($value, TenantResolver::cookieValue('otro'));
    }

    public function testAlcancesDeLlaves(): void
    {
        $read = ['scopes' => ['read']];
        $this->assertTrue(ApiKeyService::allows($read, 'tables', 'read'));
        $this->assertFalse(ApiKeyService::allows($read, 'tables', 'write'));
        $this->assertTrue(ApiKeyService::allows(['scopes' => ['write']], 'orders', 'read'));
        $this->assertTrue(ApiKeyService::allows(['scopes' => ['orders:*']], 'orders', 'write'));
        $this->assertFalse(ApiKeyService::allows(['scopes' => ['orders:*']], 'tables', 'read'));
        $this->assertTrue(ApiKeyService::allows(['scopes' => ['*']], 'users', 'write'));
    }

    public function testListaDeIpsYCidr(): void
    {
        $this->assertTrue(ApiKeyService::ipAllowed('', '1.2.3.4'));
        $this->assertTrue(ApiKeyService::ipAllowed('10.0.0.0/8, 192.168.1.5', '10.20.30.40'));
        $this->assertTrue(ApiKeyService::ipAllowed('10.0.0.0/8, 192.168.1.5', '192.168.1.5'));
        $this->assertFalse(ApiKeyService::ipAllowed('10.0.0.0/8', '11.0.0.1'));
        $this->assertTrue(ApiKeyService::ipAllowed('2001:db8::/32', '2001:db8::1'));
        $this->assertFalse(ApiKeyService::ipAllowed('192.168.0.0/23', '192.168.2.1'));
    }

    public function testRateLimiterVentanaFija(): void
    {
        $dir = sys_get_temp_dir() . '/kalli_rl_' . bin2hex(random_bytes(4));
        $rl = new RateLimiter($dir);
        $this->assertTrue($rl->hit('k', 2)['allowed']);
        $second = $rl->hit('k', 2);
        $this->assertTrue($second['allowed']);
        $this->assertSame(0, $second['remaining']);
        $this->assertFalse($rl->hit('k', 2)['allowed']);
        $this->assertTrue($rl->hit('otra', 2)['allowed']);
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }

    public function testQuerySensibleSeOculta(): void
    {
        $q = RequestContext::redactQuery('page=2&api_key=secreto&token=abc&nombre=ana');
        $this->assertStringContainsString('page=2', $q);
        $this->assertStringNotContainsString('secreto', $q);
        $this->assertStringNotContainsString('abc', $q);
    }
}
