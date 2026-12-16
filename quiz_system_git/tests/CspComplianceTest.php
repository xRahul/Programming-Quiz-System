<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Regression guard for the strict script-src 'self' CSP: first-party markup
 * must not rely on inline event-handler attributes or javascript: URLs.
 */
final class CspComplianceTest extends TestCase
{
    public function testProductionMarkupContainsNoInlineHandlersOrJavascriptUrls(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(
            glob($root . '/*.php') ?: [],
            glob($root . '/lib/*.php') ?: [],
            glob($root . '/lib/views/*.php') ?: [],
            glob($root . '/lib/handlers/admin/*.php') ?: []
        );

        $this->assertGreaterThan(10, count($files), 'expected to scan first-party PHP files');

        foreach ($files as $path) {
            $src = (string) file_get_contents($path);
            $rel = substr($path, strlen($root) + 1);

            $this->assertSame(
                0,
                preg_match('/href\s*=\s*["\']javascript:/i', $src),
                "$rel must not emit javascript: URLs"
            );
            $this->assertSame(
                0,
                preg_match('/<[^>]*\son[a-z]+\s*=/i', $src),
                "$rel must not emit inline event-handler attributes"
            );
        }
    }
}
