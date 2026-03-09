# Symfony SurrealDB Bundle

A Symfony bundle for [SurrealDB](https://surrealdb.com) with a Doctrine-style API. Replaces the official PHP SDK with a clean, normalized client built on Symfony HttpClient.

## Features

- **Doctrine-style API** — `fetchAll()`, `fetchOne()`, `fetchScalar()`, `insert()`, `update()`, `delete()`
- **Result normalization** — No more inconsistent nesting. `fetchOne()` always returns `?array`.
- **JSON-RPC over HTTP** — No CBOR, no cURL. Uses Symfony HttpClient.
- **Lazy authentication** — Connects on first query, not on container build.
- **Pagination** — Built-in `paginate()` with count + paged query in a single request.
- **Transactions** — `beginTransaction()`, `commit()`, `rollBack()`, `transactional()`.
- **Multi-connection** — Configure multiple SurrealDB connections.
- **Twig filter** — `|record_id` for extracting IDs from SurrealDB record identifiers.
- **AbstractRepository** — Base class for CRUD repositories.

## Requirements

- PHP 8.4+
- Symfony 8.0+

## Installation

```bash
composer require wow/symfony-surrealdb
```

## Configuration

```yaml
# config/packages/surrealdb.yaml
surrealdb:
    connections:
        default:
            url: '%env(SURREALDB_URL)%'
            username: '%env(SURREALDB_USER)%'
            password: '%env(SURREALDB_PASS)%'
            namespace: '%env(SURREALDB_NS)%'
            database: '%env(SURREALDB_DB)%'
            timeout: 5
```

Add to your `.env`:

```env
SURREALDB_URL=http://localhost:8000
SURREALDB_USER=root
SURREALDB_PASS=root
SURREALDB_NS=myapp
SURREALDB_DB=myapp
```

### Multiple Connections

```yaml
surrealdb:
    default_connection: default
    connections:
        default:
            url: '%env(SURREALDB_URL)%'
            username: '%env(SURREALDB_USER)%'
            password: '%env(SURREALDB_PASS)%'
            namespace: '%env(SURREALDB_NS)%'
            database: '%env(SURREALDB_DB)%'
        analytics:
            url: '%env(SURREALDB_ANALYTICS_URL)%'
            username: '%env(SURREALDB_ANALYTICS_USER)%'
            password: '%env(SURREALDB_ANALYTICS_PASS)%'
            namespace: analytics
            database: analytics
```

Named connections are available as services: `surrealdb.connection.default`, `surrealdb.connection.analytics`.

## Usage

### Autowiring

```php
use Wow\SurrealDB\Client\ConnectionInterface;

class ProfileRepository
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}
}
```

### Querying

```php
// Fetch all rows
$users = $this->connection->fetchAll('SELECT * FROM profile ORDER BY created_at DESC');

// Fetch single row
$user = $this->connection->fetchOne(
    'SELECT * FROM profile WHERE email = $email LIMIT 1',
    ['email' => 'admin@example.com'],
);

// Fetch scalar value
$count = $this->connection->fetchScalar(
    'RETURN (SELECT count() FROM profile GROUP ALL)[0].count ?? 0',
);

// Full Result object (Doctrine-style)
$result = $this->connection->executeQuery('SELECT * FROM profile');
$rows = $result->fetchAllAssociative();
$first = $result->fetchAssociative();
$count = $result->rowCount();
```

### CRUD Operations

```php
// Create
$profile = $this->connection->insert('profile', [
    'email' => 'user@example.com',
    'username' => 'newuser',
]);

// Update (merge)
$updated = $this->connection->update('profile:abc123', [
    'display_name' => 'Updated Name',
]);

// Delete
$this->connection->delete('profile:abc123');
```

### Pagination

```php
$result = $this->connection->paginate(
    'SELECT * FROM profile ORDER BY created_at DESC',
    page: 1,
    limit: 20,
);

$result->items;    // array of rows
$result->total;    // total count
$result->page;     // current page
$result->pages;    // total pages
$result->hasNextPage();
$result->hasPreviousPage();
```

### Transactions

```php
// Auto commit/rollback
$this->connection->transactional(function (ConnectionInterface $conn) {
    $conn->insert('profile', ['email' => 'a@test.com']);
    $conn->insert('profile', ['email' => 'b@test.com']);
    // commits automatically, rolls back on exception
});

// Manual control
$this->connection->beginTransaction();
try {
    $this->connection->insert('profile', ['email' => 'a@test.com']);
    $this->connection->commit();
} catch (\Throwable $e) {
    $this->connection->rollBack();
    throw $e;
}
```

### AbstractRepository

Extend the base repository for common CRUD operations:

```php
use Wow\SurrealDB\Repository\AbstractRepository;

class ProfileRepository extends AbstractRepository
{
    protected function getTableName(): string
    {
        return 'profile';
    }

    public function findByEmail(string $email): ?array
    {
        return $this->connection->fetchOne(
            'SELECT * FROM profile WHERE email = $email LIMIT 1',
            ['email' => $email],
        );
    }
}
```

Inherited methods: `find($id)`, `insert($data)`, `update($id, $data)`, `delete($id)`, `paginate(...)`.

### Twig Filter

```twig
{# Extract ID from "profile:abc123" → "abc123" #}
{{ item.id|record_id }}
```

## Testing

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/php-cs-fixer fix --dry-run
```

## License

MIT
