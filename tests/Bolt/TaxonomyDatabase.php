<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Bolt;

use Bolt\Entity\Taxonomy;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A real database in memory, with the table of Bolt's own entity.
 */
trait TaxonomyDatabase
{
    /** @var list<string> the queries since the database was set up */
    private array $queries = [];

    /**
     * @param array<string, list<string>> $terms the slugs of the terms, by taxonomy
     */
    private function database(array $terms = []): EntityManagerInterface
    {
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver([]));
        $configuration->setProxyDir(sys_get_temp_dir());
        $configuration->setProxyNamespace('BoltSeoProxies');
        if (PHP_VERSION_ID >= 80400) {
            $configuration->enableNativeLazyObjects(true);
        }
        $configuration->setMiddlewares([new Middleware(new class($this->queries) extends AbstractLogger {
            /**
             * @param list<string> $queries
             */
            public function __construct(
                private array &$queries
            ) {
            }

            /**
             * @param array<mixed> $context
             */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                if (\is_string($context['sql'] ?? null)) {
                    $this->queries[] = $context['sql'];
                }
            }
        })]);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
        $metadata = $entityManager->getClassMetadata(Taxonomy::class);
        // Bolt puts the prefix of the project in front of its tables.
        $metadata->setPrimaryTable(['name' => 'my_prefix_taxonomy']);
        (new SchemaTool($entityManager))->createSchema([$metadata]);

        foreach ($terms as $type => $slugs) {
            foreach ($slugs as $slug) {
                $term = new Taxonomy();
                $term->setType($type);
                $term->setSlug($slug);
                $term->setName(ucfirst($slug));
                $entityManager->persist($term);
            }
        }
        $entityManager->flush();
        $this->queries = [];

        return $entityManager;
    }
}
