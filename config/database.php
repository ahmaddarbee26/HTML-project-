<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'student_course_registration';
const DB_USER = 'root';
const DB_PASS = '';

final class Database
{
    private mysqli $connection;

    public function __construct()
    {
        mysqli_report(MYSQLI_REPORT_OFF);

        $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($this->connection->connect_errno) {
            throw new RuntimeException('Database connection failed: ' . $this->connection->connect_error);
        }

        if (!$this->connection->set_charset('utf8mb4')) {
            throw new RuntimeException('Failed to set charset: ' . $this->connection->error);
        }
    }

    public function query(string $sql): DatabaseResult
    {
        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new RuntimeException('Query failed: ' . $this->connection->error);
        }
        if (!$result instanceof mysqli_result) {
            throw new RuntimeException('Expected result set from query.');
        }

        return new DatabaseResult($result);
    }

    public function prepare(string $sql): DatabaseStatement
    {
        $statement = $this->connection->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Prepare failed: ' . $this->connection->error);
        }

        return new DatabaseStatement($statement);
    }

    public function beginTransaction(): void
    {
        if (!$this->connection->begin_transaction()) {
            throw new RuntimeException('Failed to begin transaction: ' . $this->connection->error);
        }
    }

    public function commit(): void
    {
        if (!$this->connection->commit()) {
            throw new RuntimeException('Failed to commit transaction: ' . $this->connection->error);
        }
    }

    public function rollBack(): void
    {
        if (!$this->connection->rollback()) {
            throw new RuntimeException('Failed to rollback transaction: ' . $this->connection->error);
        }
    }

    public function lastInsertId(): string
    {
        return (string)$this->connection->insert_id;
    }
}

final class DatabaseStatement
{
    private mysqli_stmt $statement;
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];
    private int $cursor = 0;
    private int $affectedRows = 0;

    public function __construct(mysqli_stmt $statement)
    {
        $this->statement = $statement;
    }

    public function execute(array $params = []): bool
    {
        $this->rows = [];
        $this->cursor = 0;
        $this->affectedRows = 0;

        if ($params !== []) {
            $types = str_repeat('s', count($params));
            $values = array_map(static fn($value): string => (string)$value, $params);
            $refs = [];
            foreach ($values as $index => $value) {
                $refs[$index] = &$values[$index];
            }
            if (!$this->statement->bind_param($types, ...$refs)) {
                throw new RuntimeException('Bind failed: ' . $this->statement->error);
            }
        }

        if (!$this->statement->execute()) {
            throw new RuntimeException('Execute failed: ' . $this->statement->error);
        }

        $this->affectedRows = $this->statement->affected_rows;
        $this->rows = $this->readRows();
        return true;
    }

    public function fetch(): array|false
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }

        return $this->rows[$this->cursor++];
    }

    /** @return array<int, array<string, mixed>> */
    public function fetchAll(): array
    {
        return $this->rows;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }

    /** @return array<int, array<string, mixed>> */
    private function readRows(): array
    {
        if ($this->statement->field_count === 0) {
            return [];
        }

        if (method_exists($this->statement, 'get_result')) {
            $result = $this->statement->get_result();
            if ($result instanceof mysqli_result) {
                $rows = $result->fetch_all(MYSQLI_ASSOC);
                $result->free();
                return $rows;
            }
        }

        $metadata = $this->statement->result_metadata();
        if (!$metadata instanceof mysqli_result) {
            return [];
        }

        $fields = $metadata->fetch_fields();
        $boundValues = [];
        $boundRefs = [];
        foreach ($fields as $field) {
            $boundValues[$field->name] = null;
            $boundRefs[] = &$boundValues[$field->name];
        }

        if (!$this->statement->bind_result(...$boundRefs)) {
            $metadata->free();
            throw new RuntimeException('Bind result failed: ' . $this->statement->error);
        }

        $rows = [];
        while ($this->statement->fetch()) {
            $row = [];
            foreach ($boundValues as $name => $value) {
                $row[$name] = $value;
            }
            $rows[] = $row;
        }
        $metadata->free();
        return $rows;
    }
}

final class DatabaseResult
{
    private mysqli_result $result;
    private ?array $firstRow = null;
    private bool $firstRowLoaded = false;

    public function __construct(mysqli_result $result)
    {
        $this->result = $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function fetchAll(): array
    {
        return $this->result->fetch_all(MYSQLI_ASSOC);
    }

    public function fetchColumn(): mixed
    {
        $row = $this->fetch();
        if ($row === false) {
            return false;
        }

        return array_values($row)[0] ?? false;
    }

    public function fetch(): array|false
    {
        if (!$this->firstRowLoaded) {
            $this->firstRow = $this->result->fetch_assoc();
            $this->firstRowLoaded = true;
            return $this->firstRow ?: false;
        }

        $row = $this->result->fetch_assoc();
        return $row ?: false;
    }
}

function db(): Database
{
    static $db = null;

    if ($db instanceof Database) {
        return $db;
    }

    $db = new Database();
    return $db;
}
