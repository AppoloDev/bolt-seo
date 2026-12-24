<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * What the package does to the project it is installed in.
 */
class PackageTest extends TestCase
{
    /**
     * Bolt copies this file into the project's config/packages, after doctrine.yaml. Anything but the
     * mapping would replace the project's own settings.
     */
    public function testOnlyTheMappingIsAddedToDoctrine(): void
    {
        /** @var array<string, array<string, array<string, mixed>>> $config */
        $config = Yaml::parseFile(\dirname(__DIR__) . '/config/services.yaml');

        self::assertSame(['doctrine', 'framework'], array_keys($config));
        self::assertSame(['orm' => ['mappings']], array_map(array_keys(...), $config['doctrine']));
        self::assertSame(['translator' => ['paths']], array_map(array_keys(...), $config['framework']));
    }

    /**
     * `bolt/core` is no requirement, because in some installations it is the root package.
     */
    public function testComposerRefusesOtherMajorVersionsOfBolt(): void
    {
        /** @var array{require: array<string, string>, conflict?: array<string, string>} $composer */
        $composer = json_decode((string) file_get_contents(\dirname(__DIR__) . '/composer.json'), true);

        self::assertSame('<6.0 || >=7.0', $composer['conflict']['bolt/core'] ?? null);
        // CVE-2026-156287 and three more are fixed in 3.32.1.
        self::assertSame('^3.32.1', $composer['require']['twig/twig']);
    }
}
