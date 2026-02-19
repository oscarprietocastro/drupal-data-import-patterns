# 08 — Testing

## Testing Strategy

| Layer | Type | Speed | What to test |
|-------|------|-------|-------------|
| Parser | Unit | Fast | Correctly parses valid/invalid source formats |
| Validator | Unit | Fast | Returns correct errors for invalid rows |
| Mapper | Unit | Fast | Correctly transforms source fields to Drupal fields |
| Importer | Integration | Medium | Creates/updates entities; idempotency |
| Drush command | Functional | Slow | End-to-end import from file |

Write many unit tests and few functional tests.

## Unit Testing the Parser

```php
// tests/Unit/ParserTest.php
final class ParserTest extends TestCase {

    public function testParsesValidCsv(): void {
        $parser = new Parser();
        $rows   = iterator_to_array($parser->parseFile(__DIR__ . '/fixtures/valid.csv'));

        $this->assertCount(3, $rows);
        $this->assertSame('Hello World', $rows[0]['title']);
    }

    public function testThrowsOnMissingFile(): void {
        $this->expectException(\RuntimeException::class);
        iterator_to_array((new Parser())->parseFile('/nonexistent.csv'));
    }
}
```

## Unit Testing the Validator

```php
final class ValidatorTest extends TestCase {

    private Validator $validator;

    protected function setUp(): void {
        $this->validator = new Validator();
    }

    public function testValidRowPassesValidation(): void {
        $errors = $this->validator->validate(['id' => '1', 'title' => 'Test', 'url' => 'https://example.com']);
        $this->assertEmpty($errors);
    }

    public function testMissingTitleReturnsError(): void {
        $errors = $this->validator->validate(['id' => '1']);
        $this->assertContains('Missing required field: title', $errors);
    }

    public function testInvalidUrlReturnsError(): void {
        $errors = $this->validator->validate(['id' => '1', 'title' => 'Test', 'url' => 'not-a-url']);
        $this->assertContains('Invalid URL: not-a-url', $errors);
    }
}
```

## Unit Testing the Mapper

Mock any Drupal storage dependencies:

```php
final class MapperTest extends TestCase {

    public function testMapsSourceFieldsToDrupalFields(): void {
        $termStorage = $this->createMock(EntityStorageInterface::class);
        $termStorage->method('loadByProperties')->willReturn([]);
        // ... setup term creation mock

        $mapper = new Mapper($termStorage);
        $result = $mapper->map([
            'id'       => '42',
            'title'    => 'Test Article',
            'pub_date' => '2024-01-15',
        ]);

        $this->assertSame('article', $result['type']);
        $this->assertSame('Test Article', $result['title']);
        $this->assertSame('42', $result['field_source_id']);
        $this->assertIsInt($result['created']);
    }
}
```

## Integration Testing the Importer

Use Drupal's `KernelTestBase` to test against a real (in-memory) Drupal install:

```php
// tests/Kernel/ImporterTest.php
final class ImporterTest extends KernelTestBase {

    protected static $modules = ['node', 'user', 'field', 'my_module'];

    public function testImportCreatesNode(): void {
        $this->installEntitySchema('node');
        $this->installEntitySchema('user');
        $this->installConfig(['my_module']);

        $importer = $this->container->get('my_module.importer');
        $result   = $importer->importRow(['id' => '1', 'title' => 'Kernel Test']);

        $this->assertTrue($result->isSuccess());
        $nodes = \Drupal::entityTypeManager()->getStorage('node')
            ->loadByProperties(['field_source_id' => '1']);
        $this->assertCount(1, $nodes);
    }

    public function testImportIsIdempotent(): void {
        // Run twice, expect only one node.
        $row = ['id' => '99', 'title' => 'Idempotent'];
        $this->container->get('my_module.importer')->importRow($row);
        $this->container->get('my_module.importer')->importRow($row);

        $nodes = \Drupal::entityTypeManager()->getStorage('node')
            ->loadByProperties(['field_source_id' => '99']);
        $this->assertCount(1, $nodes);
    }
}
```

## Test Fixtures

Store small, representative fixture files in `tests/fixtures/`:

- `valid.csv` — happy path data
- `invalid-missing-title.csv` — rows with validation failures
- `duplicates.csv` — repeated IDs to verify idempotency

## Continuous Integration

Run PHPUnit in CI on every push. See [ci.yml](../.github/workflows/ci.yml).

```bash
./vendor/bin/phpunit --testsuite unit
./vendor/bin/phpunit --testsuite kernel
```
