<?php

/*
 * Minimal test doubles for the Joomla pieces the Joomla adapter touches: the database, the container that hands it out,
 * the application that boots a component, a model, the cache factory and the installer's two types. Unit tests run
 * without Joomla; these mirror only the behaviour the adapter relies on. The real signatures are checked by PHPStan
 * against Joomla's own code (phpstan.neon, phpstan.joomla5.neon).
 */

declare(strict_types=1);

namespace Joomla\Database {
    if (!interface_exists(DatabaseInterface::class)) {
        interface QueryInterface {}

        /** As in Joomla 5.4: no createQuery() here, only the drivers have it. */
        interface DatabaseInterface {}

        abstract class DatabaseDriver implements DatabaseInterface {}

        final class ParameterType
        {
            public const INTEGER = 'int';
        }
    }
}

namespace Joomla\Registry {
    if (!class_exists(Registry::class)) {
        /** Params as Joomla stores them: a JSON object. */
        class Registry
        {
            /** @var array<string, mixed> */
            private array $data;

            public function __construct(mixed $json = null)
            {
                $data = is_string($json) ? json_decode($json, true) : null;
                $this->data = is_array($data) ? $data : [];
            }

            public function get(string $key): mixed
            {
                return $this->data[$key] ?? null;
            }

            public function set(string $key, mixed $value): void
            {
                $this->data[$key] = $value;
            }

            public function toString(): string
            {
                return (string) json_encode($this->data);
            }
        }
    }
}

namespace Joomla\CMS {
    if (!class_exists(Factory::class)) {
        class Factory
        {
            public static function getContainer(): object
            {
                return $GLOBALS['joomla_test']['container'];
            }

            public static function getApplication(): mixed
            {
                return $GLOBALS['joomla_test']['app'] ?? null;
            }
        }
    }
}

namespace Joomla\CMS\Application {
    if (!class_exists(CMSApplication::class)) {
        /** Boots what the test put in $components; records what was asked for. */
        class CMSApplication
        {
            /** @var list<string> */
            public array $booted = [];

            /** @param array<string, object> $components */
            public function __construct(private readonly array $components = []) {}

            public function bootComponent(string $component): object
            {
                $this->booted[] = $component;

                return $this->components[$component] ?? new \stdClass();
            }
        }
    }
}

namespace Joomla\CMS\MVC\Factory {
    if (!interface_exists(MVCFactoryServiceInterface::class)) {
        interface MVCFactoryServiceInterface {}
    }
}

namespace Joomla\CMS\MVC\Model {
    if (!class_exists(AdminModel::class)) {
        /** A model that saves records; $error is what the last failed save left. */
        class AdminModel
        {
            public mixed $error = false;

            public function getError(): mixed
            {
                return $this->error;
            }
        }
    }
}

namespace Joomla\CMS\Cache {
    if (!interface_exists(CacheControllerFactoryInterface::class)) {
        interface CacheControllerFactoryInterface {}
    }
}

namespace Joomla\CMS\Installer {
    if (!interface_exists(InstallerScriptInterface::class)) {
        interface InstallerScriptInterface {}

        class InstallerAdapter {}
    }
}

namespace SyncedElements\Tests {
    use Joomla\CMS\Cache\CacheControllerFactoryInterface;
    use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
    use Joomla\Database\DatabaseDriver;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\QueryInterface;

    /** Records what the adapter asks for, part by part. */
    final class FakeQuery implements QueryInterface
    {
        /** @var list<array{0: string, 1: mixed, 2?: mixed}> */
        public array $parts = [];

        /** @var array<string, mixed> */
        public array $bound = [];

        public function __construct(public readonly string $madeBy) {}

        /** @param array<int, mixed> $arguments */
        public function __call(string $name, array $arguments): static
        {
            $this->parts[] = [$name, $arguments[0] ?? null, ...($name === 'whereIn' ? [$arguments[1]] : [])];

            return $this;
        }

        public function bind(string $key, mixed &$value, mixed $type = null): static
        {
            $this->bound[$key] = $value;

            return $this;
        }

        /** The table the query reads or changes. */
        public function table(): string
        {
            foreach ($this->parts as [$part, $value]) {
                if ($part === 'from' || $part === 'update') {
                    return is_string($value) ? $value : '';
                }
            }

            return '';
        }
    }

    /**
     * What every driver and the bare interface share here. The answers: $tables (rows, one value, or a function of the
     * query, by quoted table name), else $rows and $result.
     */
    trait AnswersQueries
    {
        /** @var list<FakeQuery> */
        public array $queries = [];

        /** @var array<string, mixed> */
        public array $tables = [];

        public mixed $rows = [];

        public mixed $result = null;

        public int $executed = 0;

        public mixed $quoteNameGives = null;

        public function quoteName(mixed $name): mixed
        {
            return $this->quoteNameGives ?? (is_array($name) ? array_map(static fn(string $one): string => "`{$one}`", $name) : "`{$name}`");
        }

        public function quote(string $text): string
        {
            return "'{$text}'";
        }

        public function setQuery(FakeQuery $query): static
        {
            $this->queries[] = $query;

            return $this;
        }

        public function loadObjectList(): mixed
        {
            return $this->answer($this->rows);
        }

        public function loadResult(): mixed
        {
            return $this->answer($this->result);
        }

        public function execute(): bool
        {
            $this->executed++;

            return true;
        }

        private function answer(mixed $default): mixed
        {
            $table = $this->queries === [] ? '' : $this->queries[array_key_last($this->queries)]->table();

            $answer = array_key_exists($table, $this->tables) ? $this->tables[$table] : $default;

            return $answer instanceof \Closure ? $answer($this->queries[array_key_last($this->queries)]) : $answer;
        }
    }

    /** A driver, as every real site has: Joomla 5.4 and 6 both give it createQuery(). */
    final class FakeDriver extends DatabaseDriver
    {
        use AnswersQueries;

        public function createQuery(): FakeQuery
        {
            return new FakeQuery('createQuery');
        }

        public function getQuery(bool $new = false): FakeQuery
        {
            return new FakeQuery('getQuery');
        }
    }

    /** Only what Joomla 5.4's interface declares. */
    final class BareDatabase implements DatabaseInterface
    {
        use AnswersQueries;

        public function getQuery(bool $new = false): FakeQuery
        {
            return new FakeQuery($new ? 'getQuery(true)' : 'getQuery()');
        }
    }

    /** Hands out what the test put in, by the name Joomla asks for. */
    final class FakeContainer
    {
        /** @param array<string, mixed> $services */
        public function __construct(private readonly array $services) {}

        public function get(string $id): mixed
        {
            return $this->services[$id] ?? null;
        }
    }

    /** A component that has models: hands out $model and records what was asked for. */
    final class ComponentWithModels implements MVCFactoryServiceInterface
    {
        /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
        public array $asked = [];

        public function __construct(private readonly mixed $model) {}

        public function getMVCFactory(): static
        {
            return $this;
        }

        /** @param array<string, mixed> $config */
        public function createModel(string $name, string $prefix = '', array $config = []): mixed
        {
            $this->asked[] = [$name, $prefix, $config];

            return $this->model;
        }
    }

    /** Records which cache groups were emptied, and through which controller. */
    final class FakeCacheFactory implements CacheControllerFactoryInterface
    {
        /** @var list<array{0: string, 1: array<string, mixed>, 2: string}> */
        public array $cleaned = [];

        /** @var array{0: string, 1: array<string, mixed>} */
        private array $last = ['', []];

        /** @param array<string, mixed> $options */
        public function createCacheController(string $type, array $options): static
        {
            $this->last = [$type, $options];

            return $this;
        }

        public function clean(string $group): void
        {
            $this->cleaned[] = [...$this->last, $group];
        }
    }
}
