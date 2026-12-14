<?php

namespace Tests\Http;

use PHPUnit\Framework\TestCase;

/**
 * Узкая проверка ACL-правил backoffice (matcher как в EnsureBackofficeRole).
 */
final class BackofficeAccessRulesTest extends TestCase
{
    public function test_line_start_только_для_kitchen(): void
    {
        $roles = $this->matchRoles('POST', 'production/tickets/12/lines/34/start');

        $this->assertSame(['kitchen'], $roles);
        $this->assertNotContains('administrator', $roles);
        $this->assertNotContains('owner', $roles);
    }

    public function test_verify_preorder_для_administrator(): void
    {
        $roles = $this->matchRoles('POST', 'orders/42/verify-preorder');

        $this->assertSame(['administrator'], $roles);
    }

    public function test_analytics_summary_только_owner(): void
    {
        $roles = $this->matchRoles('GET', 'analytics/summary');

        $this->assertSame(['owner'], $roles);
        $this->assertNotContains('administrator', $roles);
    }

    public function test_catalog_product_flags_только_owner(): void
    {
        $roles = $this->matchRoles('PATCH', 'catalog/products/12/flags');

        $this->assertSame(['owner'], $roles);
        $this->assertNotContains('administrator', $roles);
    }

    public function test_tickets_catch_all_не_перехватывает_line_start(): void
    {
        $path = 'production/tickets/12/lines/34/start';
        $this->assertFalse($this->pathMatches('production/tickets/*/*', $path));
        $this->assertTrue($this->pathMatches('production/tickets/*/lines/*/start', $path));
    }

    public function test_порядок_правил_start_перед_catch_all(): void
    {
        /** @var list<array{method?: string|null, path: string, roles: list<string>}> $rules */
        $rules = require dirname(__DIR__, 2).'/config/backoffice.php';
        $access = $rules['access'] ?? [];

        $startIndex = null;
        $catchAllIndex = null;
        foreach ($access as $index => $rule) {
            if (($rule['path'] ?? null) === 'production/tickets/*/lines/*/start') {
                $startIndex = $index;
            }
            if (($rule['path'] ?? null) === 'production/tickets/*/*') {
                $catchAllIndex = $index;
            }
        }

        $this->assertNotNull($startIndex);
        $this->assertNotNull($catchAllIndex);
        $this->assertLessThan($catchAllIndex, $startIndex);
    }

    /**
     * @return list<string>|null
     */
    private function matchRoles(string $method, string $path): ?array
    {
        /** @var array{access?: list<array{method?: string|null, path: string, roles: list<string>}>} $config */
        $config = require dirname(__DIR__, 2).'/config/backoffice.php';
        $rules = $config['access'] ?? [];

        foreach ($rules as $rule) {
            if (! is_array($rule) || ! isset($rule['path'], $rule['roles']) || ! is_array($rule['roles'])) {
                continue;
            }

            $ruleMethod = $rule['method'] ?? null;
            if (is_string($ruleMethod) && strtoupper($ruleMethod) !== strtoupper($method)) {
                continue;
            }

            if ($this->pathMatches((string) $rule['path'], $path)) {
                return array_values(array_map('strval', $rule['roles']));
            }
        }

        return null;
    }

    private function pathMatches(string $pattern, string $path): bool
    {
        $regex = preg_quote($pattern, '#');
        $regex = str_replace('\*', '[^/]+', $regex);
        $regex = preg_replace('/\\\{[^}]+\\\}/', '[^/]+', $regex) ?? $regex;

        return (bool) preg_match('#^'.$regex.'$#i', $path);
    }
}
